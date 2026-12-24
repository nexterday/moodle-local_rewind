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

/**
 * Checks that a restore has left the work of students alone.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class studentdata {
    /** @var int Above this number of rows a table is only counted. */
    public const MAXROWS = 20000;

    /** @var array[] source name => what was there before */
    private array $before = [];

    /** @var bool whether Moodle may calculate grades again */
    private readonly bool $regrade;

    /**
     * Remembers the present data.
     *
     * @param base $adapter
     * @param bool $regrade whether the plan has announced that grades are calculated again
     */
    public function __construct(
        /** @var base */
        private readonly base $adapter,
        bool $regrade,
    ) {
        global $DB;
        $this->regrade = $regrade;
        foreach ($adapter->student_sources() as $name => $source) {
            $this->before[$name] = $this->read($source);
            $this->before[$name]['shown'] = isset($source['shown']) ? $DB->count_records_sql(
                "SELECT COUNT(1) FROM {$source['from']} WHERE {$source['where']} AND {$source['shown']}",
                $source['params']
            ) : $this->before[$name]['count'];
        }
    }

    /**
     * Names of the sources in which something from before is different or missing. New rows are fine: students go on working.
     *
     * @return string[]
     */
    public function damaged(): array {
        $damaged = [];
        foreach ($this->adapter->student_sources() as $name => $source) {
            $before = $this->before[$name];
            $now = $this->read($source, $before['rows'] !== null);
            if ($before['rows'] === null) {
                $lost = $now['count'] < $before['count'] || $now['last'] < $before['last'];
            } else {
                $lost = (bool)array_diff_assoc($before['rows'], $now['rows']);
            }
            if ($lost) {
                $damaged[] = $name;
            }
        }
        return $damaged;
    }

    /**
     * What was checked, for the message to the teacher.
     *
     * @return array[] source name => [number to show, whether they were compared one by one]
     */
    public function summary(): array {
        return array_map(
            fn(array $before): array => [$before['shown'], $before['rows'] !== null],
            array_filter($this->before, fn(array $before): bool => $before['shown'] > 0)
        );
    }

    /**
     * Reads one source.
     *
     * @param array $source from, where, params, ignore, derived, shown
     * @param bool|null $compare whether to read each row, null to decide by the number
     * @return array count, last id and a mark per row, or null instead of the marks
     */
    private function read(array $source, ?bool $compare = null): array {
        global $DB;
        $sql = "FROM {$source['from']} WHERE {$source['where']}";
        $total = $DB->get_record_sql("SELECT COUNT(1) AS rowcount, MAX(t.id) AS lastid $sql", $source['params']);
        $result = ['count' => (int)$total->rowcount, 'last' => (int)$total->lastid, 'rows' => null];
        if (!($compare ?? $result['count'] <= self::MAXROWS)) {
            return $result;
        }
        $ignore = array_merge($source['ignore'] ?? [], $this->regrade ? $source['derived'] ?? [] : []);
        $ignore = array_flip($ignore);
        $result['rows'] = [];
        $rows = $DB->get_recordset_sql("SELECT t.* $sql", $source['params']);
        foreach ($rows as $row) {
            $result['rows'][$row->id] = sha1(json_encode(array_diff_key((array)$row, $ignore)));
        }
        $rows->close();
        return $result;
    }
}
