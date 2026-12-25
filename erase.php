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
 * Removes versions of an activity for good.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\store;

require_once('../../config.php');

$snapshot = store::get(required_param('id', PARAM_INT));
$earlier = optional_param('earlier', 0, PARAM_BOOL);
[$course, $cm] = get_course_and_cm_from_cmid($snapshot->cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/rewind:view', $context);
require_capability('local/rewind:erase', $context);

$history = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]);
$url = new moodle_url('/local/rewind/erase.php', ['id' => $snapshot->id, 'earlier' => $earlier]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('erase', 'local_rewind'));
$PAGE->set_heading($course->fullname);
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // As on the tool pages of Moodle. The links to the next activity also fail for a subsection, since Moodle 5.3.
    $PAGE->set_show_navigation_footer(false);
}

if (optional_param('confirm', 0, PARAM_BOOL) && data_submitted()) {
    require_sesskey();
    $ids = $earlier ? store::up_to($snapshot) : [(int)$snapshot->id];
    foreach ($ids as $id) {
        store::erase($id);
        \local_rewind\event\version_erased::create(['objectid' => $id, 'context' => $context])->trigger();
    }
    redirect($history, get_string('erased', 'local_rewind', count($ids)), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->confirm(
    get_string($earlier ? 'eraseconfirmearlier' : 'eraseconfirm', 'local_rewind', userdate($snapshot->timecreated)),
    new single_button(new moodle_url($url, ['confirm' => 1]), get_string('erase', 'local_rewind'), 'post'),
    $history
);
echo $OUTPUT->footer();
