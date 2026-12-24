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

namespace local_rewind;

use core\event\base;
use local_rewind\local\restorer;
use local_rewind\local\store;

/**
 * Records a snapshot after an activity was saved.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An activity was created or updated.
     *
     * @param base $event
     */
    public static function saved(base $event): void {
        if (restorer::$running) {
            return;
        }
        // The activity is saved already. A missing snapshot must not look like a failed save.
        $before = store::latest($event->objectid);
        $after = store::try_capture((int)$event->objectid, 'edit', (int)$event->userid);
        if ($before && $after && $before->id !== $after->id && !CLI_SCRIPT && !AJAX_SCRIPT && !WS_SERVER) {
            $url = new \moodle_url('/local/rewind/history.php', ['cmid' => $event->objectid, 'id' => $before->id]);
            \core\notification::success(get_string('savedundo', 'local_rewind', $url->out()));
        }
    }

    /**
     * The questions, marks or sections of a quiz were changed.
     *
     * @param base $event
     */
    public static function structure(base $event): void {
        if (!restorer::$running && $event->contextlevel == CONTEXT_MODULE) {
            store::try_capture((int)$event->contextinstanceid, 'structure', (int)$event->userid);
        }
    }

    /**
     * An activity was deleted.
     *
     * @param base $event
     */
    public static function deleted(base $event): void {
        store::delete($event->objectid);
    }

    /**
     * All activities of a course were deleted, together with the course or to make room for a restored backup.
     *
     * @param base $event
     */
    public static function course_emptied(base $event): void {
        store::delete_orphans();
    }
}
