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

use local_rewind\local\adapter\base;
use stdClass;

/**
 * Reads the state of an activity as a flat list of keys and values. Student data is never part of it.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class state {
    /** @var int Format of the saved state, for later releases that have to read older versions. */
    public const FORMAT = 1;

    /** @var string[] Settings every activity has in its own table. */
    public const COMMON = ['name', 'intro', 'introformat'];

    /** @var string[] Columns of course_modules that a teacher controls in the activity settings. */
    private const CMCOLUMNS = [
        'idnumber', 'visible', 'visibleoncoursepage', 'groupmode', 'groupingid', 'completion', 'completiongradeitemnumber',
        'completionview', 'completionexpected', 'completionpassgrade', 'showdescription', 'availability', 'downloadcontent',
        'lang', 'enableaitools', 'enabledaiactions',
    ];

    /**
     * The current state.
     *
     * @param stdClass $cm course module record with modname
     * @param base $adapter
     * @return array key => string or null
     */
    public static function read(stdClass $cm, base $adapter): array {
        global $DB;
        $state = [];
        foreach ($adapter->settings() as $column => $value) {
            $state["instance.$column"] = $value;
        }
        $row = (array)$DB->get_record('course_modules', ['id' => $cm->id], '*', MUST_EXIST);
        foreach (array_intersect_key($row, array_flip(self::CMCOLUMNS)) as $column => $value) {
            $state["cm.$column"] = $value;
        }
        $items = $DB->get_records('grade_items', [
            'itemtype' => 'mod', 'itemmodule' => $cm->modname, 'iteminstance' => $cm->instance, 'courseid' => $cm->course,
        ], 'itemnumber');
        foreach ($items as $item) {
            if (!$item->outcomeid) {
                $state["grade.{$item->itemnumber}.gradepass"] = $item->gradepass;
                $state["grade.{$item->itemnumber}.gradecat"] = $item->categoryid;
            }
        }
        $state['tags'] = json_encode(array_values(\core_tag_tag::get_item_tags_array('core', 'course_modules', $cm->id)));
        $state += $adapter->extra();
        foreach (self::files($cm, $adapter) as $key => $file) {
            $state["file.$key"] = $file->get_contenthash();
        }
        $state = array_map(fn($value): ?string => $value === null ? null : (string)$value, $state);
        foreach (array_filter(array_keys($state), [secrets::class, 'is_secret']) as $key) {
            // Files can have any name.
            if (!str_starts_with($key, 'file.')) {
                $state[$key] = secrets::mark($state[$key]);
            }
        }
        return $state;
    }

    /**
     * Whether a state comes from a time when the activity type had no adapter, and only holds the common settings.
     *
     * @param base $adapter
     * @param array $state
     * @return bool
     */
    public static function partial(base $adapter, array $state): bool {
        $columns = array_diff(array_keys($adapter->settings()), self::COMMON);
        $known = array_filter($columns, fn(string $column): bool => array_key_exists("instance.$column", $state));
        return $columns && !$known;
    }

    /**
     * The files of the teacher in an activity.
     *
     * @param stdClass $cm
     * @param base $adapter
     * @return \stored_file[] area key, path and name => file
     */
    public static function files(stdClass $cm, base $adapter): array {
        $files = [];
        $contextid = \context_module::instance($cm->id)->id;
        foreach ($adapter->areas() as $key => [$component, $area, $itemid]) {
            $stored = get_file_storage()->get_area_files($contextid, $component, $area, $itemid, 'filepath, filename', false);
            foreach ($stored as $file) {
                $files[$key . $file->get_filepath() . $file->get_filename()] = $file;
            }
        }
        return $files;
    }

    /**
     * Identifies a state.
     *
     * @param array $state
     * @return string
     */
    public static function hash(array $state): string {
        ksort($state);
        return sha1(json_encode($state));
    }

    /**
     * Keys with different values.
     *
     * @param base $adapter
     * @param array $a
     * @param array $b
     * @return string[]
     */
    public static function differences(base $adapter, array $a, array $b): array {
        $keys = array_keys($a + $b);
        $differs = fn(string $key): bool => !$adapter->same($key, $a[$key] ?? null, $b[$key] ?? null);
        return array_values(array_filter($keys, $differs));
    }
}
