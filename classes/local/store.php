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
    /** @var int Changes of quiz questions by one person within this time become one version. */
    private const MERGESECONDS = 600;

    /**
     * Saves the current state of an activity, unless the newest snapshot already holds it.
     *
     * @param int $cmid
     * @param string $source baseline, edit or restore
     * @param int $userid 0 if nobody knows who made the change
     * @return stdClass|null the snapshot, or null if the activity type is not recorded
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
        $changes = $latest ? count(state::differences($adapter, json_decode($latest->state, true), $state)) : 0;
        $transaction = $DB->start_delegated_transaction();
        if ($latest && self::continues($latest, $source, $userid)) {
            self::erase((int)$latest->id);
        }
        $id = $DB->insert_record('local_rewind_snapshot', [
            'cmid' => $cmid,
            'courseid' => $cm->course,
            'userid' => $userid,
            'source' => $source,
            'changes' => $changes,
            'format' => state::FORMAT,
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
                // Versions are not personal data. Who uploaded the file is not kept.
                'userid' => null,
                'author' => null,
            ], $file);
        }
        $transaction->allow_commit();
        return self::get($id);
    }

    /**
     * Whether a change of quiz questions belongs to the one before. Somebody who adds ten questions makes one version, not ten.
     *
     * @param stdClass $latest
     * @param string $source
     * @param int $userid
     * @return bool
     */
    private static function continues(stdClass $latest, string $source, int $userid): bool {
        global $DB;
        return $source === 'structure' && $latest->source === 'structure' && (int)$latest->userid === $userid
            && $latest->timecreated > \core\di::get(\core\clock::class)->time() - self::MERGESECONDS
            && !$DB->record_exists('local_rewind_checkpoint_item', ['snapshotid' => $latest->id]);
    }

    /**
     * Saves the current state, but never lets a failure reach the caller. Failures are counted for the administrator.
     *
     * @param int $cmid
     * @param string $source
     * @param int $userid
     * @return stdClass|null
     */
    public static function try_capture(int $cmid, string $source, int $userid = 0): ?stdClass {
        try {
            return self::capture($cmid, $source, $userid);
        } catch (\Throwable $e) {
            self::failed("activity $cmid", $e);
            return null;
        }
    }

    /**
     * Counts a version that could not be recorded.
     *
     * @param string $what
     * @param \Throwable $e
     */
    public static function failed(string $what, \Throwable $e): void {
        set_config('failures', (int)get_config('local_rewind', 'failures') + 1, 'local_rewind');
        set_config('lastfailure', json_encode(['time' => time(), 'what' => $what, 'error' => get_class($e)]), 'local_rewind');
        debugging("Rewind could not record a version ($what): " . $e->getMessage(), DEBUG_NORMAL, $e->getTrace());
    }

    /**
     * Removes one snapshot with its files.
     *
     * @param int $id
     */
    public static function erase(int $id): void {
        global $DB;
        $snapshot = $DB->get_record('local_rewind_snapshot', ['id' => $id], 'id, cmid');
        if (!$snapshot) {
            return;
        }
        $context = \context_module::instance($snapshot->cmid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, 'local_rewind', 'snapshot', $id);
        }
        $DB->delete_records('local_rewind_checkpoint_item', ['snapshotid' => $id]);
        $DB->delete_records('local_rewind_snapshot', ['id' => $id]);
    }

    /**
     * A snapshot and all earlier ones of the same activity.
     *
     * @param stdClass $snapshot
     * @return int[] ids
     */
    public static function up_to(stdClass $snapshot): array {
        global $DB;
        $select = 'cmid = ? AND id <= ?';
        $ids = $DB->get_fieldset_select('local_rewind_snapshot', 'id', $select, [$snapshot->cmid, $snapshot->id]);
        return array_map('intval', $ids);
    }

    /**
     * Replaces passwords in snapshots of earlier releases by marks.
     */
    public static function remove_secrets(): void {
        global $DB;
        $snapshots = $DB->get_recordset('local_rewind_snapshot', null, 'id', 'id, state');
        foreach ($snapshots as $snapshot) {
            $state = json_decode($snapshot->state, true);
            $clean = $state;
            foreach ($state as $key => $value) {
                if (!str_starts_with($key, 'file.') && secrets::is_secret($key) && !str_starts_with((string)$value, 'mark:')) {
                    $clean[$key] = secrets::mark($value);
                }
            }
            if ($clean !== $state) {
                $DB->update_record('local_rewind_snapshot', [
                    'id' => $snapshot->id, 'state' => json_encode($clean), 'statehash' => state::hash($clean),
                ]);
            }
        }
        $snapshots->close();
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
     * The version to compare with.
     *
     * @param stdClass $snapshot
     * @param int $id 0 for the activity as it is now
     * @return stdClass|null
     */
    public static function other(stdClass $snapshot, int $id): ?stdClass {
        if (!$id) {
            return null;
        }
        $other = self::get($id);
        if ($other->cmid != $snapshot->cmid) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'local_rewind_snapshot');
        }
        return $other;
    }

    /**
     * The state that the newest restore has replaced.
     *
     * @param int $cmid
     * @return stdClass|null
     */
    public static function before_restore(int $cmid): ?stdClass {
        [$latest, $before] = array_values(self::history($cmid, 2)) + [null, null];
        return $latest && $latest->source === 'restore' ? $before : null;
    }

    /**
     * Puts the files of the target state into new draft areas of the current user.
     *
     * @param stdClass $snapshot
     * @param string[] $areakeys
     * @param array $target target state
     * @param \stored_file[] $current files the activity has now, as from state::files()
     * @return int[] area key => draft item id
     */
    public static function drafts(stdClass $snapshot, array $areakeys, array $target, array $current): array {
        global $USER;
        $storage = get_file_storage();
        $contextid = \context_module::instance($snapshot->cmid)->id;
        $saved = [];
        $stored = $storage->get_area_files($contextid, 'local_rewind', 'snapshot', $snapshot->id, 'filepath, filename', false);
        foreach ($stored as $file) {
            $saved[ltrim($file->get_filepath(), '/') . $file->get_filename()] = $file;
        }
        $files = [];
        foreach ($target as $key => $hash) {
            $path = str_starts_with($key, 'file.') ? substr($key, strlen('file.')) : null;
            foreach ($path === null ? [] : [$current[$path] ?? null, $saved[$path] ?? null] as $file) {
                if ($file?->get_contenthash() === $hash) {
                    $files["/$path"] = $file;
                    break;
                }
            }
        }
        $drafts = [];
        foreach ($areakeys as $key) {
            $drafts[$key] = file_get_unused_draft_itemid();
            foreach ($files as $path => $file) {
                if (!str_starts_with($path, "/$key/")) {
                    continue;
                }
                // Moodle expects the origin of a draft like this. With the original, a file that has not changed is not replaced.
                $source = ['source' => $file->get_source()];
                if ($file === ($current[substr($path, 1)] ?? null)) {
                    $source['original'] = \file_storage::pack_reference([
                        'contextid' => $file->get_contextid(), 'component' => $file->get_component(),
                        'filearea' => $file->get_filearea(), 'itemid' => $file->get_itemid(),
                        'filepath' => $file->get_filepath(), 'filename' => $file->get_filename(),
                    ]);
                }
                $storage->create_file_from_storedfile([
                    'contextid' => \context_user::instance($USER->id)->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $drafts[$key],
                    'filepath' => rtrim(dirname(substr($path, strlen($key) + 1)), '/') . '/',
                    // Versions do not name people. A deleted file belongs to the person who brings it back.
                    'userid' => $file->get_userid() ?: $USER->id,
                    'source' => serialize((object)$source),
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
        $DB->delete_records_select(
            'local_rewind_checkpoint_item',
            'snapshotid IN (SELECT id FROM {local_rewind_snapshot} WHERE cmid = ?)',
            [$cmid]
        );
        $DB->delete_records('local_rewind_checkpoint', ['cmid' => $cmid]);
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
        foreach (['local_rewind_course', 'local_rewind_checkpoint'] as $table) {
            $DB->delete_records_select($table, "NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = {{$table}}.courseid)");
        }
        $DB->delete_records_select('local_rewind_checkpoint', 'cmid <> 0 AND NOT EXISTS (
            SELECT 1
              FROM {course_modules} cm
             WHERE cm.id = {local_rewind_checkpoint}.cmid)');
        $DB->delete_records_select('local_rewind_checkpoint_item', 'NOT EXISTS (
            SELECT 1
              FROM {local_rewind_checkpoint} c
             WHERE c.id = {local_rewind_checkpoint_item}.checkpointid)
            OR (snapshotid <> 0 AND NOT EXISTS (
            SELECT 1
              FROM {local_rewind_snapshot} s
             WHERE s.id = {local_rewind_checkpoint_item}.snapshotid))');
    }
}
