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
 * English strings.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['changedsince'] = 'Somebody changed this activity after you opened this page. Nothing was restored. Check the comparison again.';
$string['compare'] = 'Compare and restore';
$string['empty'] = '(empty)';
$string['eventactivityrestored'] = 'Activity restored';
$string['field_activity'] = 'Activity instructions';
$string['field_allowsubmissionsfromdate'] = 'Allow submissions from';
$string['field_attempts'] = 'Attempts allowed';
$string['field_availability'] = 'Restrict access';
$string['field_completion'] = 'Completion tracking';
$string['field_content'] = 'Page content';
$string['field_cutoffdate'] = 'Cut-off date';
$string['field_duedate'] = 'Due date';
$string['field_feedback'] = 'Overall feedback';
$string['field_grade'] = 'Maximum grade';
$string['field_gradecat'] = 'Grade category';
$string['field_grademethod'] = 'Grading method';
$string['field_gradepass'] = 'Grade to pass';
$string['field_groupmode'] = 'Group mode';
$string['field_idnumber'] = 'ID number';
$string['field_intro'] = 'Description';
$string['field_name'] = 'Name';
$string['field_password'] = 'Password';
$string['field_structure'] = 'Questions and maximum grade';
$string['field_tags'] = 'Tags';
$string['field_timeclose'] = 'Close the quiz';
$string['field_timelimit'] = 'Time limit';
$string['field_timeopen'] = 'Open the quiz';
$string['field_visible'] = 'Availability on the course page';
$string['file'] = 'File {$a}';
$string['history'] = 'History';
$string['kept_completion'] = 'Students already have completion data. Moodle would delete it if the rules changed.';
$string['kept_hasgrades'] = 'There are grades already. Changing this would change what they mean.';
$string['kept_inuse'] = 'It was switched on after this version was saved and students may have used it. Switching it off would hide their work.';
$string['kept_locked'] = 'Moodle does not allow this to change any more.';
$string['kept_missing'] = 'What it pointed to has been deleted.';
$string['kept_structure'] = 'Questions, marks and the maximum grade are not restored in this version of Rewind.';
$string['kept_unknown'] = 'This setting did not exist when the version was saved.';
$string['keptheading'] = 'These stay as they are now';
$string['mismatch'] = 'The activity could not be brought back exactly, so nothing was changed. Affected: {$a}';
$string['nochanges'] = 'The activity already matches this version.';
$string['nohistory'] = 'There are no saved versions yet.';
$string['now'] = 'Now';
$string['pluginname'] = 'Rewind';
$string['privacy:metadata:snapshot'] = 'Saved versions of activities.';
$string['privacy:metadata:snapshot:cmid'] = 'The activity that was saved.';
$string['privacy:metadata:snapshot:source'] = 'Whether the version was saved by an edit or a restore.';
$string['privacy:metadata:snapshot:timecreated'] = 'The time the version was saved.';
$string['privacy:metadata:snapshot:userid'] = 'The person who saved the version.';
$string['restore'] = 'Restore this version';
$string['restored'] = 'Restored. Settings changed: {$a}. Student work was not touched.';
$string['rewind:restore'] = 'Restore earlier versions of an activity';
$string['rewind:view'] = 'See the history of an activity';
$string['savedundo'] = 'Saved. <a href="{$a}">See what changed or undo it</a>';
$string['setting'] = 'Setting';
$string['source_baseline'] = 'State before a change';
$string['source_edit'] = 'Saved';
$string['source_restore'] = 'Restored';
$string['then'] = 'After restoring';
$string['version'] = 'Version {$a}';
$string['versionof'] = 'Version from {$a}';
