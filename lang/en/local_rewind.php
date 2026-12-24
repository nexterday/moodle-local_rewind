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

$string['accept'] = 'I know what this does to students right now.';
$string['allversions'] = 'All versions';
$string['changedsince'] = 'Somebody changed this activity after you opened this page. Nothing was restored. Check the comparison again.';
$string['changescount'] = 'changes: {$a}';
$string['checked'] = 'Checked: {$a}. None were changed by this.';
$string['checked_attempts'] = 'attempts: {$a}';
$string['checked_completion'] = 'completion records: {$a}';
$string['checked_grades'] = 'grades: {$a}';
$string['checked_submissions'] = 'submissions: {$a}';
$string['checkedcounted'] = 'Very large lists were counted, not compared one by one.';
$string['checkedgroups'] = 'Student work was checked and not changed.';
$string['checkednothing'] = 'There is no student work here yet.';
$string['compare'] = 'Compare';
$string['comparetwo'] = 'Compare two versions';
$string['comparewith'] = 'Compare with';
$string['different'] = '(different)';
$string['effect_attemptsend'] = 'The closing time would be in the past. Attempts that are open now would end.';
$string['effect_attemptstime'] = 'The time left in attempts that are open now would change.';
$string['effect_hides'] = 'Students would no longer see this activity.';
$string['effect_regrade'] = 'Moodle would calculate the quiz grades again.';
$string['empty'] = '(empty)';
$string['enabled'] = 'Use Rewind';
$string['enabled_desc'] = 'If this is off, no versions are recorded and nothing can be restored. Versions recorded so far stay.';
$string['erase'] = 'Erase for good';
$string['eraseconfirm'] = 'Erase the version from {$a} for good? The activity itself does not change. Other versions can still hold the same text.';
$string['eraseconfirmearlier'] = 'Erase the version from {$a} and all earlier ones for good? The activity itself does not change.';
$string['erased'] = 'Versions erased: {$a}';
$string['eraseearlier'] = 'Erase this and all earlier versions for good';
$string['erasethis'] = 'Erase this version for good';
$string['eventactivityrestored'] = 'Activity restored';
$string['eventversionerased'] = 'Version erased';
$string['excluded'] = 'Activity types to leave out';
$string['excluded_desc'] = 'No versions are recorded for these activity types.';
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
$string['field_introformat'] = 'Text format';
$string['field_name'] = 'Name';
$string['field_password'] = 'Password';
$string['field_review'] = 'Review options';
$string['field_structure'] = 'Questions and maximum grade';
$string['field_tags'] = 'Tags';
$string['field_timeclose'] = 'Close the quiz';
$string['field_timelimit'] = 'Time limit';
$string['field_timeopen'] = 'Open the quiz';
$string['field_visible'] = 'Availability on the course page';
$string['file'] = 'File {$a}';
$string['filemissing'] = 'not there';
$string['fileother'] = 'there, with other content';
$string['filethere'] = 'there';
$string['formatting'] = 'only the formatting differs';
$string['formnotice'] = 'Students have already worked here (submissions or attempts: {$a}). A change can affect them.';
$string['formnoticegroups'] = 'Students have already worked here. A change can affect them.';
$string['formnoticeundo'] = 'After saving, you can undo it under "History".';
$string['history'] = 'History';
$string['historyof'] = 'History of {$a}';
$string['keepall'] = 'Keep every version (days)';
$string['keepall_desc'] = 'Within this time every saved version stays.';
$string['keepdaily'] = 'Keep one version a day (days)';
$string['keepdaily_desc'] = 'After that, the last version of each day stays until it reaches this age. The newest version and the versions of checkpoints always stay.';
$string['kept_completion'] = 'Students already have completion data. Moodle would delete it if the rules changed.';
$string['kept_hasgrades'] = 'There are grades already. Changing this would change what they mean.';
$string['kept_inuse'] = 'It was switched on after this version was saved and students may have used it. Switching it off would hide their work.';
$string['kept_locked'] = 'Moodle does not allow this to change any more.';
$string['kept_missing'] = 'What it pointed to has been deleted.';
$string['kept_secret'] = 'Rewind does not keep passwords and keys. The present one stays.';
$string['kept_structure'] = 'Questions, marks and the maximum grade are not restored in this version of Rewind.';
$string['kept_unknown'] = 'This setting did not exist when the version was saved.';
$string['keptheading'] = 'These stay as they are now';
$string['maxversions'] = 'Most versions of one activity';
$string['maxversions_desc'] = 'The oldest versions are removed first.';
$string['mismatch'] = 'The activity could not be brought back exactly, so nothing was changed. Affected: {$a}';
$string['nochanges'] = 'The activity already matches this version.';
$string['nohistory'] = 'There are no saved versions yet.';
$string['notaccepted'] = 'This would affect students right now. Read the warnings, tick the box at the end and try again. Nothing was changed.';
$string['nothingchosen'] = 'Nothing was chosen, so nothing was changed.';
$string['notsupported'] = 'Rewind can show the history of this activity type, but cannot restore it.';
$string['now'] = 'Now';
$string['pluginname'] = 'Rewind';
$string['preview'] = 'How it looked';
$string['privacy:metadata:snapshot'] = 'Saved versions of activities.';
$string['privacy:metadata:snapshot:cmid'] = 'The activity that was saved.';
$string['privacy:metadata:snapshot:source'] = 'Whether the version was saved by an edit or a restore.';
$string['privacy:metadata:snapshot:timecreated'] = 'The time the version was saved.';
$string['privacy:metadata:snapshot:userid'] = 'The person who saved the version.';
$string['restore'] = 'Bring this back';
$string['restored'] = 'Restored. Settings changed: {$a}.';
$string['restorepromise'] = 'Student work stays as it is. You can undo this.';
$string['rewind:erase'] = 'Erase versions of an activity for good';
$string['rewind:restore'] = 'Restore earlier versions of an activity';
$string['rewind:view'] = 'See the history of an activity';
$string['savedundo'] = 'Saved. <a href="{$a}">See what changed or undo it</a>';
$string['slider'] = 'Move back in time';
$string['sliderposition'] = '{$a->title}. {$a->what}, changes: {$a->changes}';
$string['source_baseline'] = 'State before a change';
$string['source_edit'] = 'Saved';
$string['source_restore'] = 'Restored';
$string['source_structure'] = 'Questions changed';
$string['studentdata'] = 'Student work changed while this was restored, probably because somebody is working at the moment. To be safe, nothing was changed. Please try again.';
$string['switchedoff'] = 'Rewind is switched off for this activity type.';
$string['taskcleanup'] = 'Remove old versions';
$string['taskfirstrecording'] = 'Record a first version of existing activities';
$string['thisplace'] = 'Bring back this place';
$string['toolong'] = 'This text is too long to show the differences. It can still be brought back as a whole.';
$string['undorestore'] = 'Undo this restore';
$string['version'] = 'Version {$a}';
$string['versionword'] = 'Version';
$string['whatchanges'] = 'What is different';
$string['wrongorder'] = '"{$a->first}" would be later than "{$a->second}". Bring back both, or change one of them first. Nothing was changed.';
