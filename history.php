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
 * The versions of an activity.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\adapter\base;
use local_rewind\local\checkpoints;
use local_rewind\local\store;
use local_rewind\local\timeline;
use local_rewind\output\version;

require_once('../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$with = optional_param('with', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
[$course, $cm] = get_course_and_cm_from_cmid($cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/rewind:view', $context);

$url = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]);
$PAGE->set_url(new moodle_url($url, ['id' => $id, 'with' => $with, 'page' => $page]));
$PAGE->set_title(get_string('historyof', 'local_rewind', $cm->get_formatted_name()));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();
if (method_exists($PAGE, 'set_show_navigation_footer')) {
    // As on the tool pages of Moodle. The links to the next activity also fail for a subsection, since Moodle 5.3.
    $PAGE->set_show_navigation_footer(false);
}

$versions = timeline::page($cm->id, $page);
// Without a choice, the page opens with the version before the newest one: that is what people look for after a mistake.
$id = $id ?: ($versions[1]['id'] ?? $versions[0]['id'] ?? 0);
$record = get_coursemodule_from_id('', $cm->id, 0, false, MUST_EXIST);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('historyof', 'local_rewind', $cm->get_formatted_name()), 2);
if (!base::create($record)) {
    echo $OUTPUT->notification(get_string('switchedoff', 'local_rewind'), \core\output\notification::NOTIFY_INFO);
} else if (!$versions) {
    echo $OUTPUT->notification(get_string('nohistory', 'local_rewind'), \core\output\notification::NOTIFY_INFO);
} else {
    $snapshot = store::get($id);
    if ($snapshot->cmid != $cm->id) {
        throw new moodle_exception('invalidrecord', 'error', $url, 'local_rewind_snapshot');
    }
    $version = new version($snapshot, $record, store::other($snapshot, $with));
    $choices = array_map(fn(array $item): array => $item + [
        'chosen' => $item['id'] === (int)$id,
        'compared' => $item['id'] === $with,
        'url' => (new moodle_url($url, ['id' => $item['id'], 'with' => $with, 'page' => $page]))->out(false),
    ], $versions);
    $ascending = array_reverse($choices);
    $position = array_search((int)$id, array_column($ascending, 'id'), true);
    echo $OUTPUT->render_from_template('local_rewind/history', [
        'cmid' => $cm->id,
        'page' => $page,
        'versions' => $choices,
        'json' => json_encode(array_map(fn(array $item): array => [
            'id' => $item['id'],
            'text' => get_string('sliderposition', 'local_rewind', [
                'title' => $item['title'], 'what' => $item['what'], 'changes' => $item['changes'],
            ]),
        ], $ascending)),
        'last' => count($ascending) - 1,
        'position' => $position === false ? 0 : $position,
        'several' => count($ascending) > 1,
        'with' => $with,
        'baseurl' => $url->out(false),
        'version' => $version->export_for_template($OUTPUT),
        'courseid' => $course->id,
        'sesskey' => sesskey(),
        'maycheckpoint' => has_capability('local/rewind:checkpoint', context_course::instance($course->id)),
        'checkpointurl' => (new moodle_url('/local/rewind/checkpoint.php'))->out(false),
        'maxname' => checkpoints::MAXNAME,
        'owncheckpoints' => array_values(array_map(
            fn(stdClass $checkpoint): array => ['id' => $checkpoint->id, 'name' => $checkpoint->name],
            checkpoints::all((int)$course->id, (int)$cm->id)
        )),
    ]);
    echo $OUTPUT->paging_bar(timeline::count($cm->id), $page, timeline::PAGESIZE, $url);
    $PAGE->requires->js_call_amd('local_rewind/timeline', 'init');
}
echo $OUTPUT->footer();
