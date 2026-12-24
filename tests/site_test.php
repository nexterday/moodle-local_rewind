<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_rewind;

use core_reportbuilder\local\filters\number;
use local_rewind\local\batch;
use local_rewind\local\checkpoints;
use local_rewind\local\statistics;
use local_rewind\local\store;
use local_rewind\reportbuilder\datasource\versions;
use local_rewind\task\undo;

#[\PHPUnit\Framework\Attributes\CoversClass(statistics::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(undo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(versions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\reportbuilder\local\entities\version::class)]
/**
 * Overview, report source and undo in the background.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\statistics
 * @covers     \local_rewind\task\undo
 * @covers     \local_rewind\reportbuilder\datasource\versions
 * @covers     \local_rewind\reportbuilder\local\entities\version
 */
final class site_test extends \core_reportbuilder\tests\core_reportbuilder_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    public function test_statistics(): void {
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('lti', ['course' => $course->id]);
        $before = statistics::totals();
        $this->assertSame([2, 2, 0, 0], [$before['versions'], $before['activities'], $before['waiting'], $before['filesize']]);
        set_config('excluded', 'lti,wiki', 'local_rewind');
        $this->getDataGenerator()->create_module('wiki', ['course' => $course->id]);
        $this->assertSame(0, statistics::totals()['waiting'], 'Types that are switched off do not wait.');
        set_config('excluded', '', 'local_rewind');
        $this->assertSame(1, statistics::totals()['waiting']);
        $file = [
            'contextid' => \context_module::instance($page->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'a.txt',
        ];
        get_file_storage()->create_file_from_string($file, '12345');
        store::capture($page->cmid, 'edit', 2);
        $this->assertSame(0, statistics::totals()['filesize'], 'The activity still uses the file itself.');
        get_file_storage()->delete_area_files($file['contextid'], 'mod_page', 'content');
        $this->assertSame(5, statistics::totals()['filesize']);
        $this->assertEquals([$course->id, 3], [statistics::courses()[0]->courseid, statistics::courses()[0]->versions]);
        $types = array_column(statistics::types(), null, 'name');
        $this->assertTrue($types[get_string('pluginname', 'mod_page')]['restorable']);
        $this->assertFalse($types[get_string('pluginname', 'mod_lti')]['restorable']);
    }

    public function test_managers_find_the_overview(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $manager = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/rewind:viewreport', CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $manager->id, \context_system::instance());
        $this->setUser($manager);
        $page = admin_get_root(true, false)->locate('local_rewind_report');
        $this->assertNotNull($page);
        $this->assertTrue($page->check_access());
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse((bool)admin_get_root(true, false)->locate('local_rewind_report')?->check_access());
    }

    public function test_report_source(): void {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Rivers']);
        $user = $this->getDataGenerator()->create_user();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $GLOBALS['DB']->set_field('page', 'name', 'Other', ['id' => $page->id]);
        store::capture($page->cmid, 'edit', (int)$user->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Versions', 'source' => versions::class, 'default' => 1]);
        $rows = array_map('array_values', $this->get_custom_report_content($report->get('id')));
        $this->assertCount(2, $rows);
        $this->assertCount(1, array_filter($rows, fn(array $row): bool => $row[5] === fullname($user)));
        $this->assertSame(['Rivers'], array_values(array_unique(array_column($rows, 1))));
        $this->assertSame([get_string('modulename', 'page')], array_values(array_unique(array_column($rows, 2))));
        $filtered = $this->get_custom_report_content($report->get('id'), 30, [
            'version:changes_operator' => number::GREATER_THAN, 'version:changes_value1' => 0,
        ]);
        $this->assertNotEmpty($filtered);
    }

    public function test_undo_in_the_background(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Good']);
        $checkpoint = checkpoints::create((int)$course->id, 0, 'Before');
        $source = ['courseid' => (int)$course->id, 'checkpoint' => $checkpoint];
        $spoil = function () use ($DB, $page, $source): array {
            $DB->set_field('page', 'name', 'Bad', ['id' => $page->id]);
            return array_column(batch::from_source($source)->preview()['activities'], 'expected', 'cmid');
        };
        undo::queue($source, $spoil(), '', false);
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(undo::class);
        ob_end_clean();
        $this->assertSame('Good', $DB->get_field('page', 'name', ['id' => $page->id]));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridto);
        $this->assertStringContainsString(get_string('batchdone', 'local_rewind', 1), $messages[0]->fullmessage);

        // Rights count when the task runs, not when it was asked for.
        undo::queue($source, $spoil(), '', false);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        role_unassign($role, $teacher->id, \context_course::instance($course->id)->id);
        $sink->clear();
        ob_start();
        $this->runAdhocTasks(undo::class);
        ob_end_clean();
        $this->assertSame('Bad', $DB->get_field('page', 'name', ['id' => $page->id]));
        $this->assertSame(get_string('norightanymore', 'local_rewind'), $sink->get_messages()[0]->fullmessage);
    }
}
