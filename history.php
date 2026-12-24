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
 * Snapshots of an activity.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\store;

require_once('../../config.php');

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/rewind:view', $context);

$PAGE->set_url('/local/rewind/history.php', ['cmid' => $cm->id]);
$PAGE->set_title(get_string('history', 'local_rewind'));
$PAGE->set_heading($course->fullname);

$latest = store::latest($cm->id);
$snapshots = [];
foreach (store::history($cm->id) as $snapshot) {
    $user = $snapshot->userid ? core_user::get_user($snapshot->userid) : null;
    $snapshots[] = [
        'time' => userdate($snapshot->timecreated),
        'what' => get_string('source_' . $snapshot->source, 'local_rewind'),
        'who' => $user ? fullname($user) : '',
        'latest' => $snapshot->id === $latest->id,
        'url' => (new moodle_url('/local/rewind/view.php', ['id' => $snapshot->id]))->out(false),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('history', 'local_rewind'), 3);
echo $OUTPUT->render_from_template('local_rewind/history', ['snapshots' => $snapshots, 'any' => (bool)$snapshots]);
echo $OUTPUT->footer();
