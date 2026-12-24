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

namespace local_rewind\task;

use local_rewind\local\config;
use local_rewind\local\course_state;
use local_rewind\local\store;

/**
 * Records a first version of activities that existed before Rewind, a few at a time.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class first_recording extends \core\task\scheduled_task {
    /** @var int Longest run in seconds. */
    private const SECONDS = 120;

    #[\Override]
    public function get_name(): string {
        return get_string('taskfirstrecording', 'local_rewind');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        if (!config::enabled()) {
            return;
        }
        $courses = $DB->get_fieldset_sql(
            'SELECT c.id
               FROM {course} c
              WHERE c.id <> ? AND NOT EXISTS (SELECT 1 FROM {local_rewind_course} r WHERE r.courseid = c.id)
           ORDER BY c.id',
            [SITEID]
        );
        $end = time() + self::SECONDS;
        foreach ($courses as $courseid) {
            course_state::try_capture((int)$courseid, 'baseline');
            if (time() > $end) {
                return;
            }
        }
        $from = (int)get_config('local_rewind', 'recordedto');
        do {
            $cms = $DB->get_records_sql(
                "SELECT cm.id
                   FROM {course_modules} cm
                  WHERE cm.id > ? AND cm.deletioninprogress = 0
                        AND NOT EXISTS (SELECT 1 FROM {local_rewind_snapshot} s WHERE s.cmid = cm.id)
               ORDER BY cm.id",
                [$from],
                0,
                200
            );
            foreach (array_keys($cms) as $cmid) {
                store::try_capture($cmid, 'baseline');
                $from = $cmid;
                if (time() > $end) {
                    break;
                }
            }
            // After the last activity the next run starts again, for activity types that were switched on later.
            set_config('recordedto', $cms ? $from : 0, 'local_rewind');
        } while ($cms && time() <= $end);
    }
}
