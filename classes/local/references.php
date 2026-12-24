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
 * Finds out whether everything that access restrictions name still exists.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class references {
    /** @var string[][] kind of condition => its property with an id, and the table */
    private const TABLES = [
        'group' => ['id', 'groups', 'courseid'],
        'grouping' => ['id', 'groupings', 'courseid'],
        'grade' => ['id', 'grade_items', 'courseid'],
        'completion' => ['cm', 'course_modules', 'course'],
    ];

    /**
     * Whether all groups, activities and grades of a restriction exist in the course.
     *
     * @param string|null $availability restriction as Moodle stores it
     * @param int $courseid
     * @return bool
     */
    public static function exist(?string $availability, int $courseid): bool {
        global $DB;
        $waiting = [json_decode((string)$availability, true)];
        while ($waiting) {
            $node = array_pop($waiting);
            if (!is_array($node)) {
                continue;
            }
            if (isset($node['c']) && is_array($node['c'])) {
                $waiting = array_merge($waiting, $node['c']);
                continue;
            }
            [$property, $table, $column] = self::TABLES[$node['type'] ?? ''] ?? ['', '', ''];
            $id = (int)($node[$property] ?? 0);
            // Without an id, or with a negative one, the condition means any group or the activity before.
            if ($id <= 0) {
                continue;
            }
            $where = ['id' => $id, $column => $courseid] + ($table === 'course_modules' ? ['deletioninprogress' => 0] : []);
            if (!$DB->record_exists($table, $where)) {
                return false;
            }
        }
        return true;
    }
}
