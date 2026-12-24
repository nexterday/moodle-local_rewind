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

use stdClass;

/**
 * Who changed what in a course, across all activities.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_timeline {
    /** @var int Entries on one page. */
    public const PAGESIZE = 50;

    /** @var string */
    private readonly string $sql;

    /** @var array */
    private readonly array $params;

    /**
     * Constructor.
     *
     * @param int $courseid
     * @param int $since
     * @param int $userid 0 for everybody
     * @param int $cmid 0 for all activities and the sections
     */
    public function __construct(
        /** @var int */
        private readonly int $courseid,
        int $since = 0,
        int $userid = 0,
        int $cmid = 0,
    ) {
        global $DB;
        $visible = checkpoints::visible_activities($courseid);
        $visible = $cmid ? array_intersect($visible, [$cmid]) : $visible;
        [$insql, $params] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, 'cm', true, 0);
        $person = $userid ? 'AND userid = :user1' : '';
        $sql = "SELECT id, cmid, userid, source, changes, timecreated
                  FROM {local_rewind_snapshot}
                 WHERE courseid = :course1 AND timecreated >= :since1 AND source <> 'baseline' AND cmid $insql $person";
        $params += ['course1' => $courseid, 'since1' => $since, 'user1' => $userid];
        if (!$cmid) {
            $person = $userid ? 'AND userid = :user2' : '';
            $sql .= " UNION ALL
                SELECT id, 0 AS cmid, userid, source, 0 AS changes, timecreated
                  FROM {local_rewind_course}
                 WHERE courseid = :course2 AND timecreated >= :since2 AND source <> 'baseline' $person";
            $params += ['course2' => $courseid, 'since2' => $since, 'user2' => $userid];
        }
        $this->sql = $sql;
        $this->params = $userid ? $params : array_diff_key($params, ['user1' => 1, 'user2' => 1]);
    }

    /**
     * Number of entries.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        return $DB->count_records_sql("SELECT COUNT(1) FROM ({$this->sql}) entries", $this->params);
    }

    /**
     * Entries of one page, newest first.
     *
     * @param int $page
     * @return array[]
     */
    public function page(int $page): array {
        global $DB;
        $modinfo = get_fast_modinfo($this->courseid);
        $rows = $DB->get_recordset_sql(
            "SELECT * FROM ({$this->sql}) entries ORDER BY timecreated DESC, id DESC, cmid DESC",
            $this->params,
            $page * self::PAGESIZE,
            self::PAGESIZE
        );
        $entries = [];
        foreach ($rows as $row) {
            $cm = $row->cmid ? $modinfo->cms[$row->cmid] ?? null : null;
            $url = $row->cmid ? new \moodle_url('/local/rewind/history.php', ['cmid' => $row->cmid, 'id' => $row->id]) : null;
            $entries[] = [
                'time' => userdate($row->timecreated),
                'who' => timeline::who((int)$row->userid),
                'name' => $cm ? $cm->get_formatted_name() : get_string('coursestructure', 'local_rewind'),
                'what' => get_string('source_' . $row->source, 'local_rewind'),
                'changes' => (int)$row->changes,
                'url' => $url?->out(false),
            ];
        }
        $rows->close();
        return $entries;
    }

    /**
     * People who have changed something in a course.
     *
     * @param int $courseid
     * @return string[] user id => name
     */
    public static function people(int $courseid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(checkpoints::visible_activities($courseid), SQL_PARAMS_QM, '', true, 0);
        $ids = $DB->get_fieldset_sql(
            "SELECT userid FROM {local_rewind_snapshot} WHERE courseid = ? AND userid <> 0 AND cmid $insql
              UNION
             SELECT userid FROM {local_rewind_course} WHERE courseid = ? AND userid <> 0",
            [$courseid, ...$params, $courseid]
        );
        $people = array_filter(array_combine($ids, array_map(fn($id): string => timeline::who((int)$id), $ids)));
        \core_collator::asort($people);
        return $people;
    }
}
