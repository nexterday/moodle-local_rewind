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
 * Everything that was changed in a course.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\checkpoints;
use local_rewind\local\course_restorer;
use local_rewind\local\course_timeline;

require_once('../../config.php');

$course = get_course(required_param('id', PARAM_INT));
$hours = optional_param('hours', 168, PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/rewind:viewcourse', $context);

$url = new moodle_url('/local/rewind/course.php', ['id' => $course->id]);
$filtered = new moodle_url($url, ['hours' => $hours, 'userid' => $userid, 'cmid' => $cmid]);
$PAGE->set_url(new moodle_url($filtered, ['page' => $page]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursehistory', 'local_rewind'));
$PAGE->set_heading($course->fullname);

$periods = [1 => 1, 3 => 3, 24 => 24, 72 => 72, 168 => 168, 720 => 720, 2160 => 2160, 0 => 0];
$hours = $periods[$hours] ?? 168;
$since = $hours ? time() - $hours * HOURSECS : 0;
$timeline = new course_timeline((int)$course->id, $since, $userid, $cmid);
$people = course_timeline::people((int)$course->id);
$modinfo = get_fast_modinfo($course);
$options = fn(array $values, int $chosen): array => array_map(
    fn($value, $name): array => ['value' => $value, 'name' => $name, 'chosen' => (int)$value === $chosen],
    array_keys($values),
    $values
);
$activities = [];
foreach (checkpoints::visible_activities((int)$course->id) as $id) {
    $activities[$id] = html_entity_decode($modinfo->cms[$id]->get_formatted_name(), ENT_QUOTES);
}
$entries = $timeline->page($page);
$mayrestore = has_all_capabilities(['local/rewind:restorecourse', 'moodle/course:update'], $context);
$maycheckpoint = has_capability('local/rewind:checkpoint', $context);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursehistory', 'local_rewind'), 2);
echo $OUTPUT->render_from_template('local_rewind/course', [
    'courseid' => $course->id,
    'url' => $url->out_omit_querystring(),
    'sesskey' => sesskey(),
    'periods' => $options(array_map(
        fn(int $value): string => $value ? format_time($value * HOURSECS) : get_string('alltime', 'local_rewind'),
        $periods
    ), $hours),
    'people' => $options([0 => get_string('everybody', 'local_rewind')] + $people, $userid),
    'activities' => $options([0 => get_string('allactivities', 'local_rewind')] + $activities, $cmid),
    'entries' => $entries,
    'any' => (bool)$entries,
    'undourl' => $mayrestore && $entries && $since && !$cmid ? (new moodle_url(
        '/local/rewind/batch.php',
        ['courseid' => $course->id, 'since' => $since, 'userid' => $userid]
    ))->out(false) : '',
    'maycheckpoint' => $maycheckpoint,
    'checkpointurl' => (new moodle_url('/local/rewind/checkpoint.php'))->out(false),
    'binurl' => class_exists('\tool_recyclebin\course_bin') && \tool_recyclebin\course_bin::is_enabled()
        && has_capability('tool/recyclebin:viewitems', $context)
        ? (new moodle_url('/admin/tool/recyclebin/index.php', ['contextid' => $context->id]))->out(false) : '',
    'maxname' => checkpoints::MAXNAME,
    'checkpoints' => array_values(array_map(fn(stdClass $checkpoint): array => [
        'id' => $checkpoint->id,
        'name' => $checkpoint->name,
        'time' => userdate($checkpoint->timecreated),
        'url' => (new moodle_url(
            '/local/rewind/batch.php',
            ['courseid' => $course->id, 'checkpoint' => $checkpoint->id]
        ))->out(false),
    ], checkpoints::all((int)$course->id, 0))),
]);
echo $OUTPUT->paging_bar($timeline->count(), $page, course_timeline::PAGESIZE, $filtered);
echo $OUTPUT->footer();
