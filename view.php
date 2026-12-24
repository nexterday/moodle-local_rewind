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
 * Compares a snapshot with the activity as it is now, and restores it.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\label;
use local_rewind\local\restorer;
use local_rewind\local\store;

require_once('../../config.php');

$snapshot = store::get(required_param('id', PARAM_INT));
[$course, $cm] = get_course_and_cm_from_cmid($snapshot->cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/rewind:restore', $context);
require_capability('moodle/course:manageactivities', $context);

$url = new moodle_url('/local/rewind/view.php', ['id' => $snapshot->id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('compare', 'local_rewind'));
$PAGE->set_heading($course->fullname);

$restorer = new restorer($snapshot);
$expected = optional_param('expected', '', PARAM_ALPHANUM);
if ($expected !== '' && data_submitted()) {
    require_sesskey();
    try {
        $plan = $restorer->restore($expected);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect(
        new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]),
        get_string('restored', 'local_rewind', count($plan->changes)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$plan = $restorer->plan();
$row = fn(string $key, array $then): array => [
    'name' => label::name($key),
    'now' => label::value($key, $plan->now[$key] ?? null),
    'then' => label::value($key, $then[$key] ?? null),
];
$kept = [];
foreach ($plan->kept as $key => $reason) {
    $kept[] = ['name' => label::name($key), 'reason' => get_string("kept_$reason", 'local_rewind')];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('compare', 'local_rewind'), 3);
echo $OUTPUT->render_from_template('local_rewind/view', [
    'time' => userdate($snapshot->timecreated),
    'changes' => array_map(fn(string $key): array => $row($key, $plan->target), $plan->changes),
    'anychanges' => (bool)$plan->changes,
    'kept' => $kept,
    'anykept' => (bool)$kept,
    'expected' => $plan->hash(),
    'sesskey' => sesskey(),
    'action' => $url->out(false),
    'back' => (new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]))->out(false),
]);
echo $OUTPUT->footer();
