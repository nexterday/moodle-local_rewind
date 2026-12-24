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

namespace local_rewind\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use local_rewind\reportbuilder\local\entities\version;

/**
 * Report source: who saved and restored which kind of activity in which course.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class versions extends datasource {
    #[\Override]
    public static function get_name(): string {
        return get_string('reportsource', 'local_rewind');
    }

    #[\Override]
    protected function initialise(): void {
        $version = new version();
        $alias = $version->get_table_alias('local_rewind_snapshot');
        $this->set_main_table('local_rewind_snapshot', $alias);
        $this->add_entity($version);
        $course = new course();
        $coursealias = $course->get_table_alias('course');
        $this->add_entity($course->add_join("LEFT JOIN {course} $coursealias ON $coursealias.id = $alias.courseid"));
        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("LEFT JOIN {user} $useralias ON $useralias.id = $alias.userid"));
        $this->add_all_from_entities();
    }

    #[\Override]
    public function get_default_columns(): array {
        return ['version:timecreated', 'course:fullname', 'version:type', 'version:source', 'version:changes', 'user:fullname'];
    }

    #[\Override]
    public function get_default_filters(): array {
        return ['version:timecreated', 'version:source', 'course:fullname'];
    }

    #[\Override]
    public function get_default_conditions(): array {
        return ['version:source'];
    }
}
