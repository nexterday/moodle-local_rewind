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

use local_rewind\hook\register_adapters;
use local_rewind\local\adapter\common;
use local_rewind\local\adapter\label;
use local_rewind\local\config;
use local_rewind\local\registry;
use local_rewind\local\retention;
use local_rewind\local\secrets;
use local_rewind\local\store;

#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(retention::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(secrets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\common::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\first_recording::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\cleanup::class)]
/**
 * What is recorded, for how long, and what is never kept.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\config
 * @covers     \local_rewind\local\registry
 * @covers     \local_rewind\local\retention
 * @covers     \local_rewind\local\secrets
 * @covers     \local_rewind\local\store
 * @covers     \local_rewind\local\adapter\common
 * @covers     \local_rewind\task\first_recording
 * @covers     \local_rewind\task\cleanup
 */
final class foundation_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    public function test_first_recording_covers_existing_activities(): void {
        global $DB;
        set_config('enabled', 0, 'local_rewind');
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id]);
        $url = $this->getDataGenerator()->create_module('url', ['course' => $course->id]);
        $this->assertEquals(0, $DB->count_records('local_rewind_snapshot'));

        (new task\first_recording())->execute();
        $this->assertEquals(0, $DB->count_records('local_rewind_snapshot'), 'Switched off means off.');

        set_config('enabled', 1, 'local_rewind');
        set_config('excluded', 'url,choice', 'local_rewind');
        (new task\first_recording())->execute();
        $this->assertEquals('baseline', store::latest($page->cmid)->source);
        $this->assertEquals($course->id, store::latest($page->cmid)->courseid);
        $this->assertNotNull(store::latest($label->cmid));
        $this->assertNull(store::latest($url->cmid));

        // An activity type that is switched on later is recorded too.
        set_config('excluded', '', 'local_rewind');
        (new task\first_recording())->execute();
        $this->assertNotNull(store::latest($url->cmid));
        $this->assertEquals(3, $DB->count_records('local_rewind_snapshot'));
    }

    public function test_types_without_adapter_only_keep_common_settings(): void {
        $course = $this->getDataGenerator()->create_course();
        $url = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id, 'name' => 'Tool', 'password' => 'topsecret', 'toolurl' => 'https://example.com/',
        ]);
        $state = store::latest($url->cmid)->state;
        $this->assertStringContainsString('Tool', $state);
        $this->assertStringNotContainsString('topsecret', $state);
        $this->assertStringNotContainsString('instance.toolurl', $state);
        $this->assertFalse(registry::create(get_coursemodule_from_id('', $url->cmid))->can_restore());

        $this->setAdminUser();
        $restorer = new local\restorer(store::latest($url->cmid));
        $this->expectExceptionMessage(get_string('notsupported', 'local_rewind'));
        $restorer->restore('');
    }

    public function test_passwords_are_never_kept(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'quizpassword' => 'delta42']);
        $snapshot = store::latest($quiz->cmid);
        $this->assertStringNotContainsString('delta42', $snapshot->state);
        $this->assertStringContainsString('mark:', $snapshot->state);

        // Versions of earlier releases are cleaned.
        $state = json_decode($snapshot->state, true);
        $hash = $snapshot->statehash;
        $state['instance.password'] = 'delta42';
        $DB->update_record('local_rewind_snapshot', ['id' => $snapshot->id, 'state' => json_encode($state)]);
        store::remove_secrets();
        $this->assertStringNotContainsString('delta42', store::get($snapshot->id)->state);
        $this->assertSame($hash, store::get($snapshot->id)->statehash);
        $this->assertNotSame(secrets::mark('a'), secrets::mark('b'));
        $this->assertSame('', secrets::mark(''));
    }

    public function test_space_is_limited(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $other = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        foreach (range(1, 4) as $number) {
            $DB->set_field('page', 'content', str_repeat((string)$number, 400 * 1024), ['id' => $page->id]);
            store::capture($page->cmid, 'edit', $number);
        }
        $ids = $DB->get_fieldset_select('local_rewind_snapshot', 'id', 'cmid = ?', [$page->cmid]);
        $this->assertSame(0, retention::limit_size(), 'Without a limit nothing goes.');
        $DB->insert_record('local_rewind_checkpoint_item', ['checkpointid' => 1, 'snapshotid' => min($ids)]);
        set_config('maxsize', 1, 'local_rewind');
        $this->assertSame(3, retention::limit_size());
        // The newest one of each activity and the one of the checkpoint are left.
        $left = $DB->get_fieldset_select('local_rewind_snapshot', 'id', 'cmid = ?', [$page->cmid]);
        $this->assertEqualsCanonicalizing([min($ids), max($ids)], $left);
        $this->assertNotNull(store::latest($other->cmid));
    }

    public function test_adapters_of_other_plugins(): void {
        $course = $this->getDataGenerator()->create_course();
        $wiki = $this->getDataGenerator()->create_module('wiki', ['course' => $course->id]);
        $cm = get_coursemodule_from_id('', $wiki->cmid);
        $this->redirectHook(register_adapters::class, fn(register_adapters $hook) => $hook->add('wiki', label::class));
        $this->assertInstanceOf(label::class, registry::create($cm));
        $this->assertTrue(registry::restorable('wiki'));

        // A wrong or broken adapter stops nothing.
        $this->redirectHook(register_adapters::class, fn(register_adapters $hook) => $hook->add('wiki', \stdClass::class));
        $this->assertInstanceOf(common::class, registry::create($cm));
        $this->assertDebuggingCalled();
        $broken = get_class(new class ($cm, new \stdClass(), \context_module::instance($cm->id), true) extends label {
            /**
             * Fails unless it is told not to.
             *
             * @param \stdClass $cm
             * @param \stdClass $instance
             * @param \context_module $context
             * @param bool $works
             */
            public function __construct(\stdClass $cm, \stdClass $instance, \context_module $context, bool $works = false) {
                parent::__construct($cm, $instance, $context);
                if (!$works) {
                    throw new \coding_exception('Broken');
                }
            }
        });
        $this->redirectHook(register_adapters::class, fn(register_adapters $hook) => $hook->add('wiki', $broken));
        $this->assertInstanceOf(common::class, registry::create($cm));
        $this->assertDebuggingCalled();
        $this->stopHookRedirections();
    }

    public function test_retention(): void {
        set_config('keepall', 10, 'local_rewind');
        set_config('keepdaily', 100, 'local_rewind');
        set_config('maxversions', 5, 'local_rewind');
        $now = 1800000000;
        $day = fn(int $id, float $days, int $checkpoint = 0): \stdClass
            => (object)['id' => $id, 'timecreated' => (int)($now - $days * DAYSECS), 'checkpoint' => $checkpoint];
        // Two on one old day: the later one stays. Too old goes, unless it belongs to a checkpoint.
        $versions = [$day(9, 1), $day(8, 1.001), $day(7, 50), $day(6, 50.0001), $day(5, 200), $day(4, 300, 1)];
        $this->assertSame([6, 5], retention::surplus($versions, $now));
        // The newest version stays at any age.
        $this->assertSame([], retention::surplus([$day(1, 5000)], $now));
        // The number is limited.
        $many = array_map(fn(int $id): \stdClass => $day(100 - $id, $id / 100), range(1, 8));
        $this->assertSame([94, 93, 92], retention::surplus($many, $now));
    }

    public function test_cleanup_and_erase(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1700000000);
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'content' => 'One']);
        $first = store::latest($page->cmid);
        $DB->set_field('page', 'content', 'Two', ['id' => $page->id]);
        $second = store::capture($page->cmid, 'edit');
        $this->assertEquals(1, $second->changes);
        $DB->set_field('page', 'content', 'Three', ['id' => $page->id]);
        $third = store::capture($page->cmid, 'edit');
        $this->assertEquals([$first->id, $second->id], store::up_to($second));

        $clock->bump(400 * DAYSECS);
        $DB->insert_record('local_rewind_checkpoint_item', [
            'checkpointid' => $DB->insert_record('local_rewind_checkpoint', [
                'courseid' => $course->id, 'name' => 'Exam', 'timecreated' => 1,
            ]),
            'snapshotid' => $first->id,
        ]);
        ob_start();
        (new task\cleanup())->execute();
        ob_end_clean();
        $this->assertEquals([$third->id, $first->id], array_keys(store::history($page->cmid)));

        store::erase($first->id);
        $this->assertEquals(0, $DB->count_records('local_rewind_checkpoint_item'));
    }

    public function test_changes_of_questions_in_a_row_are_one_version(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $before = count(store::history($quiz->cmid));
        foreach ([1, 2, 3] as $heading) {
            $DB->set_field('quiz_sections', 'heading', "Part $heading", ['quizid' => $quiz->id]);
            store::capture($quiz->cmid, 'structure', 5);
        }
        $this->assertCount($before + 1, store::history($quiz->cmid));
        $DB->set_field('quiz_sections', 'heading', 'Somebody else', ['quizid' => $quiz->id]);
        store::capture($quiz->cmid, 'structure', 6);
        $clock->bump(HOURSECS);
        $DB->set_field('quiz_sections', 'heading', 'Later', ['quizid' => $quiz->id]);
        store::capture($quiz->cmid, 'structure', 6);
        $this->assertCount($before + 3, store::history($quiz->cmid));
    }
}
