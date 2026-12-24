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
 * Brings back a version, or the chosen part of it.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\restorer;
use local_rewind\local\selection;
use local_rewind\local\store;

require_once('../../config.php');

$snapshot = store::get(required_param('id', PARAM_INT));
[$course, $cm] = get_course_and_cm_from_cmid($snapshot->cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/rewind:restore', $context);
require_capability('moodle/course:manageactivities', $context);
$PAGE->set_url('/local/rewind/restore.php', ['id' => $snapshot->id]);

$url = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id, 'id' => $snapshot->id]);
if (!data_submitted()) {
    redirect($url);
}
require_sesskey();
$selection = selection::from_form(
    optional_param_array('bundles', [], PARAM_NOTAGS),
    optional_param_array('places', [], PARAM_NOTAGS)
);
try {
    $restorer = new restorer($snapshot);
    $plan = $restorer->restore(
        required_param('expected', PARAM_ALPHANUM),
        $selection,
        optional_param('accepted', false, PARAM_BOOL)
    );
} catch (moodle_exception $e) {
    redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
}
if (!$plan->changes) {
    redirect($url, get_string('nothingchosen', 'local_rewind'), null, \core\output\notification::NOTIFY_INFO);
}
$undo = store::before_restore($cm->id);
$message = get_string('restored', 'local_rewind', count($plan->changes)) . ' ' . $restorer->report($plan);
if ($undo) {
    $link = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id, 'id' => $undo->id]);
    $message .= ' ' . html_writer::link($link, get_string('undorestore', 'local_rewind'));
}
$history = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]);
redirect($history, $message, null, \core\output\notification::NOTIFY_SUCCESS);
