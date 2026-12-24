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
use local_rewind\local\course_state;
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
    /** @var int Most quizzes to record after one question was changed. The others follow with their next change. */
    private const MAXQUIZZES = 50;

    /**
     * An activity was created or updated.
     *
     * @param base $event
     */
    public static function saved(base $event): void {
        if (restorer::$running) {
            return;
        }
        course_state::try_capture((int)$event->courseid, 'edit', (int)$event->userid);
        // The activity is saved already. A missing snapshot must not look like a failed save.
        $before = store::latest($event->objectid);
        $after = store::try_capture((int)$event->objectid, 'edit', (int)$event->userid);
        if (CLI_SCRIPT || AJAX_SCRIPT || WS_SERVER || !has_capability('local/rewind:view', $event->get_context())) {
            return;
        }
        if ($before && $after && $before->id !== $after->id) {
            $url = new \moodle_url('/local/rewind/history.php', ['cmid' => $event->objectid, 'id' => $before->id]);
            \core\notification::success(get_string('savedundo', 'local_rewind', $url->out()));
        }
    }

    /**
     * A section was created, changed or deleted, or an activity was deleted.
     *
     * @param base $event
     */
    public static function sections(base $event): void {
        if (!restorer::$running) {
            course_state::try_capture((int)$event->courseid, 'edit', (int)$event->userid);
        }
    }

    /**
     * A question was changed. Quizzes that always use the newest version have changed with it.
     *
     * @param base $event
     */
    public static function question(base $event): void {
        global $DB;
        if (restorer::$running || !\local_rewind\local\config::records('quiz')) {
            return;
        }
        $contextids = $DB->get_fieldset_sql(
            "SELECT DISTINCT r.usingcontextid
               FROM {question_versions} v
               JOIN {question_references} r ON r.questionbankentryid = v.questionbankentryid
              WHERE v.questionid = ? AND r.component = 'mod_quiz' AND r.questionarea = 'slot' AND r.version IS NULL",
            [$event->objectid]
        );
        foreach (array_slice($contextids, 0, self::MAXQUIZZES) as $contextid) {
            $context = \context::instance_by_id($contextid, IGNORE_MISSING);
            if ($context instanceof \context_module) {
                store::try_capture((int)$context->instanceid, 'structure', (int)$event->userid);
            }
        }
    }

    /**
     * The questions of a quiz, the chapters of a book or the files of a folder were changed.
     *
     * @param base $event
     */
    public static function structure(base $event): void {
        if ($event->contextlevel == CONTEXT_MODULE) {
            api::record((int)$event->contextinstanceid, (int)$event->userid);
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
