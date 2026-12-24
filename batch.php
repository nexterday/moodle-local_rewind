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
 * Brings back several activities of a course: a checkpoint, or everything that was changed since a time.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\batch;
use local_rewind\local\checkpoints;
use local_rewind\local\course_timeline;
use local_rewind\local\timeline;

require_once('../../config.php');

$course = get_course(required_param('courseid', PARAM_INT));
$checkpointid = optional_param('checkpoint', 0, PARAM_INT);
$since = optional_param('since', 0, PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/rewind:viewcourse', $context);
$mayrestore = has_all_capabilities(['local/rewind:restorecourse', 'moodle/course:update'], $context);

$params = $checkpointid ? ['checkpoint' => $checkpointid] : ['since' => $since, 'userid' => $userid];
$url = new moodle_url('/local/rewind/batch.php', ['courseid' => $course->id] + $params);
$back = new moodle_url('/local/rewind/course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_heading($course->fullname);

if ($checkpointid) {
    $checkpoint = checkpoints::get($checkpointid, (int)$course->id);
    $batch = batch::from_checkpoint($checkpoint);
    $title = get_string('checkpointchanges', 'local_rewind', s($checkpoint->name));
} else {
    // Only people who changed something here have a name on this page.
    if ($since <= 0 || ($userid && !isset(course_timeline::people((int)$course->id)[$userid]))) {
        redirect($back);
    }
    $batch = batch::from_period((int)$course->id, $since, $userid);
    $title = get_string('undoperiod', 'local_rewind', userdate($since));
    if ($userid) {
        $title .= ': ' . s(timeline::who($userid));
    }
}
$PAGE->set_title(html_entity_decode($title, ENT_QUOTES));

if (data_submitted()) {
    require_sesskey();
    require_capability('local/rewind:restorecourse', $context);
    require_capability('moodle/course:update', $context);
    $chosen = array_intersect_key(
        optional_param_array('expected', [], PARAM_ALPHANUM),
        array_flip(optional_param_array('activities', [], PARAM_INT))
    );
    $structure = optional_param('structure', '', PARAM_ALPHANUM);
    if (count($chosen) > batch::MAXDIRECT) {
        \local_rewind\task\undo::queue(
            ['courseid' => (int)$course->id] + $params,
            array_slice($chosen, 0, batch::MAXITEMS, true),
            $structure,
            optional_param('accepted', false, PARAM_BOOL)
        );
        redirect($back, get_string('queued', 'local_rewind'), null, \core\output\notification::NOTIFY_INFO);
    }
    $results = $batch->run($chosen, $structure, optional_param('accepted', false, PARAM_BOOL));
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title, 2);
    echo $OUTPUT->render_from_template('local_rewind/results', [
        'results' => $results, 'any' => (bool)$results, 'back' => $back->out(false),
        'done' => count(array_filter($results, fn(array $result): bool => $result['error'] === '')),
        'failed' => count(array_filter($results, fn(array $result): bool => $result['error'] !== '')),
    ]);
    echo $OUTPUT->footer();
    die;
}

$preview = $batch->preview();
$restorable = array_filter($preview['activities'], fn(array $item): bool => !$item['reason']);
echo $OUTPUT->header();
echo $OUTPUT->heading($title, 2);
echo $OUTPUT->render_from_template('local_rewind/batch', [
    'action' => $url->out_omit_querystring(),
    'params' => array_map(
        fn(string $name, $value): array => ['name' => $name, 'value' => $value],
        array_keys($params),
        $params
    ),
    'courseid' => $course->id,
    'sesskey' => sesskey(),
    'back' => $back->out(false),
    'activities' => array_map(fn(array $item): array => $item + [
        'selectable' => $mayrestore && !$item['reason'],
        'why' => $item['reason'] ? get_string('left_' . $item['reason'], 'local_rewind') : '',
    ], $preview['activities']),
    'any' => $preview['activities'] || $preview['structure'],
    'structure' => $preview['structure'],
    'more' => $preview['more'],
    'max' => batch::MAXITEMS,
    'anyeffects' => (bool)array_filter(array_column($restorable, 'effects')),
    'mayrestore' => $mayrestore && ($restorable || $preview['structure']),
]);
echo $OUTPUT->footer();
