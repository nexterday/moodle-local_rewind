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

namespace local_rewind\local;

use core_grades\component_gradeitems;
use local_rewind\local\adapter\base;
use moodle_exception;
use stdClass;

/**
 * Brings an activity back to a snapshot, in place, through the functions Moodle uses when a teacher saves the settings.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restorer {
    /** @var bool True while a restore runs, so that the observer does not record it as an edit. */
    public static bool $running = false;

    /** @var string[] Columns of course_modules with completion rules. The expected date is not a rule. */
    private const COMPLETION = ['cm.completion', 'cm.completiongradeitemnumber', 'cm.completionview', 'cm.completionpassgrade'];

    /** @var string[] Settings with a right of their own. The form leaves some of them out instead of locking them. */
    private const RIGHTS = [
        'cm.visible' => 'moodle/course:activityvisibility',
        'cm.visibleoncoursepage' => 'moodle/course:activityvisibility',
        'cm.lang' => 'moodle/course:setforcedlanguage',
        'cm.downloadcontent' => 'moodle/course:configuredownloadcontent',
    ];

    /** @var string[] Kinds of student data that the message after a restore names. */
    private const REPORTED = ['submissions', 'attempts', 'posts', 'answers', 'grades', 'completion'];

    /** @var stdClass */
    private readonly stdClass $cm;

    /** @var stdClass */
    private readonly stdClass $course;

    /** @var array state of the snapshot */
    private readonly array $then;

    /**
     * Constructor.
     *
     * @param stdClass $snapshot
     */
    public function __construct(
        /** @var stdClass */
        private readonly stdClass $snapshot,
    ) {
        $this->cm = get_coursemodule_from_id('', $snapshot->cmid, 0, false, MUST_EXIST);
        $this->course = get_course($this->cm->course);
        $this->then = json_decode($snapshot->state, true);
    }

    /** @var form|null */
    private ?form $form = null;

    /**
     * The settings form of the activity.
     *
     * @return form
     */
    public function form(): form {
        return $this->form ??= new form($this->cm, $this->course, $this->current_data());
    }

    /**
     * The adapter of the activity as it is now.
     *
     * @return base
     */
    private function adapter(): base {
        return base::create($this->cm)->compare_with($this->then);
    }

    /**
     * Works out what would change and what has to stay.
     *
     * @param selection|null $selection what the teacher has chosen, null for everything
     * @return plan
     */
    public function plan(?selection $selection = null): plan {
        $adapter = $this->adapter();
        $now = state::read($this->cm, $adapter);
        $different = state::differences($adapter, $now, $this->then);
        $guards = $this->guards($adapter, $now, $different);
        $kept = array_intersect_key($guards, array_flip($different));
        $target = $this->then;
        // Settings the snapshot does not know, for example after an upgrade, stay as they are.
        $partial = state::partial($adapter, $this->then);
        $kept += array_fill_keys(array_filter(
            array_diff($different, array_keys($this->then)),
            fn(string $key): bool => $partial || preg_match('/^(instance|cm|grade)\./', $key)
        ), 'unknown');
        foreach (array_keys($kept) as $key) {
            unset($target[$key]);
            if (array_key_exists($key, $now)) {
                $target[$key] = $now[$key];
            }
        }
        if ($selection && !$selection->all()) {
            $target = $selection->apply($adapter, $now, $target);
        }
        $target = $adapter->complete($now, $target);
        $changes = array_values(array_diff(state::differences($adapter, $now, $target), array_keys($kept)));
        return new plan(
            $now,
            $target,
            $changes,
            $kept,
            (bool)array_intersect($changes, self::completion_keys($adapter)),
            array_intersect_key($adapter->effects($now, $target), array_flip($changes)),
            $this->problems($adapter, $target, $changes),
            (int)$this->snapshot->id
        );
    }

    /**
     * Dates that would be in the wrong order, because only one of them comes back.
     *
     * @param base $adapter
     * @param array $target
     * @param string[] $changes
     * @return array[] pairs of state keys
     */
    private function problems(base $adapter, array $target, array $changes): array {
        return array_values(array_filter($adapter->order(), function (array $pair) use ($target, $changes): bool {
            [$first, $second] = [(int)($target[$pair[0]] ?? 0), (int)($target[$pair[1]] ?? 0)];
            // If both come back, the teacher once saved them like this.
            return $first && $second && $first > $second && count(array_intersect($pair, $changes)) === 1;
        }));
    }

    /**
     * All keys that must not be changed.
     *
     * @param base $adapter
     * @param array $now
     * @param string[] $different
     * @return string[] key => reason
     */
    private function guards(base $adapter, array $now, array $different): array {
        global $DB;
        $context = \context_module::instance($this->cm->id);
        $refused = array_filter(self::RIGHTS, fn(string $capability): bool => !has_capability($capability, $context));
        $guards = array_fill_keys(array_keys($refused), 'locked') + $adapter->guards($now, $this->then);
        $completionkeys = self::completion_keys($adapter);
        // Unlocking completion makes Moodle delete all completion data and views of the activity.
        $where = ['coursemoduleid' => $this->cm->id];
        if ($DB->record_exists('course_modules_completion', $where) || $DB->record_exists('course_modules_viewed', $where)) {
            $guards += array_fill_keys($completionkeys, 'completion');
        }
        foreach ($this->form()->locked() as $name) {
            foreach (["instance.$name", "cm.$name"] as $key) {
                if (!in_array($key, $completionkeys, true)) {
                    $guards += [$key => 'locked'];
                }
            }
        }
        $secret = array_filter($different, fn(string $key): bool => !str_starts_with($key, 'file.') && secrets::is_secret($key));
        return array_fill_keys($secret, 'secret') + $guards + $this->missing($different);
    }

    /**
     * Settings that point to something that no longer exists.
     *
     * @param string[] $different
     * @return string[] key => reason
     */
    private function missing(array $different): array {
        global $DB;
        $missing = [];
        foreach ($different as $key) {
            $value = (int)($this->then[$key] ?? 0);
            $table = match (true) {
                $key === 'cm.groupingid', $key === 'instance.teamsubmissiongroupingid' => 'groupings',
                str_ends_with($key, '.gradecat') => 'grade_categories',
                default => null,
            };
            if ($table && $value && !$DB->record_exists($table, ['id' => $value, 'courseid' => $this->course->id])) {
                $missing[$key] = 'missing';
            }
            if ($key === 'cm.availability' && !references::exist($this->then[$key] ?? null, (int)$this->course->id)) {
                $missing[$key] = 'missing';
            }
        }
        return $missing;
    }

    /**
     * State keys with completion rules.
     *
     * @param base $adapter
     * @return string[]
     */
    public static function completion_keys(base $adapter): array {
        return array_merge(
            self::COMPLETION,
            array_map(fn(string $column): string => "instance.$column", $adapter->completion_columns())
        );
    }

    /**
     * What Moodle would load into the settings form now. Checks the capability to manage activities.
     *
     * @return stdClass
     */
    private function current_data(): stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        [, , , $data] = get_moduleinfo_data(clone $this->cm, $this->course);
        $data->update = $this->cm->id;
        return $data;
    }

    /**
     * Restores the snapshot, or changes nothing at all.
     *
     * @param string $expected hash of the state the user has seen
     * @param selection|null $selection what the teacher has chosen, null for everything
     * @param bool $accepted whether the teacher has agreed to the effects on students
     * @return plan what was done
     */
    public function restore(string $expected, ?selection $selection = null, bool $accepted = false): plan {
        $lock = \core\lock\lock_config::get_lock_factory('local_rewind')->get_lock("cm{$this->cm->id}", 10);
        if (!$lock) {
            throw new moodle_exception('locktimeout');
        }
        self::$running = true;
        try {
            if (!base::create($this->cm)?->can_restore()) {
                throw new moodle_exception('notsupported', 'local_rewind');
            }
            $plan = $this->plan($selection);
            if ($plan->hash() !== $expected) {
                throw new moodle_exception('changedsince', 'local_rewind');
            }
            if ($plan->problems) {
                $names = array_map([label::class, 'name'], $plan->problems[0]);
                throw new moodle_exception('wrongorder', 'local_rewind', '', ['first' => $names[0], 'second' => $names[1]]);
            }
            if ($plan->effects && !$accepted) {
                throw new moodle_exception('notaccepted', 'local_rewind');
            }
            if ($plan->changes) {
                $this->apply($plan);
            }
        } finally {
            self::$running = false;
            $lock->release();
        }
        return $plan;
    }

    /**
     * Saves the target state in one transaction and checks the result before the commit.
     *
     * @param plan $plan
     */
    private function apply(plan $plan): void {
        global $DB, $USER;
        // The state that is about to be replaced, so that the restore can be undone too.
        store::capture($this->cm->id, 'baseline');
        $transaction = $DB->start_delegated_transaction();
        try {
            $adapter = $this->adapter();
            $students = new studentdata($adapter, in_array('regrade', $plan->effects, true));
            update_moduleinfo(clone $this->cm, $this->form_data($plan, $adapter), $this->course);
            $adapter->finish($plan->target);
            $this->verify($plan);
            if ($students->damaged()) {
                throw new moodle_exception('studentdata', 'local_rewind');
            }
            $plan->checked = $students->summary();
            $transaction->allow_commit();
            // The adapter may have changed what the course page shows.
            rebuild_course_cache($this->course->id, true);
        } catch (\Throwable $e) {
            try {
                if (!$transaction->is_disposed()) {
                    $transaction->rollback($e);
                }
            } finally {
                rebuild_course_cache($this->course->id, true);
            }
            throw $e;
        }
        store::capture($this->cm->id, 'restore', $USER->id);
        \local_rewind\event\activity_restored::create([
            'objectid' => $this->snapshot->id,
            'context' => \context_module::instance($this->cm->id),
            'other' => ['changed' => count($plan->changes), 'kept' => count($plan->kept)],
        ])->trigger();
    }

    /**
     * The target state as form data.
     *
     * @param plan $plan
     * @param base $adapter
     * @return stdClass
     */
    private function form_data(plan $plan, base $adapter): stdClass {
        $data = $this->current_data();
        foreach ($plan->target as $key => $value) {
            [$group, $name] = explode('.', $key, 2) + [1 => ''];
            if (secrets::is_secret($key)) {
                // The form data already holds the present value.
                continue;
            }
            if ($group === 'instance' || $group === 'cm') {
                $data->$name = $value;
            } else if ($group === 'grade') {
                [$itemnumber, $name] = explode('.', $name);
                $field = component_gradeitems::get_field_name_for_itemnumber("mod_{$this->cm->modname}", (int)$itemnumber, $name);
                $data->$field = $value;
            }
        }
        $data->cmidnumber = (string)$plan->target['cm.idnumber'];
        $data->availabilityconditionsjson = (string)$plan->target['cm.availability'];
        $data->completionusegrade = (int)($plan->target['cm.completiongradeitemnumber'] !== null);
        $data->tags = json_decode($plan->target['tags'], true);
        $data = (new form($this->cm, $this->course, $data))->data();

        $areas = array_keys($adapter->areas() + ['intro' => 0]);
        foreach (array_keys($plan->target) as $key) {
            // An area can have files in the snapshot and not exist now, such as a deleted chapter.
            if (preg_match('~^file\.([a-z]+/\d+)/~', $key, $match)) {
                $areas[] = $match[1];
            }
        }
        $drafts = store::drafts($this->snapshot, array_unique($areas), $plan->target, state::files($this->cm, $adapter));
        $data->introeditor = [
            'text' => (string)$plan->target['instance.intro'],
            'format' => $plan->target['instance.introformat'],
            'itemid' => $drafts['intro'],
        ];
        $adapter->prepare($data, $plan->target, $drafts);
        $data->completionunlocked = (int)$plan->completion;
        return $data;
    }

    /**
     * Says what was checked in the data of students, in words.
     *
     * With separate groups a teacher does not learn how many people of other groups have worked.
     *
     * @param plan $plan after a restore
     * @return string plain text
     */
    public function report(plan $plan): string {
        if (!$plan->checked) {
            return get_string('checkednothing', 'local_rewind');
        }
        if (!self::sees_everybody($this->cm)) {
            return get_string('checkedgroups', 'local_rewind');
        }
        $names = array_intersect_key($plan->checked, array_flip(self::REPORTED));
        $parts = [];
        foreach ($names as $name => [$count]) {
            $parts[] = get_string("checked_$name", 'local_rewind', $count);
        }
        $counted = array_filter($plan->checked, fn(array $item): bool => !$item[1]);
        $text = $parts ? get_string('checked', 'local_rewind', implode(', ', $parts)) : get_string('checkedgroups', 'local_rewind');
        return $text . ($counted ? ' ' . get_string('checkedcounted', 'local_rewind') : '');
    }

    /**
     * Whether the present user may know about the students of all groups.
     *
     * @param stdClass $cm
     * @return bool
     */
    public static function sees_everybody(stdClass $cm): bool {
        return groups_get_activity_groupmode($cm) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id));
    }

    /**
     * Fails if the activity is not exactly in the announced state.
     *
     * @param plan $plan
     */
    private function verify(plan $plan): void {
        $cm = get_coursemodule_from_id('', $this->cm->id, 0, false, MUST_EXIST);
        $adapter = base::create($cm)->compare_with($this->then);
        $wrong = state::differences($adapter, state::read($cm, $adapter), $plan->target);
        if ($wrong) {
            throw new moodle_exception('mismatch', 'local_rewind', '', implode(', ', array_map([label::class, 'name'], $wrong)));
        }
    }
}
