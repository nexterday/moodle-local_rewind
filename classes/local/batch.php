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

use context_module;
use local_rewind\local\adapter\base;
use local_rewind\output\version;
use stdClass;

/**
 * Brings back several activities of a course, each one on its own.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class batch {
    /** @var int Most activities in one go. */
    public const MAXITEMS = 100;

    /** @var int Above this number the work is done in the background. */
    public const MAXDIRECT = 20;

    /** @var array[] course module id => [id of the version or 0, reason why it is left out or null] */
    private array $activities = [];

    /** @var stdClass|null version of the sections */
    private ?stdClass $coursestate = null;

    /**
     * Constructor.
     *
     * @param int $courseid
     */
    private function __construct(
        /** @var int */
        private readonly int $courseid,
    ) {
    }

    /**
     * What a page or a task was asked to bring back.
     *
     * @param array $source courseid, and checkpoint or since and userid
     * @return self
     */
    public static function from_source(array $source): self {
        if (!empty($source['checkpoint'])) {
            return self::from_checkpoint(checkpoints::get((int)$source['checkpoint'], (int)$source['courseid']));
        }
        return self::from_period((int)$source['courseid'], (int)$source['since'], (int)$source['userid']);
    }

    /**
     * Back to a checkpoint.
     *
     * @param stdClass $checkpoint
     * @return self
     */
    public static function from_checkpoint(stdClass $checkpoint): self {
        global $DB;
        $batch = new self((int)$checkpoint->courseid);
        $batch->activities = array_map(fn($id): array => [(int)$id, null], $DB->get_records_sql_menu(
            'SELECT s.cmid, s.id
               FROM {local_rewind_checkpoint_item} i
               JOIN {local_rewind_snapshot} s ON s.id = i.snapshotid
              WHERE i.checkpointid = ?',
            [$checkpoint->id]
        ));
        $stateid = $DB->get_field_select(
            'local_rewind_checkpoint_item',
            'coursestateid',
            'checkpointid = ? AND coursestateid <> 0',
            [$checkpoint->id]
        );
        $batch->coursestate = $stateid ? course_state::get($stateid) : null;
        return $batch;
    }

    /**
     * Undoes the changes since a time.
     *
     * @param int $courseid
     * @param int $since
     * @param int $userid only the changes of this person, 0 for everybody
     * @return self
     */
    public static function from_period(int $courseid, int $since, int $userid): self {
        global $DB;
        $batch = new self($courseid);
        $rows = $DB->get_records_select(
            'local_rewind_snapshot',
            "courseid = ? AND timecreated >= ? AND source <> 'baseline'",
            [$courseid, $since],
            'id',
            'id, cmid, userid'
        );
        $byactivity = [];
        foreach ($rows as $row) {
            $byactivity[$row->cmid][] = $row;
        }
        foreach ($byactivity as $cmid => $versions) {
            $target = self::before('local_rewind_snapshot', 'cmid', $cmid, $versions, $userid);
            if ($target) {
                $batch->activities[$cmid] = $target;
            }
        }
        $states = $DB->get_records_select(
            'local_rewind_course',
            "courseid = ? AND timecreated >= ? AND source <> 'baseline'",
            [$courseid, $since],
            'id',
            'id, userid'
        );
        $target = $states ? self::before('local_rewind_course', 'courseid', $courseid, array_values($states), $userid) : null;
        $batch->coursestate = $target && $target[0] ? course_state::get($target[0]) : null;
        return $batch;
    }

    /**
     * The version before the first change of a person.
     *
     * @param string $table
     * @param string $column
     * @param int $value
     * @param stdClass[] $versions changes in the period, oldest first
     * @param int $userid
     * @return array|null [id or 0, reason], null if the person has changed nothing
     */
    private static function before(string $table, string $column, int $value, array $versions, int $userid): ?array {
        global $DB;
        $own = $userid ? array_filter($versions, fn(stdClass $version): bool => (int)$version->userid === $userid) : $versions;
        if (!$own) {
            return null;
        }
        $first = reset($own);
        foreach ($versions as $version) {
            if ($version->id > $first->id && $userid && (int)$version->userid !== $userid) {
                return [0, 'otherperson'];
            }
        }
        $id = $DB->get_field_sql("SELECT MAX(id) FROM {{$table}} WHERE $column = ? AND id < ?", [$value, $first->id]);
        return $id ? [(int)$id, null] : [0, 'created'];
    }

    /**
     * What would happen, for the page that asks for consent.
     *
     * @return array with activities, structure and more
     */
    public function preview(): array {
        $modinfo = get_fast_modinfo($this->courseid);
        $items = [];
        $more = false;
        foreach ($this->activities as $cmid => [$snapshotid, $reason]) {
            $cm = $modinfo->cms[$cmid] ?? null;
            if (!$cm || !checkpoints::may_see($cm)) {
                continue;
            }
            $item = ['cmid' => $cmid, 'name' => $cm->get_formatted_name(), 'reason' => $reason, 'expected' => ''];
            if (!$reason) {
                $record = $cm->get_course_module_record(true);
                $adapter = base::create($record);
                $snapshot = store::get($snapshotid);
                $then = json_decode($snapshot->state, true);
                if (!$adapter || !state::differences($adapter, state::read($record, $adapter), $then)) {
                    continue;
                }
                if (count($items) >= self::MAXITEMS) {
                    $more = true;
                    break;
                }
                $item = $this->describe($item, $cm->context, $adapter, $snapshot);
            }
            $items[] = $item + ['url' => (new \moodle_url(
                '/local/rewind/history.php',
                ['cmid' => $cmid] + ($snapshotid ? ['id' => $snapshotid] : [])
            ))->out(false)];
        }
        return ['activities' => $items, 'structure' => $this->structure(), 'more' => $more];
    }

    /**
     * Adds what a restore of one activity would do.
     *
     * @param array $item
     * @param context_module $context
     * @param base $adapter
     * @param stdClass $snapshot
     * @return array
     */
    private function describe(array $item, context_module $context, base $adapter, stdClass $snapshot): array {
        if (!$adapter->can_restore()) {
            return ['reason' => 'watchonly'] + $item;
        }
        if (!version::may_restore($context)) {
            return ['reason' => 'noright'] + $item;
        }
        $plan = (new restorer($snapshot))->plan();
        if (!$plan->changes) {
            return ['reason' => 'onlykept'] + $item;
        }
        return [
            'expected' => $plan->hash(),
            'changes' => count($plan->changes),
            'kept' => count($plan->kept),
            'effects' => array_values(array_unique(array_map([$adapter, 'effect'], $plan->effects))),
        ] + $item;
    }

    /**
     * What would happen to the sections.
     *
     * @return array|null
     */
    private function structure(): ?array {
        if (!$this->coursestate || !course_restorer::allowed($this->courseid)) {
            return null;
        }
        $now = course_state::read($this->courseid);
        $restorer = new course_restorer($this->coursestate);
        $target = $restorer->target($now);
        if ($target === $now) {
            return null;
        }
        return [
            'expected' => $restorer->hash($now),
            'places' => textdiff::lines(
                course_state::lines($now, $this->courseid),
                course_state::lines($target, $this->courseid)
            ),
        ];
    }

    /**
     * Restores what was chosen. A failure in one activity does not stop the others.
     *
     * @param string[] $chosen course module id => hash of the state the user has seen
     * @param string $structure hash of the sections the user has seen, empty to leave them
     * @param bool $accepted whether the teacher has agreed to the effects on students
     * @return array[] name, and the message or empty if it worked
     */
    public function run(array $chosen, string $structure, bool $accepted): array {
        \core_php_time_limit::raise(600);
        $results = [];
        $modinfo = get_fast_modinfo($this->courseid);
        foreach (array_slice($chosen, 0, self::MAXITEMS, true) as $cmid => $expected) {
            [$snapshotid, $reason] = $this->activities[$cmid] ?? [0, 'unknown'];
            $cm = $modinfo->cms[$cmid] ?? null;
            if (!$cm || !$snapshotid || $reason || !checkpoints::may_see($cm) || !version::may_restore($cm->context)) {
                continue;
            }
            $results[] = ['name' => $cm->get_formatted_name(), 'error' => self::attempt(
                fn() => (new restorer(store::get($snapshotid)))->restore($expected, null, $accepted)
            )];
        }
        if ($structure !== '' && $this->coursestate) {
            $results[] = ['name' => get_string('coursestructure', 'local_rewind'), 'error' => self::attempt(
                fn() => (new course_restorer($this->coursestate))->restore($structure)
            )];
        }
        return $results;
    }

    /**
     * Runs one restore.
     *
     * @param callable $restore
     * @return string message, empty if it worked
     */
    private static function attempt(callable $restore): string {
        try {
            $restore();
            return '';
        } catch (\moodle_exception $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            debugging('Rewind could not restore: ' . $e->getMessage(), DEBUG_NORMAL, $e->getTrace());
            return get_string('restorefailed', 'local_rewind');
        }
    }
}
