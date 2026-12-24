# Limits

## What Rewind does not have

* Versions from before the installation.
* Deleted activities. Use the recycle bin of the course.
* Course settings, blocks, the gradebook setup, groups, roles and enrolments.
* Overrides of dates for single people or groups, rubrics and marking guides, outcomes, and calendar entries made by hand.
* The settings of additional quiz rules such as Safe Exam Browser.
* The text of questions as such. A quiz goes back to the earlier version of a question, which Moodle keeps itself.
* Activity types without an adapter: only name, description and the settings common to all activities are recorded, and they
  cannot be restored.

## What cannot be undone

* Messages and notifications already sent, and things students have already seen.
* Work of students. Rewind neither changes nor restores it.

## What stays although it was different

The page names each of these before a restore:

* the maximum grade and the kind of grading once there are grades
* completion rules once there is completion data, because Moodle would delete it
* quiz questions, order and marks once there are attempts
* options of a choice that students have picked
* the type of a forum with discussions
* settings that point to a group, activity or grade category that no longer exists
* settings the person may not change
* passwords and keys. Rewind stores only a mark that shows whether they changed.

If the order of activities changes and a person may not move one of the activities concerned, all activities keep their place.

## Details

* Texts over 200 kB are marked as changed without showing the words.
* A checkpoint or a period restores up to 100 activities at once.
* In very large activities the data of students is checked by number, highest id and totals, not row by row. The page then says so.
* Versions keep the files, but not the names of the people who uploaded them. A file that was deleted and comes back
  belongs to the person who brought it back.
* If students are working at the same moment and data changes during a restore, nothing is restored and you are asked to try again.
* Versions are not part of course backups. A copied, imported or restored activity starts with a new history. The reason: a
  version may hold text that was removed on purpose.
* A deleted book chapter comes back with its number. A deleted option of a choice gets a new one.
* Changes that other plugins or scripts write directly to the database are noticed with the next save.

## Tests

The automated tests run on Moodle 4.5 to 5.3 with PostgreSQL and MariaDB. MySQL is supported by Moodle in the same way as MariaDB,
but is not part of the tests. No long-term experience on a busy site exists yet.
