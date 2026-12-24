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

namespace local_rewind\event;

/**
 * The sections of a course were brought back to an earlier state.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_restored extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_rewind_course';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('eventcourserestored', 'local_rewind');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' restored version '$this->objectid' of the sections of the course with id " .
            "'$this->courseid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/local/rewind/course.php', ['id' => $this->courseid]);
    }

    #[\Override]
    public static function get_objectid_mapping(): int {
        return self::NOT_MAPPED;
    }
}
