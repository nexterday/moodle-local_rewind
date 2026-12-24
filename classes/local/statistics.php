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
 * Numbers for the administrator.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class statistics {
    /**
     * How much is stored.
     *
     * @return array versions, courseversions, activities, checkpoints, textsize, filesize, waiting, failures, lastfailure
     */
    public static function totals(): array {
        global $DB;
        $row = $DB->get_record_sql(
            'SELECT COUNT(1) AS versions, COUNT(DISTINCT cmid) AS activities FROM {local_rewind_snapshot}'
        );
        [$notin, $params] = $DB->get_in_or_equal(config::excluded() ?: [''], SQL_PARAMS_QM, '', false);
        $waiting = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.deletioninprogress = 0 AND m.name $notin
                    AND NOT EXISTS (SELECT 1 FROM {local_rewind_snapshot} s WHERE s.cmid = cm.id)",
            $params
        );
        return [
            'versions' => (int)$row->versions, 'activities' => (int)$row->activities, 'textsize' => self::textsize(),
            'filesize' => self::filesize(), 'courseversions' => $DB->count_records('local_rewind_course'),
            'checkpoints' => $DB->count_records('local_rewind_checkpoint'), 'waiting' => $waiting,
            'failures' => (int)get_config('local_rewind', 'failures'),
            'lastfailure' => json_decode((string)get_config('local_rewind', 'lastfailure'), true) ?: null,
        ];
    }

    /**
     * Space of all versions in bytes: their texts, and the files that nothing else needs.
     *
     * @return int
     */
    public static function size(): int {
        return self::textsize() + self::filesize();
    }

    /**
     * Length of the stored texts and settings.
     *
     * @return int
     */
    private static function textsize(): int {
        global $DB;
        $length = $DB->sql_length('state');
        return (int)$DB->get_field_sql("SELECT SUM($length) FROM {local_rewind_snapshot}");
    }

    /**
     * Size of the files that only versions still use.
     *
     * @return int
     */
    private static function filesize(): int {
        global $DB;
        return (int)$DB->get_field_sql(
            "SELECT SUM(size)
               FROM (SELECT DISTINCT contenthash, filesize AS size
                       FROM {files} f
                      WHERE component = 'local_rewind'
                            AND NOT EXISTS (SELECT 1
                                              FROM {files} o
                                             WHERE o.contenthash = f.contenthash AND o.component <> 'local_rewind')) saved"
        );
    }

    /**
     * Courses with the most versions.
     *
     * @param int $limit
     * @return \stdClass[] courseid, fullname, versions, activities, textsize
     */
    public static function courses(int $limit = 20): array {
        global $DB;
        $length = $DB->sql_length('s.state');
        return array_values($DB->get_records_sql(
            "SELECT c.id AS courseid, c.fullname, COUNT(1) AS versions, COUNT(DISTINCT s.cmid) AS activities,
                    SUM($length) AS textsize
               FROM {local_rewind_snapshot} s
               JOIN {course} c ON c.id = s.courseid
           GROUP BY c.id, c.fullname
           ORDER BY versions DESC, c.id",
            [],
            0,
            $limit
        ));
    }

    /**
     * What each activity type can do.
     *
     * @return array[] name, versions and restorable
     */
    public static function types(): array {
        global $DB;
        $counts = $DB->get_records_sql_menu(
            'SELECT m.name, COUNT(1) AS versions
               FROM {local_rewind_snapshot} s
               JOIN {course_modules} cm ON cm.id = s.cmid
               JOIN {modules} m ON m.id = cm.module
           GROUP BY m.name'
        );
        $types = [];
        foreach (array_keys(\core_component::get_plugin_list('mod')) as $name) {
            $types[] = [
                'name' => get_string('pluginname', "mod_$name"), 'versions' => (int)($counts[$name] ?? 0),
                'restorable' => registry::restorable($name), 'recorded' => config::records($name),
            ];
        }
        \core_collator::asort_array_of_arrays_by_key($types, 'name');
        return array_values($types);
    }
}
