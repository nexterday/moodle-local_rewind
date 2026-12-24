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

namespace local_rewind\local\adapter;

use context_module;
use stdClass;

/**
 * What Rewind has to know about one activity type.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /** @var string[] Columns that change with every save or belong to the site, not to the teacher. */
    protected const IGNORED = ['id', 'course', 'timecreated', 'timemodified', 'revision'];

    /** @var array the earlier state this activity is compared with, see compare_with() */
    protected array $then = [];

    /**
     * Constructor.
     *
     * @param stdClass $cm course module record with modname
     * @param stdClass $instance row of the activity table
     * @param context_module $context
     */
    public function __construct(
        /** @var stdClass course module record with modname */
        protected readonly stdClass $cm,
        /** @var stdClass row of the activity table */
        protected readonly stdClass $instance,
        /** @var context_module */
        protected readonly context_module $context,
    ) {
    }

    /**
     * The adapter for a course module, or null if its type is switched off.
     *
     * @param stdClass $cm course module record with modname
     * @return self|null
     */
    public static function create(stdClass $cm): ?self {
        return \local_rewind\local\registry::create($cm);
    }

    /**
     * Tells the adapter which earlier state it is compared with, for parts that no longer exist.
     *
     * @param array $then
     * @return static
     */
    final public function compare_with(array $then): static {
        $this->then = $then;
        return $this;
    }

    /**
     * Makes parts of a target state fit together after a teacher has chosen only some of them.
     *
     * @param array $now
     * @param array $target
     * @return array
     */
    public function complete(array $now, array $target): array {
        return $target;
    }

    /**
     * Whether versions can be restored. If not, Rewind only shows the history.
     *
     * @return bool
     */
    public function can_restore(): bool {
        return true;
    }

    /**
     * Settings in the activity's own table.
     *
     * @return array column => value
     */
    public function settings(): array {
        return array_diff_key((array)$this->instance, array_flip(self::IGNORED), array_flip($this->ignored()));
    }

    /**
     * Further columns that are not settings.
     *
     * @return string[]
     */
    protected function ignored(): array {
        return [];
    }

    /**
     * State kept outside the activity's own table.
     *
     * @return array key => string
     */
    public function extra(): array {
        return [];
    }

    /**
     * File areas with content of the teacher.
     *
     * @return array area key => [component, file area, item id]
     */
    public function areas(): array {
        return ['intro' => ['mod_' . $this->cm->modname, 'intro', 0]];
    }

    /**
     * Texts of the teacher, with their files.
     *
     * @return array[] state key of the text => [state key of its format, area key of its files]
     */
    public function texts(): array {
        return ['instance.intro' => ['instance.introformat', 'intro']];
    }

    /**
     * Groups settings that a teacher can only bring back together.
     *
     * @param string $key state key
     * @return string state key that stands for the group
     */
    public function bundle(string $key): string {
        return $key;
    }

    /**
     * Pairs of dates that must be in this order if both are set.
     *
     * @return array[] pairs of state keys
     */
    public function order(): array {
        return [];
    }

    /**
     * Name of a setting, if the form of the activity does not have a good one.
     *
     * @param string $key state key
     * @return string|null plain text
     */
    public function label(string $key): ?string {
        return null;
    }

    /**
     * Value of a setting in words, if the form of the activity does not have them.
     *
     * @param string $key state key
     * @param string|null $value
     * @return string|null plain text
     */
    public function describe(string $key, ?string $value): ?string {
        return null;
    }

    /**
     * Value of a setting that is a list, such as the questions of a quiz, one line for each item.
     *
     * @param string $key state key
     * @param string|null $value
     * @return string[]|null plain text, null if the setting is not a list
     */
    public function lines(string $key, ?string $value): ?array {
        return null;
    }

    /**
     * Why a setting stays as it is.
     *
     * @param string $reason as returned by guards()
     * @return string
     */
    public function reason(string $reason): string {
        return get_string("kept_$reason", 'local_rewind');
    }

    /**
     * What a restore would do to students right now, beyond the setting itself.
     *
     * @param array $now current state
     * @param array $target state after the restore
     * @return string[] state key => name of the effect
     */
    public function effects(array $now, array $target): array {
        $hides = !empty($now['cm.visible']) && isset($target['cm.visible']) && !$target['cm.visible'];
        return $hides ? ['cm.visible' => 'hides'] : [];
    }

    /**
     * An effect in words.
     *
     * @param string $effect as returned by effects()
     * @return string
     */
    public function effect(string $effect): string {
        return get_string("effect_$effect", 'local_rewind');
    }

    /**
     * Where work and results of students are kept. A restore must not change any row that exists there.
     *
     * Each source has "from" with the table as t, "where" and "params". Columns in "ignore" may always change, those in "derived"
     * only if effects() contains "regrade".
     *
     * @return array[] name => source
     */
    public function student_sources(): array {
        return [
            'grades' => [
                'from' => '{grade_grades} t JOIN {grade_items} i ON i.id = t.itemid',
                'where' => "i.itemtype = 'mod' AND i.itemmodule = :modname AND i.iteminstance = :instance AND i.courseid = :course",
                'params' => ['modname' => $this->cm->modname, 'instance' => $this->cm->instance, 'course' => $this->cm->course],
                'ignore' => ['aggregationstatus', 'aggregationweight'],
                'derived' => ['rawgrade', 'finalgrade', 'timecreated', 'timemodified', 'usermodified'],
                'shown' => 't.finalgrade IS NOT NULL',
            ],
            'completion' => [
                'from' => '{course_modules_completion} t', 'where' => 't.coursemoduleid = :cmid',
                'params' => ['cmid' => $this->cm->id],
            ],
            'views' => [
                'from' => '{course_modules_viewed} t', 'where' => 't.coursemoduleid = :cmid', 'params' => ['cmid' => $this->cm->id],
            ],
        ];
    }

    /**
     * Number of pieces of work students have handed in or begun.
     *
     * @return int
     */
    public function work(): int {
        return 0;
    }

    /**
     * Columns that hold completion rules.
     *
     * @return string[]
     */
    public function completion_columns(): array {
        return [];
    }

    /**
     * Whether two values of a state key mean the same.
     *
     * @param string $key
     * @param string|null $a
     * @param string|null $b
     * @return bool
     */
    public function same(string $key, ?string $a, ?string $b): bool {
        return (string)$a === (string)$b;
    }

    /**
     * State keys that must stay as they are now, because student data depends on them.
     *
     * @param array $now current state
     * @param array $then state to go back to
     * @return string[] key => reason, the suffix of a "kept_" string
     */
    public function guards(array $now, array $then): array {
        return [];
    }

    /**
     * Turns the target state into what the activity expects from its form.
     *
     * @param stdClass $data form data, changed in place
     * @param array $target
     * @param int[] $drafts area key => draft item id
     */
    abstract public function prepare(stdClass $data, array $target, array $drafts): void;

    /**
     * Restores what the form does not cover. Runs in the same transaction, after Moodle has saved the activity.
     *
     * @param array $target
     */
    public function finish(array $target): void {
    }
}
