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
 * Keeps snapshots. Files are stored by content, so an unchanged file takes no extra space.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class store {
    /**
     * Saves the current state of an activity, unless the newest snapshot already holds it.
     *
     * @param int $cmid
     * @param string $source baseline, edit or restore
     * @param int $userid 0 if nobody knows who made the change
     * @return stdClass|null the snapshot, or null if the activity type is not supported
     */
    public static function capture(int $cmid, string $source, int $userid = 0): ?stdClass {
        global $DB;
        $cm = get_coursemodule_from_id('', $cmid);
        $adapter = $cm ? base::create($cm) : null;
        if (!$adapter) {
            return null;
        }
        $state = state::read($cm, $adapter);
        $hash = state::hash($state);
        $latest = self::latest($cmid);
        if ($latest && $latest->statehash === $hash) {
            return $latest;
        }
        $transaction = $DB->start_delegated_transaction();
        $id = $DB->insert_record('local_rewind_snapshot', [
            'cmid' => $cmid,
            'userid' => $userid,
            'source' => $source,
            'statehash' => $hash,
            'state' => json_encode($state),
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
        foreach (state::files($cm, $adapter) as $key => $file) {
            get_file_storage()->create_file_from_storedfile([
                'contextid' => $file->get_contextid(),
                'component' => 'local_rewind',
                'filearea' => 'snapshot',
                'itemid' => $id,
                'filepath' => '/' . dirname($key) . '/',
                'filename' => $file->get_filename(),
            ], $file);
        }
        $transaction->allow_commit();
        return self::get($id);
    }

    /**
     * One snapshot.
     *
     * @param int $id
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('local_rewind_snapshot', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The newest snapshot of an activity.
     *
     * @param int $cmid
     * @return stdClass|null
     */
    public static function latest(int $cmid): ?stdClass {
        return array_values(self::history($cmid, 1))[0] ?? null;
    }

    /**
     * Snapshots of an activity, newest first.
     *
     * @param int $cmid
     * @param int $limit
     * @return stdClass[]
     */
    public static function history(int $cmid, int $limit = 50): array {
        global $DB;
        return $DB->get_records('local_rewind_snapshot', ['cmid' => $cmid], 'id DESC', '*', 0, $limit);
    }

    /**
     * Copies the files of a snapshot into new draft areas of the current user.
     *
     * @param stdClass $snapshot
     * @param string[] $areakeys
     * @return int[] area key => draft item id
     */
    public static function drafts(stdClass $snapshot, array $areakeys): array {
        global $USER;
        $storage = get_file_storage();
        $contextid = \context_module::instance($snapshot->cmid)->id;
        $files = $storage->get_area_files($contextid, 'local_rewind', 'snapshot', $snapshot->id, 'filepath, filename', false);
        $drafts = [];
        foreach ($areakeys as $key) {
            $drafts[$key] = file_get_unused_draft_itemid();
            foreach ($files as $file) {
                if (!str_starts_with($file->get_filepath(), "/$key/")) {
                    continue;
                }
                $storage->create_file_from_storedfile([
                    'contextid' => \context_user::instance($USER->id)->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $drafts[$key],
                    'filepath' => substr($file->get_filepath(), strlen($key) + 1),
                ], $file);
            }
        }
        return $drafts;
    }

    /**
     * Forgets an activity. Moodle has already removed the files together with the context.
     *
     * @param int $cmid
     */
    public static function delete(int $cmid): void {
        global $DB;
        $DB->delete_records('local_rewind_snapshot', ['cmid' => $cmid]);
    }

    /**
     * Forgets all activities that no longer exist. Moodle removes the activities of a deleted course without an event for each.
     */
    public static function delete_orphans(): void {
        global $DB;
        $DB->delete_records_select('local_rewind_snapshot', 'NOT EXISTS (
            SELECT 1
              FROM {course_modules} cm
             WHERE cm.id = {local_rewind_snapshot}.cmid)');
    }
}
