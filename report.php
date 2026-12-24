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
 * Storage and state of Rewind for the administrator.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\statistics;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_rewind_report', '', null, '', ['pagelayout' => 'report']);
require_capability('local/rewind:viewreport', context_system::instance());

$totals = statistics::totals();
$failure = $totals['lastfailure'];
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('overview', 'local_rewind'));
echo $OUTPUT->render_from_template('local_rewind/report', [
    'off' => !\local_rewind\local\config::enabled(),
    'numbers' => [
        ['name' => get_string('numberversions', 'local_rewind'), 'value' => $totals['versions']],
        ['name' => get_string('numberactivities', 'local_rewind'), 'value' => $totals['activities']],
        ['name' => get_string('numbercourseversions', 'local_rewind'), 'value' => $totals['courseversions']],
        ['name' => get_string('checkpoints', 'local_rewind'), 'value' => $totals['checkpoints']],
        ['name' => get_string('textsize', 'local_rewind'), 'value' => display_size($totals['textsize'])],
        ['name' => get_string('filesize', 'local_rewind'), 'value' => display_size($totals['filesize'])],
    ],
    'waiting' => $totals['waiting'],
    'failures' => $totals['failures'],
    'lastfailure' => $failure ? get_string('lastfailure', 'local_rewind', [
        'time' => userdate($failure['time']), 'what' => $failure['what'], 'error' => $failure['error'],
    ]) : '',
    'courses' => array_map(fn(stdClass $course): array => [
        'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->courseid)]),
        'url' => (new moodle_url('/local/rewind/course.php', ['id' => $course->courseid]))->out(false),
        'versions' => $course->versions, 'activities' => $course->activities, 'size' => display_size($course->textsize),
    ], statistics::courses()),
    'types' => statistics::types(),
]);
echo $OUTPUT->footer();
