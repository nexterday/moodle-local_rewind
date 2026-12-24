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
use context_module;
use moodle_exception;
use stdClass;

/**
 * Named points in time that a teacher can go back to.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checkpoints {
    /** @var int Most checkpoints of one course. */
    public const MAXCOUNT = 50;

    /** @var int Longest name. */
    public const MAXNAME = 100;

    /**
     * Saves the present state under a name.
     *
     * @param int $courseid
     * @param int $cmid 0 for the whole course
     * @param string $name
     * @return int id
     */
    public static function create(int $courseid, int $cmid, string $name): int {
        global $DB, $USER;
        $name = \core_text::substr(trim($name), 0, self::MAXNAME);
        if ($name === '') {
            throw new moodle_exception('checkpointnoname', 'local_rewind');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_rewind')->get_lock("checkpoint$courseid", 10);
        if (!$lock) {
            throw new moodle_exception('locktimeout');
        }
        try {
            if ($DB->count_records('local_rewind_checkpoint', ['courseid' => $courseid]) >= self::MAXCOUNT) {
                throw new moodle_exception('checkpointtoomany', 'local_rewind', '', self::MAXCOUNT);
            }
            \core_php_time_limit::raise(300);
            $id = $DB->insert_record('local_rewind_checkpoint', [
                'courseid' => $courseid, 'cmid' => $cmid, 'name' => $name, 'userid' => $USER->id,
                'timecreated' => \core\di::get(\core\clock::class)->time(),
            ]);
            foreach ($cmid ? [$cmid] : self::visible_activities($courseid) as $activity) {
                $snapshot = store::try_capture($activity, 'baseline');
                if ($snapshot) {
                    $DB->insert_record('local_rewind_checkpoint_item', ['checkpointid' => $id, 'snapshotid' => $snapshot->id]);
                }
            }
            $state = $cmid ? null : course_state::try_capture($courseid, 'baseline');
            if ($state) {
                $DB->insert_record('local_rewind_checkpoint_item', ['checkpointid' => $id, 'coursestateid' => $state->id]);
            }
        } finally {
            $lock->release();
        }
        \local_rewind\event\checkpoint_created::create([
            'objectid' => $id,
            'context' => $cmid ? context_module::instance($cmid) : context_course::instance($courseid),
        ])->trigger();
        return $id;
    }

    /**
     * Activities whose history the present user may see.
     *
     * @param int $courseid
     * @return int[] course module ids
     */
    public static function visible_activities(int $courseid): array {
        $cms = get_fast_modinfo($courseid)->get_cms();
        return array_values(array_map(fn($cm): int => (int)$cm->id, array_filter(
            $cms,
            [self::class, 'may_see']
        )));
    }

    /**
     * Whether the present user may see an activity and its history.
     *
     * @param \cm_info $cm
     * @return bool
     */
    public static function may_see(\cm_info $cm): bool {
        return !$cm->deletioninprogress && $cm->uservisible && has_capability('local/rewind:view', $cm->context);
    }

    /**
     * One checkpoint of a course.
     *
     * @param int $id
     * @param int $courseid
     * @return stdClass
     */
    public static function get(int $id, int $courseid): stdClass {
        global $DB;
        return $DB->get_record('local_rewind_checkpoint', ['id' => $id, 'courseid' => $courseid], '*', MUST_EXIST);
    }

    /**
     * Checkpoints, newest first.
     *
     * @param int $courseid
     * @param int $cmid 0 for those of the whole course
     * @return stdClass[]
     */
    public static function all(int $courseid, int $cmid): array {
        global $DB;
        return $DB->get_records('local_rewind_checkpoint', ['courseid' => $courseid, 'cmid' => $cmid], 'id DESC');
    }

    /**
     * Names of the checkpoints that hold versions of an activity.
     *
     * @param int $cmid
     * @return array[] snapshot id => names
     */
    public static function names(int $cmid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT i.id, i.snapshotid, c.name
               FROM {local_rewind_checkpoint_item} i
               JOIN {local_rewind_checkpoint} c ON c.id = i.checkpointid
               JOIN {local_rewind_snapshot} s ON s.id = i.snapshotid
              WHERE s.cmid = ?
           ORDER BY c.id',
            [$cmid]
        );
        $names = [];
        foreach ($rows as $row) {
            $names[$row->snapshotid][] = $row->name;
        }
        return $names;
    }

    /**
     * Gives a checkpoint another name.
     *
     * @param stdClass $checkpoint
     * @param string $name
     */
    public static function rename(stdClass $checkpoint, string $name): void {
        global $DB;
        $name = \core_text::substr(trim($name), 0, self::MAXNAME);
        if ($name === '') {
            throw new moodle_exception('checkpointnoname', 'local_rewind');
        }
        $DB->set_field('local_rewind_checkpoint', 'name', $name, ['id' => $checkpoint->id]);
    }

    /**
     * Removes a checkpoint. Its versions become normal versions.
     *
     * @param stdClass $checkpoint
     */
    public static function delete(stdClass $checkpoint): void {
        global $DB;
        $DB->delete_records('local_rewind_checkpoint_item', ['checkpointid' => $checkpoint->id]);
        $DB->delete_records('local_rewind_checkpoint', ['id' => $checkpoint->id]);
        $context = $checkpoint->cmid ? context_module::instance($checkpoint->cmid, IGNORE_MISSING) : null;
        \local_rewind\event\checkpoint_deleted::create([
            'objectid' => $checkpoint->id, 'context' => $context ?: context_course::instance($checkpoint->courseid),
        ])->trigger();
    }
}
