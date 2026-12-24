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
     * The adapter for a course module, or null if its type is not supported.
     *
     * @param stdClass $cm course module record with modname
     * @return self|null
     */
    public static function create(stdClass $cm): ?self {
        global $DB;
        $class = __NAMESPACE__ . '\\' . $cm->modname;
        if (!in_array($cm->modname, ['page', 'assign', 'quiz'], true)) {
            return null;
        }
        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance], '*', MUST_EXIST);
        return new $class($cm, $instance, context_module::instance($cm->id));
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
