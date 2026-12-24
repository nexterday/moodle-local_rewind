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

/**
 * What a restore would do.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan {
    /** @var array[] After a restore: what was checked in the data of students, as from studentdata::summary(). */
    public array $checked = [];

    /**
     * Constructor.
     *
     * @param array $now current state
     * @param array $target state after the restore
     * @param string[] $changes keys that change
     * @param string[] $kept key => reason, for settings that differ but must stay
     * @param bool $completion whether the completion rules change
     * @param string[] $effects effects on students right now: state key => name of the effect
     * @param array[] $problems pairs of state keys with dates in the wrong order
     * @param int $snapshotid the version that comes back
     */
    public function __construct(
        /** @var array current state */
        public readonly array $now,
        /** @var array state after the restore */
        public readonly array $target,
        /** @var string[] keys that change */
        public readonly array $changes,
        /** @var string[] key => reason, for settings that differ but must stay */
        public readonly array $kept,
        /** @var bool whether the completion rules change */
        public readonly bool $completion,
        /** @var string[] state key => name of the effect */
        public readonly array $effects = [],
        /** @var array[] pairs of state keys with dates in the wrong order */
        public readonly array $problems = [],
        /** @var int the version that comes back */
        public readonly int $snapshotid = 0,
    ) {
    }

    /**
     * Identifies what the user has seen: the present state and the version that would come back.
     *
     * @return string
     */
    public function hash(): string {
        return sha1($this->snapshotid . ' ' . state::hash($this->now));
    }
}
