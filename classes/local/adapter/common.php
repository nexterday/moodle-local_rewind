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

use stdClass;

/**
 * Any activity type without an adapter of its own: a history of the settings all activities have, without a restore.
 *
 * Other columns are not read, because nobody has said whether they hold passwords or data of students.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class common extends base {
    #[\Override]
    public function settings(): array {
        return array_intersect_key((array)$this->instance, array_flip(\local_rewind\local\state::COMMON));
    }

    #[\Override]
    public function can_restore(): bool {
        return false;
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        throw new \coding_exception('This activity type cannot be restored.');
    }
}
