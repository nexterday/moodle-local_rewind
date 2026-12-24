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
 * Event observers.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Not internal: the observers run after the transaction that saved the activity.
$observers = [
    [
        'eventname' => '\core\event\course_module_created',
        'callback' => '\local_rewind\observer::saved',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_module_updated',
        'callback' => '\local_rewind\observer::saved',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_rewind\observer::deleted',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_content_deleted',
        'callback' => '\local_rewind\observer::course_emptied',
        'internal' => false,
    ],
];

$quizevents = [
    'quiz_grade_updated', 'quiz_repaginated', 'section_break_created', 'section_break_deleted', 'section_shuffle_updated',
    'section_title_updated', 'slot_created', 'slot_deleted', 'slot_displaynumber_updated', 'slot_mark_updated', 'slot_moved',
    'slot_requireprevious_updated', 'slot_version_updated', 'slot_filtercondition_updated', 'slot_grade_item_updated',
    'quiz_grade_item_created', 'quiz_grade_item_updated', 'quiz_grade_item_deleted', 'quiz_grade_items_reordered',
];
foreach ($quizevents as $name) {
    $observers[] = [
        'eventname' => "\\mod_quiz\\event\\$name",
        'callback' => '\local_rewind\observer::structure',
        'internal' => false,
    ];
}
$contentevents = [
    '\mod_book\event\chapter_created', '\mod_book\event\chapter_updated', '\mod_book\event\chapter_deleted',
    '\mod_folder\event\folder_updated',
];
foreach ($contentevents as $name) {
    $observers[] = ['eventname' => $name, 'callback' => '\local_rewind\observer::structure', 'internal' => false];
}
foreach (['course_section_created', 'course_section_updated', 'course_section_deleted', 'course_module_deleted'] as $name) {
    $observers[] = [
        'eventname' => "\\core\\event\\$name",
        'callback' => '\local_rewind\observer::sections',
        'internal' => false,
    ];
}
foreach (['question_created', 'question_updated'] as $name) {
    $observers[] = [
        'eventname' => "\\core\\event\\$name",
        'callback' => '\local_rewind\observer::question',
        'internal' => false,
    ];
}
