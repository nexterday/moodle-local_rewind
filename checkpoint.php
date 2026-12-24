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

/**
 * Creates, renames and deletes checkpoints.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\checkpoints;

require_once('../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$cm = $cmid ? get_coursemodule_from_id('', $cmid, $courseid, false, MUST_EXIST) : null;
$course = get_course($courseid);
require_login($course, false, $cm);
require_capability('local/rewind:checkpoint', context_course::instance($course->id));
if ($cm) {
    require_capability('local/rewind:view', context_module::instance($cm->id));
} else {
    require_capability('local/rewind:viewcourse', context_course::instance($course->id));
}
$PAGE->set_url('/local/rewind/checkpoint.php', ['courseid' => $course->id, 'cmid' => $cmid, 'action' => $action]);

$back = $cm ? new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id])
    : new moodle_url('/local/rewind/course.php', ['id' => $course->id]);
if (!data_submitted()) {
    redirect($back);
}
require_sesskey();
$type = \core\output\notification::NOTIFY_SUCCESS;
try {
    if ($action === 'create') {
        checkpoints::create((int)$course->id, $cmid, required_param('name', PARAM_TEXT));
        $message = get_string('checkpointcreated', 'local_rewind');
    } else {
        $checkpoint = checkpoints::get(required_param('id', PARAM_INT), (int)$course->id);
        if ($checkpoint->cmid != $cmid) {
            throw new moodle_exception('invalidrecord', 'error', $back, 'local_rewind_checkpoint');
        }
        if ($action === 'rename') {
            checkpoints::rename($checkpoint, required_param('name', PARAM_TEXT));
            $message = get_string('changessaved');
        } else if ($action === 'delete') {
            checkpoints::delete($checkpoint);
            $message = get_string('checkpointdeleted', 'local_rewind');
        } else {
            throw new moodle_exception('invalidaction', 'error', $back);
        }
    }
} catch (moodle_exception $e) {
    $message = $e->getMessage();
    $type = \core\output\notification::NOTIFY_ERROR;
}
redirect($back, $message, null, $type);
