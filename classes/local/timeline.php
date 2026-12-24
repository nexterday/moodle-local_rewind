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
 * The versions of an activity in the order of time.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timeline {
    /** @var int Versions on one page. */
    public const PAGESIZE = 50;

    /**
     * Versions for one page, newest first.
     *
     * @param int $cmid
     * @param int $page
     * @return array[] id, title, short title, what, who and number of changes
     */
    public static function page(int $cmid, int $page): array {
        global $DB;
        $versions = $DB->get_records(
            'local_rewind_snapshot',
            ['cmid' => $cmid],
            'id DESC',
            'id, userid, source, changes, timecreated',
            $page * self::PAGESIZE,
            self::PAGESIZE
        );
        $names = checkpoints::names($cmid);
        return array_map(fn(stdClass $version): array => [
            'id' => (int)$version->id,
            'title' => self::title($version),
            'time' => userdate($version->timecreated),
            'what' => get_string('source_' . $version->source, 'local_rewind'),
            'who' => self::who((int)$version->userid),
            'changes' => (int)$version->changes,
            'checkpoints' => implode(', ', $names[$version->id] ?? []),
        ], array_values($versions));
    }

    /**
     * Number of versions.
     *
     * @param int $cmid
     * @return int
     */
    public static function count(int $cmid): int {
        global $DB;
        return $DB->count_records('local_rewind_snapshot', ['cmid' => $cmid]);
    }

    /**
     * Date and person of a version.
     *
     * @param stdClass $version
     * @return string plain text
     */
    public static function title(stdClass $version): string {
        $who = self::who((int)$version->userid);
        return userdate($version->timecreated) . ($who === '' ? '' : ", $who");
    }

    /**
     * Name of a person, empty if nobody is known.
     *
     * @param int $userid
     * @return string plain text
     */
    public static function who(int $userid): string {
        static $names = [];
        if (!$userid) {
            return '';
        }
        if (!isset($names[$userid]) || PHPUNIT_TEST) {
            $user = \core_user::get_user($userid);
            $names[$userid] = $user && !$user->deleted ? fullname($user) : '';
        }
        return $names[$userid];
    }
}
