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

use local_rewind\local\batch;
use local_rewind\local\checkpoints;
use local_rewind\local\course_restorer;
use local_rewind\local\course_state;
use local_rewind\local\course_timeline;
use local_rewind\local\restorer;
use local_rewind\local\store;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(batch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(checkpoints::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_restorer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_timeline::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(event\checkpoint_created::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(event\checkpoint_deleted::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(event\course_restored::class)]
/**
 * Checkpoints, course history and undoing several changes at once.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\batch
 * @covers     \local_rewind\local\checkpoints
 * @covers     \local_rewind\local\course_restorer
 * @covers     \local_rewind\local\course_state
 * @covers     \local_rewind\local\course_timeline
 * @covers     \local_rewind\event\checkpoint_created
 * @covers     \local_rewind\event\checkpoint_deleted
 * @covers     \local_rewind\event\course_restored
 */
final class course_test extends \advanced_testcase {
    /** @var \frozen_clock */
    private \frozen_clock $clock;

    /** @var stdClass */
    private stdClass $course;

    /** @var stdClass */
    private stdClass $teacher;

    /** @var stdClass */
    private stdClass $colleague;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->clock = $this->mock_clock_with_frozen(1750000000);
        $this->course = $this->getDataGenerator()->create_course(['numsections' => 3], ['createsections' => true]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->colleague = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * A page in a section.
     *
     * @param string $name
     * @param int $section
     * @return int course module id
     */
    private function page(string $name, int $section = 1): int {
        return (int)$this->getDataGenerator()->create_module(
            'page',
            ['course' => $this->course->id, 'name' => $name, 'content' => "Text of $name"],
            ['section' => $section]
        )->cmid;
    }

    /**
     * Changes the name of an activity as a person, some time later.
     *
     * @param int $cmid
     * @param string $name
     * @param stdClass $user
     */
    private function rename(int $cmid, string $name, stdClass $user): void {
        $this->clock->bump(HOURSECS);
        $this->setUser($user);
        \core_courseformat\formatactions::cm($this->course)->rename($cmid, $name);
    }

    /**
     * Name of an activity.
     *
     * @param int $cmid
     * @return string
     */
    private function activity_name(int $cmid): string {
        return get_coursemodule_from_id('', $cmid)->name;
    }

    /**
     * Everything that can be restored.
     *
     * @param array $preview
     * @return string[] course module id => hash
     */
    private function chosen(array $preview): array {
        return array_filter(array_column($preview['activities'], 'expected', 'cmid'));
    }

    public function test_back_to_a_checkpoint(): void {
        global $DB;
        [$a, $b] = [$this->page('A'), $this->page('B')];
        $sink = $this->redirectEvents();
        $id = checkpoints::create((int)$this->course->id, 0, '  Before the exam ');
        $events = $sink->get_events();
        $sink->close();
        $this->assertInstanceOf(event\checkpoint_created::class, end($events));
        $this->assertEquals(3, $DB->count_records('local_rewind_checkpoint_item', ['checkpointid' => $id]));
        $checkpoint = checkpoints::get($id, (int)$this->course->id);
        $this->assertSame('Before the exam', $checkpoint->name);
        $this->assertSame([], batch::from_checkpoint($checkpoint)->preview()['activities']);

        $this->rename($a, 'Changed', $this->teacher);
        $new = $this->page('New');
        $batch = batch::from_checkpoint($checkpoint);
        $preview = $batch->preview();
        $this->assertSame([$a], array_keys($this->chosen($preview)));
        $results = $batch->run($this->chosen($preview), '', false);
        $this->assertSame([''], array_column($results, 'error'));
        $this->assertSame(['A', 'B', 'New'], [$this->activity_name($a), $this->activity_name($b), $this->activity_name($new)]);

        // The versions survive the checkpoint.
        checkpoints::rename($checkpoint, 'Exam');
        checkpoints::delete($checkpoint);
        $this->assertEquals(0, $DB->count_records('local_rewind_checkpoint_item'));
        $this->assertNotNull(store::latest($b));
    }

    public function test_checkpoint_limits(): void {
        global $DB;
        $page = $this->page('A');
        for ($i = 0; $i < checkpoints::MAXCOUNT; $i++) {
            $DB->insert_record('local_rewind_checkpoint', ['courseid' => $this->course->id, 'name' => 'x', 'timecreated' => 1]);
        }
        try {
            checkpoints::create((int)$this->course->id, $page, 'One too many');
            $this->fail('There is no limit.');
        } catch (\moodle_exception $e) {
            $this->assertSame('checkpointtoomany', $e->errorcode);
        }
        $this->expectExceptionMessage(get_string('checkpointnoname', 'local_rewind'));
        checkpoints::create((int)$this->course->id, $page, ' ');
    }

    public function test_undo_a_period_of_one_person(): void {
        [$a, $b, $c] = [$this->page('A'), $this->page('B'), $this->page('C')];
        $this->rename($a, 'A1', $this->teacher);
        $since = $this->clock->time() + 1;
        $this->rename($a, 'A2', $this->teacher);
        $this->rename($a, 'A3', $this->teacher);
        $this->rename($b, 'B1', $this->teacher);
        $this->rename($b, 'B2', $this->colleague);
        $this->rename($c, 'C1', $this->colleague);
        $this->setUser($this->teacher);
        $new = $this->page('New');

        $batch = batch::from_period((int)$this->course->id, $since, (int)$this->teacher->id);
        $preview = $batch->preview();
        $this->assertSame([$a], array_keys($this->chosen($preview)));
        $reasons = array_column($preview['activities'], 'reason', 'cmid');
        $this->assertSame('otherperson', $reasons[$b]);
        $this->assertArrayNotHasKey($c, $reasons);
        // What the generator has created was recorded by the teacher as a first version.
        $this->assertSame('created', $reasons[$new]);
        // A prepared request cannot restore what was left out.
        $this->assertSame([], $batch->run([$b => 'x', $c => 'x'], '', true));
        $batch->run($this->chosen($preview), '', false);
        $this->assertSame(['A1', 'B2', 'C1'], [$this->activity_name($a), $this->activity_name($b), $this->activity_name($c)]);

        // Everybody: the work of both goes back.
        $batch = batch::from_period((int)$this->course->id, $since, 0);
        $batch->run($this->chosen($batch->preview()), '', false);
        $this->assertSame(['B', 'C'], [$this->activity_name($b), $this->activity_name($c)]);
    }

    public function test_one_failure_does_not_stop_the_others(): void {
        [$a, $b] = [$this->page('A'), $this->page('B')];
        $since = $this->clock->time() + 1;
        $this->rename($a, 'A1', $this->teacher);
        $this->rename($b, 'B1', $this->teacher);
        $batch = batch::from_period((int)$this->course->id, $since, 0);
        $chosen = $this->chosen($batch->preview());
        $chosen[$a] = 'outdated';
        $results = $batch->run($chosen, '', false);
        $this->assertSame([get_string('changedsince', 'local_rewind'), ''], array_column($results, 'error'));
        $this->assertSame(['A1', 'B'], [$this->activity_name($a), $this->activity_name($b)]);
    }

    public function test_sections_and_order(): void {
        global $DB;
        [$a, $b, $c] = [$this->page('A', 1), $this->page('B', 1), $this->page('C', 2)];
        $modinfo = get_fast_modinfo($this->course);
        $second = $modinfo->get_section_info(2);
        $context = \context_course::instance($this->course->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'course', 'filearea' => 'section', 'itemid' => $second->id,
            'filepath' => '/', 'filename' => 'map.png',
        ], 'map');
        $actions = \core_courseformat\formatactions::section($this->course);
        $actions->update($second, ['name' => 'Rivers', 'summary' => '<img src="@@PLUGINFILE@@/map.png">']);
        $version = course_state::try_capture((int)$this->course->id, 'edit', 1);
        $before = course_state::read((int)$this->course->id);

        $this->clock->bump(HOURSECS);
        // The course is turned upside down, and something new arrives.
        get_file_storage()->delete_area_files($context->id, 'course', 'section', $second->id);
        $actions->update(get_fast_modinfo($this->course)->get_section_info(2), ['name' => 'Oops', 'summary' => '']);
        move_section_to($this->course, 2, 1, true);
        $this->resetDebugging();
        $new = $this->page('New', 3);
        foreach ([2 => [$b, $c], 1 => [$a]] as $number => $cmids) {
            $sectionid = $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => $number]);
            $DB->set_field('course_sections', 'sequence', implode(',', $cmids), ['id' => $sectionid]);
            $DB->set_field_select('course_modules', 'section', $sectionid, 'id IN (' . implode(',', $cmids) . ')');
        }
        \course_modinfo::purge_course_cache((int)$this->course->id);
        rebuild_course_cache((int)$this->course->id);

        $now = course_state::read((int)$this->course->id);
        $this->assertNotEquals($before, $now);
        $restorer = new course_restorer($version);
        $sink = $this->redirectEvents();
        $this->assertTrue($restorer->restore($restorer->hash($now)));
        $this->assertCount(1, array_filter($sink->get_events(), fn($event) => $event instanceof event\course_restored));
        $sink->close();
        $after = course_state::read((int)$this->course->id);
        $this->assertSame([$new], $after[3]['sequence']);
        $before[3]['sequence'] = [$new];
        $this->assertEquals($before, $after);
        $this->assertSame([[$a, $b], [$c]], [$after[1]['sequence'], $after[2]['sequence']]);
        $this->assertEquals($after[2]['id'], $DB->get_field('course_modules', 'section', ['id' => $c]));
        $this->assertFalse($restorer->restore($restorer->hash($after)), 'There is nothing left to do.');
    }

    public function test_sections_beside_subsections(): void {
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $this->getDataGenerator()->create_module('subsection', ['course' => $this->course->id, 'name' => 'Part'], ['section' => 1]);
        $page = $this->page('A', 1);
        $before = course_state::read((int)$this->course->id);
        $this->assertCount(1, array_filter(array_column($before, 'component')));
        $version = course_state::try_capture((int)$this->course->id, 'edit', (int)$this->teacher->id);
        $section = get_fast_modinfo($this->course)->get_section_info(3);
        course_update_section($this->course, $section, ['name' => 'Oops']);
        $second = get_fast_modinfo($this->course)->get_section_info(2);
        delete_mod_from_section($page, get_fast_modinfo($this->course)->get_cm($page)->section);
        course_add_cm_to_section($this->course, $page, $second->section);
        move_section_to($this->course, 3, 1, true);
        // Newer versions of Moodle have other functions for this.
        $this->resetDebugging();
        $restorer = new course_restorer($version);
        $this->assertTrue($restorer->restore($restorer->hash(course_state::read((int)$this->course->id))));
        $this->assertSame($before, course_state::read((int)$this->course->id));
    }

    public function test_sections_need_the_right_to_move(): void {
        global $DB;
        $version = course_state::try_capture((int)$this->course->id, 'edit', 1);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:movesections', CAP_PROHIBIT, $role, \context_course::instance($this->course->id), true);
        $this->expectExceptionMessage(get_string('rewind:restorecourse', 'local_rewind'));
        (new course_restorer($version))->restore('');
    }

    public function test_course_history(): void {
        global $DB;
        [$a, $b] = [$this->page('A'), $this->page('B')];
        $since = $this->clock->time() + 1;
        $this->rename($a, 'A1', $this->teacher);
        $this->rename($b, 'B1', $this->colleague);
        $all = new course_timeline((int)$this->course->id, $since);
        $this->assertEquals(2, $all->count());
        $this->assertSame(['B1', 'A1'], array_column($all->page(0), 'name'));
        $own = new course_timeline((int)$this->course->id, $since, (int)$this->teacher->id);
        $this->assertSame([fullname($this->teacher)], array_column($own->page(0), 'who'));
        $this->assertEquals(1, (new course_timeline((int)$this->course->id, $since, 0, $b))->count());
        $this->assertArrayHasKey($this->colleague->id, course_timeline::people((int)$this->course->id));

        // An activity whose history somebody may not see does not appear.
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/rewind:view', CAP_PROHIBIT, $role, \context_module::instance($b), true);
        $this->setUser($this->teacher);
        $this->assertSame(['A1'], array_column((new course_timeline((int)$this->course->id, $since))->page(0), 'name'));
        // Nor do the people who only changed that one.
        $DB->delete_records('local_rewind_course', ['courseid' => $this->course->id]);
        $this->assertSame([(int)$this->teacher->id], array_keys(course_timeline::people((int)$this->course->id)));
    }

    public function test_hidden_activities_stay_hidden(): void {
        global $DB;
        $page = $this->page('Secret');
        $checkpoint = checkpoints::get(checkpoints::create((int)$this->course->id, 0, 'Start'), (int)$this->course->id);
        $this->rename($page, 'Changed', $this->colleague);
        set_coursemodule_visible($page, 0);
        $batch = batch::from_checkpoint($checkpoint);
        $chosen = $this->chosen($batch->preview());
        $this->assertSame([$page], array_keys($chosen));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/course:viewhiddenactivities', CAP_PROHIBIT, $role, $context, true);
        \course_modinfo::clear_instance_cache();
        $this->assertSame([], $batch->preview()['activities']);
        $this->assertSame([], $batch->run($chosen, '', true));
        $this->assertSame('Changed', $this->activity_name($page));
        $this->assertSame([], checkpoints::visible_activities((int)$this->course->id));
    }

    public function test_only_what_was_shown_comes_back(): void {
        $page = $this->page('A');
        $since = $this->clock->time() + 1;
        $this->rename($page, 'B', $this->teacher);
        $this->rename($page, 'C', $this->teacher);
        $batch = batch::from_period((int)$this->course->id, $since, 0);
        $chosen = $this->chosen($batch->preview());
        // Before the button is pressed, the first version disappears, for example at night. Then another one would come back.
        $history = array_values(store::history($page));
        store::erase((int)$history[2]->id);
        $results = batch::from_period((int)$this->course->id, $since, 0)->run($chosen, '', true);
        $this->assertNotContains('', array_column($results, 'error'));
        $this->assertSame('C', $this->activity_name($page));
        // The same present state with another version is another plan.
        $this->assertNotSame((new restorer($history[1]))->plan()->hash(), (new restorer($history[0]))->plan()->hash());
    }

    public function test_an_activity_that_may_not_be_moved_stays(): void {
        global $DB;
        [$a, $b] = [$this->page('A'), $this->page('B')];
        $version = course_state::try_capture((int)$this->course->id, 'edit', 1);
        $section = get_fast_modinfo($this->course)->get_section_info(2);
        moveto_module(get_fast_modinfo($this->course)->get_cm($a), $section);
        $this->resetDebugging();
        rebuild_course_cache((int)$this->course->id, true);
        $now = course_state::read((int)$this->course->id);
        $restorer = new course_restorer($version);
        $this->assertNotSame($now, $restorer->target($now));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $role, \context_module::instance($a), true);
        $this->assertSame($now, $restorer->target($now));
        $this->assertFalse($restorer->restore($restorer->hash($now)));
    }

    public function test_restrictions_of_sections_with_missing_groups_stay_away(): void {
        global $DB;
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $section = get_fast_modinfo($this->course)->get_section_info(2);
        $rule = json_encode(\core_availability\tree::get_root_json([\availability_group\condition::get_json((int)$group->id)]));
        $DB->set_field('course_sections', 'availability', $rule, ['id' => $section->id]);
        $version = course_state::try_capture((int)$this->course->id, 'edit', 1);
        $DB->set_field('course_sections', 'availability', null, ['id' => $section->id]);
        $now = course_state::read((int)$this->course->id);
        $restorer = new course_restorer($version);
        $this->assertSame($rule, $restorer->target($now)[2]['availability']);
        groups_delete_group($group->id);
        $this->assertSame($now, $restorer->target($now));
    }

    public function test_files_of_sections_name_nobody(): void {
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        $record = [
            'contextid' => \context_course::instance($this->course->id)->id, 'component' => 'course', 'filearea' => 'section',
            'itemid' => $section->id, 'filepath' => '/', 'filename' => 'a.png', 'userid' => $this->teacher->id, 'author' => 'Tom',
        ];
        $storage = get_file_storage();
        $storage->create_file_from_string($record, 'A');
        $storage->create_file_from_string(['filename' => 'b.png'] + $record, 'B');
        $version = course_state::try_capture((int)$this->course->id, 'edit', 1);
        $copies = $storage->get_area_files($record['contextid'], 'local_rewind', 'course', $version->id, 'id', false);
        $this->assertCount(2, $copies);
        foreach ($copies as $copy) {
            $this->assertSame([null, null], [$copy->get_userid(), $copy->get_author()]);
        }
        // A file that never changed keeps its author.
        $storage->get_file($record['contextid'], 'course', 'section', $section->id, '/', 'b.png')->delete();
        $restorer = new course_restorer($version);
        $this->assertTrue($restorer->restore($restorer->hash(course_state::read((int)$this->course->id))));
        $file = $storage->get_file($record['contextid'], 'course', 'section', $section->id, '/', 'a.png');
        $this->assertSame('Tom', $file->get_author());
        $file = $storage->get_file($record['contextid'], 'course', 'section', $section->id, '/', 'b.png');
        $this->assertEquals($this->teacher->id, $file->get_userid());
    }
}
