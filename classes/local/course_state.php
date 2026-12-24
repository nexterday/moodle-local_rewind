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

use context_course;
use stdClass;

/**
 * Versions of the sections of a course and of the order of its activities.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_state {
    /** @var int Changes by one person within this time become one version. */
    private const MERGESECONDS = 600;

    /** @var string[] What a teacher sets in a section. */
    public const FIELDS = ['name', 'summary', 'summaryformat', 'visible', 'availability'];

    /**
     * The present state.
     *
     * @param int $courseid
     * @return array[] sections in their order: id, component, sequence, files and the fields
     */
    public static function read(int $courseid): array {
        global $DB;
        $state = [];
        $files = self::files($courseid);
        foreach ($DB->get_records('course_sections', ['course' => $courseid], 'section') as $section) {
            $entry = ['id' => (int)$section->id, 'component' => $section->component];
            foreach (self::FIELDS as $field) {
                $entry[$field] = $section->$field === null ? null : (string)$section->$field;
            }
            $entry['sequence'] = $section->sequence ? array_map('intval', explode(',', $section->sequence)) : [];
            $entry['files'] = array_map(fn(\stored_file $file): string => $file->get_contenthash(), $files[$section->id] ?? []);
            $state[] = $entry;
        }
        return $state;
    }

    /**
     * Files in the descriptions of sections.
     *
     * @param int $courseid
     * @return array[] section id => path => file
     */
    public static function files(int $courseid): array {
        $files = [];
        $context = context_course::instance($courseid);
        $stored = get_file_storage()->get_area_files($context->id, 'course', 'section', false, 'itemid, filepath, filename', false);
        foreach ($stored as $file) {
            $files[$file->get_itemid()][$file->get_filepath() . $file->get_filename()] = $file;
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
        return sha1(json_encode($state));
    }

    /**
     * Saves the present state, unless the newest version already holds it. A failure never reaches the caller.
     *
     * @param int $courseid
     * @param string $source baseline, edit or restore
     * @param int $userid
     * @return stdClass|null
     */
    public static function try_capture(int $courseid, string $source, int $userid = 0): ?stdClass {
        if (!config::enabled() || $courseid == SITEID) {
            return null;
        }
        try {
            return self::capture($courseid, $source, $userid);
        } catch (\Throwable $e) {
            store::failed("course $courseid", $e);
            return null;
        }
    }

    /**
     * Saves the present state, unless the newest version already holds it.
     *
     * @param int $courseid
     * @param string $source
     * @param int $userid
     * @return stdClass
     */
    private static function capture(int $courseid, string $source, int $userid): stdClass {
        global $DB;
        $state = self::read($courseid);
        $hash = self::hash($state);
        $latest = self::latest($courseid);
        if ($latest && $latest->statehash === $hash) {
            return $latest;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $transaction = $DB->start_delegated_transaction();
        if (
            $latest && $source === 'edit' && $latest->source === 'edit' && (int)$latest->userid === $userid
            && $latest->timecreated > $now - self::MERGESECONDS
            && !$DB->record_exists('local_rewind_checkpoint_item', ['coursestateid' => $latest->id])
        ) {
            self::erase($latest);
        }
        $id = $DB->insert_record('local_rewind_course', [
            'courseid' => $courseid, 'userid' => $userid, 'source' => $source, 'statehash' => $hash,
            'state' => json_encode($state), 'timecreated' => $now,
        ]);
        foreach (self::files($courseid) as $sectionid => $files) {
            foreach ($files as $file) {
                get_file_storage()->create_file_from_storedfile([
                    'contextid' => $file->get_contextid(), 'component' => 'local_rewind', 'filearea' => 'course',
                    'itemid' => $id, 'filepath' => "/$sectionid" . $file->get_filepath(),
                    'userid' => null, 'author' => null,
                ], $file);
            }
        }
        $transaction->allow_commit();
        return self::get($id);
    }

    /**
     * One version.
     *
     * @param int $id
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('local_rewind_course', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The newest version.
     *
     * @param int $courseid
     * @return stdClass|null
     */
    public static function latest(int $courseid): ?stdClass {
        global $DB;
        return array_values($DB->get_records('local_rewind_course', ['courseid' => $courseid], 'id DESC', '*', 0, 1))[0] ?? null;
    }

    /**
     * Removes a version with its files.
     *
     * @param stdClass $version id and courseid
     */
    public static function erase(stdClass $version): void {
        global $DB;
        $context = context_course::instance($version->courseid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, 'local_rewind', 'course', $version->id);
        }
        $DB->delete_records('local_rewind_checkpoint_item', ['coursestateid' => $version->id]);
        $DB->delete_records('local_rewind_course', ['id' => $version->id]);
    }

    /**
     * A state in words: sections with their activities.
     *
     * @param array $state
     * @param int $courseid
     * @return string[]
     */
    public static function lines(array $state, int $courseid): array {
        $modinfo = get_fast_modinfo($courseid);
        $lines = [];
        foreach ($state as $number => $section) {
            $name = (string)$section['name'] !== '' ? $section['name'] : get_string('unnamedsection', 'local_rewind', $number);
            $lines[] = $name . ($section['visible'] ? '' : ' (' . get_string('hiddenfromstudents') . ')');
            foreach ($section['sequence'] as $cmid) {
                $cm = $modinfo->cms[$cmid] ?? null;
                $lines[] = '– ' . ($cm ? html_entity_decode($cm->get_formatted_name(), ENT_QUOTES) : get_string('deleted'));
            }
        }
        return $lines;
    }
}
