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
 * Decides which versions are kept.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class retention {
    /**
     * Removes the versions of an activity that are too old or too many.
     *
     * The newest version and the versions of checkpoints always stay.
     *
     * @param int $cmid
     * @return int number of removed versions
     */
    public static function thin(int $cmid): int {
        global $DB;
        $versions = $DB->get_records_sql(
            "SELECT s.id, s.timecreated,
                    CASE WHEN EXISTS (SELECT 1 FROM {local_rewind_checkpoint_item} i WHERE i.snapshotid = s.id)
                         THEN 1 ELSE 0 END AS checkpoint
               FROM {local_rewind_snapshot} s
              WHERE s.cmid = ?
           ORDER BY s.id DESC",
            [$cmid]
        );
        $remove = self::surplus(array_values($versions), \core\di::get(\core\clock::class)->time());
        foreach ($remove as $id) {
            store::erase($id);
        }
        return count($remove);
    }

    /**
     * Removes the versions of the sections of a course that are too old or too many.
     *
     * @param int $courseid
     * @return int number of removed versions
     */
    public static function thin_course(int $courseid): int {
        global $DB;
        $versions = $DB->get_records_sql(
            "SELECT s.id, s.courseid, s.timecreated,
                    CASE WHEN EXISTS (SELECT 1 FROM {local_rewind_checkpoint_item} i WHERE i.coursestateid = s.id)
                         THEN 1 ELSE 0 END AS checkpoint
               FROM {local_rewind_course} s
              WHERE s.courseid = ?
           ORDER BY s.id DESC",
            [$courseid]
        );
        $remove = self::surplus(array_values($versions), \core\di::get(\core\clock::class)->time());
        foreach ($remove as $id) {
            course_state::erase($versions[$id]);
        }
        return count($remove);
    }

    /**
     * Removes the oldest versions of the site until all of them together fit into the space the administrator allows.
     *
     * The newest version of each activity and the versions of checkpoints always stay, so the result can be larger.
     *
     * @return int number of removed versions
     */
    public static function limit_size(): int {
        global $DB;
        $limit = config::number('maxsize') * 1024 * 1024;
        $removed = 0;
        while ($limit && statistics::size() > $limit) {
            $ids = array_keys($DB->get_records_sql(
                'SELECT s.id
                   FROM {local_rewind_snapshot} s
                  WHERE EXISTS (SELECT 1 FROM {local_rewind_snapshot} n WHERE n.cmid = s.cmid AND n.id > s.id)
                        AND NOT EXISTS (SELECT 1 FROM {local_rewind_checkpoint_item} i WHERE i.snapshotid = s.id)
               ORDER BY s.timecreated, s.id',
                [],
                0,
                100
            ));
            if (!$ids) {
                break;
            }
            foreach ($ids as $id) {
                store::erase($id);
            }
            $removed += count($ids);
        }
        return $removed;
    }

    /**
     * Chooses the versions to remove.
     *
     * @param \stdClass[] $versions newest first, with id, timecreated and checkpoint
     * @param int $now
     * @return int[] ids
     */
    public static function surplus(array $versions, int $now): array {
        $all = $now - config::number('keepall') * DAYSECS;
        $daily = $now - max(config::number('keepdaily'), config::number('keepall')) * DAYSECS;
        $max = max(1, config::number('maxversions'));
        $remove = [];
        $days = [];
        $kept = 0;
        foreach ($versions as $index => $version) {
            $day = userdate($version->timecreated, '%Y%m%d', \core_date::get_server_timezone());
            $keep = $index === 0 || $version->checkpoint;
            if (!$keep && $kept < $max) {
                $keep = $version->timecreated >= $all || ($version->timecreated >= $daily && !isset($days[$day]));
            }
            if ($keep) {
                $kept++;
                $days[$day] = true;
            } else {
                $remove[] = (int)$version->id;
            }
        }
        return $remove;
    }
}
