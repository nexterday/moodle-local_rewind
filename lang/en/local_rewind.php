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
$string['activitytypes'] = 'Activity types';
$string['allactivities'] = 'All activities';
$string['alltime'] = 'All';
$string['allversions'] = 'All versions';
$string['batchdone'] = 'Restored: {$a}';
$string['batchfailed'] = 'Not restored: {$a}';
$string['batchintro'] = 'Each activity is restored on its own. If one fails, the others are not affected. Student work stays as it is.';
$string['batchkept'] = 'Settings that have to stay as they are: {$a}';
$string['batchmore'] = 'Only the first {$a} activities are shown. Restore them, then open this page again.';
$string['changedsince'] = 'Somebody changed this activity after you opened this page. Nothing was restored. Check the comparison again.';
$string['changes'] = 'Changed settings';
$string['changescount'] = 'changes: {$a}';
$string['changesincourse'] = 'Changes in this course';
$string['chapter'] = 'Chapter "{$a}"';
$string['checked'] = 'Checked: {$a}. None were changed by this.';
$string['checked_answers'] = 'answers: {$a}';
$string['checked_attempts'] = 'attempts: {$a}';
$string['checked_completion'] = 'completion records: {$a}';
$string['checked_grades'] = 'grades: {$a}';
$string['checked_posts'] = 'posts: {$a}';
$string['checked_submissions'] = 'submissions: {$a}';
$string['checkedcounted'] = 'Very large lists were counted, not compared one by one.';
$string['checkedgroups'] = 'Student work was checked and not changed.';
$string['checkednothing'] = 'There is no student work here yet.';
$string['checkpointchanges'] = 'Changes since the checkpoint "{$a}"';
$string['checkpointcompare'] = 'What has changed since then?';
$string['checkpointcreate'] = 'Create checkpoint';
$string['checkpointcreated'] = 'The checkpoint was created.';
$string['checkpointdeleted'] = 'The checkpoint was deleted. Its versions stay in the history.';
$string['checkpointname'] = 'Name of the checkpoint';
$string['checkpointnoname'] = 'Please enter a name.';
$string['checkpoints'] = 'Checkpoints';
$string['checkpointsintro'] = 'A checkpoint keeps the present state of the course under a name, for example before an exam or a new semester.';
$string['checkpointtoomany'] = 'A course can have {$a} checkpoints. Delete one first.';
$string['compare'] = 'Compare';
$string['comparetwo'] = 'Compare two versions';
$string['comparewith'] = 'Compare with';
$string['coursehistory'] = 'Course history';
$string['coursestructure'] = 'Sections and order of activities';
$string['coursestructurenote'] = 'New activities stay, deleted ones do not come back. Moodle hides or shows activities together with their section.';
$string['deletedactivities'] = 'Deleted activities are in the';
$string['details'] = 'Details';
$string['different'] = '(different)';
$string['effect_attemptsend'] = 'The closing time would be in the past. Attempts that are open now would end.';
$string['effect_attemptstime'] = 'The time left in attempts that are open now would change.';
$string['effect_hides'] = 'Students would no longer see this activity.';
$string['effect_names'] = 'Students would see who has chosen what.';
$string['effect_regrade'] = 'Moodle would calculate the quiz grades again.';
$string['effect_subscribes'] = 'Moodle would subscribe the participants, and they would get messages from this forum.';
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
$string['eventcheckpointcreated'] = 'Checkpoint created';
$string['eventcheckpointdeleted'] = 'Checkpoint deleted';
$string['eventcourserestored'] = 'Course sections restored';
$string['eventversionerased'] = 'Version erased';
$string['everybody'] = 'Everybody';
$string['excluded'] = 'Activity types to leave out';
$string['excluded_desc'] = 'No versions are recorded for these activity types.';
$string['failures'] = 'Versions that could not be recorded: {$a}.';
$string['field_activity'] = 'Activity instructions';
$string['field_allowsubmissionsfromdate'] = 'Allow submissions from';
$string['field_attempts'] = 'Attempts allowed';
$string['field_availability'] = 'Restrict access';
$string['field_chapters'] = 'List of chapters';
$string['field_completion'] = 'Completion tracking';
$string['field_content'] = 'Page content';
$string['field_cutoffdate'] = 'Cut-off date';
$string['field_displayoptions'] = 'Details of the display';
$string['field_duedate'] = 'Due date';
$string['field_emptyfolders'] = 'Empty folders';
$string['field_feedback'] = 'Overall feedback';
$string['field_grade'] = 'Maximum grade';
$string['field_gradecat'] = 'Grade category';
$string['field_grademethod'] = 'Grading method';
$string['field_gradepass'] = 'Grade to pass';
$string['field_groupmode'] = 'Group mode';
$string['field_idnumber'] = 'ID number';
$string['field_intro'] = 'Description';
$string['field_introformat'] = 'Text format';
$string['field_mainfile'] = 'Files';
$string['field_name'] = 'Name';
$string['field_options'] = 'Options';
$string['field_parameters'] = 'URL variables';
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
$string['filesize'] = 'Size of files that only Rewind still keeps';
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
$string['kept_hasanswers'] = 'Students have already chosen. An option they chose never disappears, and deleted options cannot return to their old place.';
$string['kept_hasgrades'] = 'There are grades already. Changing this would change what they mean.';
$string['kept_hasposts'] = 'There are discussions already, or the type does not allow it.';
$string['kept_inuse'] = 'It was switched on after this version was saved and students may have used it. Switching it off would hide their work.';
$string['kept_locked'] = 'Moodle does not allow you to change this here.';
$string['kept_missing'] = 'What it pointed to has been deleted.';
$string['kept_questiongone'] = 'A question of that time no longer exists.';
$string['kept_questiontype'] = 'The type of a question of that time is not installed on this site.';
$string['kept_questionuse'] = 'You may not use one of the questions of that time.';
$string['kept_secret'] = 'Rewind does not keep passwords and keys. The present one stays.';
$string['kept_structure'] = 'Students have begun attempts, so Moodle does not allow the questions, marks and the maximum grade to change.';
$string['kept_unknown'] = 'This setting did not exist when the version was saved.';
$string['keptheading'] = 'These stay as they are now';
$string['largestcourses'] = 'Courses with the most versions';
$string['lastfailure'] = 'Last one: {$a->time}, {$a->what} ({$a->error}).';
$string['left_created'] = 'Left out: there is no version from before. It was probably created in this time.';
$string['left_noright'] = 'Left out: you may not restore this activity.';
$string['left_onlykept'] = 'Left out: all differences have to stay as they are.';
$string['left_otherperson'] = 'Left out: somebody else has changed this later.';
$string['left_watchonly'] = 'Left out: Rewind can only show the history of this activity type.';
$string['maxsize'] = 'Most space for all versions (MB)';
$string['maxsize_desc'] = 'If all versions together are larger, the oldest ones are removed every night. The newest version of each activity and the versions of checkpoints always stay. 0 means no limit.';
$string['maxversions'] = 'Most versions of one activity';
$string['maxversions_desc'] = 'The oldest versions are removed first.';
$string['messageprovider:undone'] = 'Result of an undo in the background';
$string['mismatch'] = 'The activity could not be brought back exactly, so nothing was changed. Affected: {$a}';
$string['nochanges'] = 'The activity already matches this version.';
$string['nochangesincourse'] = 'Nothing was changed in this time.';
$string['nodifference'] = 'There is nothing to bring back.';
$string['nohistory'] = 'There are no saved versions yet.';
$string['norightanymore'] = 'Nothing was changed, because you no longer have the right to do this.';
$string['notaccepted'] = 'This would affect students right now. Read the warnings, tick the box at the end and try again. Nothing was changed.';
$string['nothingchosen'] = 'Nothing was chosen, so nothing was changed.';
$string['notsupported'] = 'Rewind can show the history of this activity type, but cannot restore it.';
$string['now'] = 'Now';
$string['numberactivities'] = 'Activities with versions';
$string['numbercourseversions'] = 'Versions of course sections';
$string['numberversions'] = 'Versions';
$string['overview'] = 'Rewind: overview';
$string['period'] = 'Last';
$string['person'] = 'Person';
$string['pluginname'] = 'Rewind';
$string['preview'] = 'How it looked';
$string['privacy:metadata:checkpoint'] = 'Names given to a state of a course or activity';
$string['privacy:metadata:checkpoint:name'] = 'The name';
$string['privacy:metadata:checkpoint:userid'] = 'Who gave the name';
$string['privacy:metadata:course'] = 'Versions of the sections of a course';
$string['privacy:metadata:course:courseid'] = 'The course';
$string['privacy:metadata:snapshot'] = 'Saved versions of activities.';
$string['privacy:metadata:snapshot:cmid'] = 'The activity that was saved.';
$string['privacy:metadata:snapshot:source'] = 'Whether the version was saved by an edit or a restore.';
$string['privacy:metadata:snapshot:timecreated'] = 'The time the version was saved.';
$string['privacy:metadata:snapshot:userid'] = 'The person who saved the version.';
$string['queued'] = 'This may take a few minutes. You will get a notification with the result.';
$string['reportsource'] = 'Rewind versions';
$string['restore'] = 'Bring this back';
$string['restorechosen'] = 'Bring back what is ticked';
$string['restored'] = 'Restored. Settings changed: {$a}.';
$string['restorefailed'] = 'An unexpected error occurred. Nothing was changed here.';
$string['restorepromise'] = 'Student work stays as it is. You can undo this.';
$string['rewind:checkpoint'] = 'Create, rename and delete checkpoints';
$string['rewind:erase'] = 'Erase versions of an activity for good';
$string['rewind:restore'] = 'Restore earlier versions of an activity';
$string['rewind:restorecourse'] = 'Undo changes in a whole course';
$string['rewind:view'] = 'See the history of an activity';
$string['rewind:viewcourse'] = 'See the history of a course';
$string['rewind:viewreport'] = 'See the storage overview of Rewind';
$string['savedundo'] = 'Saved. <a href="{$a}">See what changed or undo it</a>';
$string['slider'] = 'Move back in time';
$string['sliderposition'] = '{$a->title}. {$a->what}, changes: {$a->changes}';
$string['source_baseline'] = 'State before a change';
$string['source_edit'] = 'Saved';
$string['source_restore'] = 'Restored';
$string['source_structure'] = 'Content changed';
$string['structuregrade'] = 'Maximum grade: {$a}';
$string['structurerandom'] = 'Random question';
$string['structurerequires'] = 'needs the question before';
$string['structuresection'] = 'Section: {$a}';
$string['structureshuffle'] = '(questions in random order)';
$string['structureslot'] = '{$a->number}. {$a->name}, page {$a->page}, marks: {$a->mark}';
$string['structureversion'] = 'version {$a}';
$string['studentdata'] = 'Student work changed while this was restored, probably because somebody is working at the moment. To be safe, nothing was changed. Please try again.';
$string['support'] = 'What Rewind does';
$string['supportfull'] = 'History and undo';
$string['supporthistory'] = 'History of the common settings';
$string['supportoff'] = 'Nothing, switched off';
$string['switchedoff'] = 'Rewind is switched off for this activity type.';
$string['taskcleanup'] = 'Remove old versions';
$string['taskfirstrecording'] = 'Record a first version of existing activities';
$string['taskundo'] = 'Undo of many changes';
$string['textsize'] = 'Size of texts and settings';
$string['thisplace'] = 'Bring back this place';
$string['toolong'] = 'This text is too long to show the differences. It can still be brought back as a whole.';
$string['undoall'] = 'Undo these changes';
$string['undonesubject'] = 'Rewind has finished in {$a}';
$string['undoperiod'] = 'Changes since {$a}';
$string['undorestore'] = 'Undo this restore';
$string['unnamedsection'] = 'Section {$a}';
$string['version'] = 'Version {$a}';
$string['versionword'] = 'Version';
$string['waiting'] = 'Activities without a version yet: {$a}. A task records them a few at a time.';
$string['whatchanges'] = 'What is different';
$string['whathappened'] = 'What happened';
$string['wrongorder'] = '"{$a->first}" would be later than "{$a->second}". Bring back both, or change one of them first. Nothing was changed.';
