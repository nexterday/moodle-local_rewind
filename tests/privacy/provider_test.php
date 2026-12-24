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

namespace local_rewind\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_rewind\local\checkpoints;
use local_rewind\local\store;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var \stdClass[] Two teachers. */
    private array $teachers;

    /** @var \context_module[] Two activities, each with a snapshot of each teacher. */
    private array $contexts;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->teachers = [
            $generator->create_and_enrol($course, 'editingteacher'),
            $generator->create_and_enrol($course, 'editingteacher'),
        ];
        $this->contexts = [];
        foreach (['Rivers', 'Lakes'] as $name) {
            $page = $generator->create_module('page', ['course' => $course->id, 'name' => $name]);
            $DB->delete_records('local_rewind_snapshot', ['cmid' => $page->cmid]);
            foreach ($this->teachers as $teacher) {
                $DB->set_field('page', 'name', "$name of {$teacher->id}", ['id' => $page->id]);
                store::capture($page->cmid, 'edit', $teacher->id);
            }
            $this->contexts[] = \context_module::instance($page->cmid);
        }
        $this->assertEquals(4, $DB->count_records('local_rewind_snapshot'));
    }

    /**
     * Counts the snapshots a teacher is named in.
     *
     * @param \context_module $context
     * @param \stdClass $teacher
     * @return int
     */
    private function count_snapshots(\context_module $context, \stdClass $teacher): int {
        global $DB;
        return $DB->count_records('local_rewind_snapshot', ['cmid' => $context->instanceid, 'userid' => $teacher->id]);
    }

    /**
     * The table with the names of the teachers is declared.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('local_rewind'))->get_collection();
        $names = array_map(fn($item): string => $item->get_name(), $items);
        $this->assertSame(['local_rewind_snapshot', 'local_rewind_course', 'local_rewind_checkpoint'], $names);
        foreach ($items as $item) {
            $this->assertArrayHasKey('userid', $item->get_privacy_fields());
        }
    }

    /**
     * Activities and people are found.
     */
    public function test_contexts_and_users(): void {
        $expected = array_map(fn(\context_module $context) => $context->id, $this->contexts);
        $contextlist = provider::get_contexts_for_userid((int)$this->teachers[0]->id);
        $this->assertEqualsCanonicalizing($expected, $contextlist->get_contextids());
        $student = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid((int)$student->id));

        store::delete($this->contexts[1]->instanceid);
        store::capture($this->contexts[1]->instanceid, 'baseline');
        $userlist = new userlist($this->contexts[0], 'local_rewind');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(array_column($this->teachers, 'id'), $userlist->get_userids());
        $userlist = new userlist($this->contexts[1], 'local_rewind');
        provider::get_users_in_context($userlist);
        $this->assertCount(0, $userlist);
    }

    /**
     * The export has the versions of the person in the approved activities only.
     */
    public function test_export(): void {
        $approved = new approved_contextlist($this->teachers[0], 'local_rewind', [$this->contexts[0]->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($this->contexts[0])->get_data([get_string('pluginname', 'local_rewind')]);
        $this->assertCount(1, $data->versions);
        $this->assertSame(get_string('source_edit', 'local_rewind'), $data->versions[0]['source']);
        $this->assertFalse(writer::with_context($this->contexts[1])->has_any_data());
    }

    /**
     * Versions of sections and checkpoints belong to the course, checkpoints of one activity to the activity.
     */
    public function test_course(): void {
        global $DB;
        [$teacher, $other] = $this->teachers;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $this->contexts[0]->instanceid]);
        $context = \context_course::instance($courseid);
        $DB->delete_records('local_rewind_course');
        $this->setUser($teacher);
        checkpoints::create($courseid, 0, 'Whole course');
        checkpoints::create($courseid, (int)$this->contexts[0]->instanceid, 'One page');
        $this->setUser($other);
        checkpoints::create($courseid, 0, 'Of somebody else');
        $this->assertContainsEquals($context->id, provider::get_contexts_for_userid((int)$teacher->id)->get_contextids());
        $userlist = new userlist($context, 'local_rewind');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(array_column($this->teachers, 'id'), $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($teacher, 'local_rewind', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_rewind')]);
        $this->assertSame(['Whole course'], array_column($data->checkpoints, 'name'));
        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_rewind', [$context->id]));
        $names = $DB->get_records_menu('local_rewind_checkpoint', ['userid' => $teacher->id], '', 'id, name');
        $this->assertSame(['One page'], array_values($names));
        $this->assertEquals(3, $DB->count_records('local_rewind_checkpoint'));
    }

    /**
     * A deletion keeps the versions but not the names.
     */
    public function test_delete(): void {
        global $DB;
        [$first, $second] = $this->teachers;
        [$rivers, $lakes] = $this->contexts;
        provider::delete_data_for_user(new approved_contextlist($first, 'local_rewind', [$rivers->id]));
        $this->assertSame(0, $this->count_snapshots($rivers, $first));
        $this->assertSame(1, $this->count_snapshots($rivers, $second));
        $this->assertSame(1, $this->count_snapshots($lakes, $first));

        provider::delete_data_for_users(new approved_userlist($lakes, 'local_rewind', [$second->id]));
        $this->assertSame(1, $this->count_snapshots($lakes, $first));
        $this->assertSame(0, $this->count_snapshots($lakes, $second));

        provider::delete_data_for_all_users_in_context($lakes);
        $this->assertSame(0, $this->count_snapshots($lakes, $first));
        $this->assertSame(1, $this->count_snapshots($rivers, $second));
        $this->assertEquals(4, $DB->count_records('local_rewind_snapshot'));
    }
}
