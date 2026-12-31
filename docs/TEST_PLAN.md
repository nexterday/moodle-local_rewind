# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

Moodle 4.5 to 5.3 with cron. Install the plugin **before** the test data is made, so that every version is recorded, and run cron
once.

| Test data | |
|---|---|
| Course "History & Politics" | an editing teacher, a second teacher, a non-editing teacher, 20 students |
| One activity of each type | Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, URL |
| Student work | 5 submissions with grades, 5 finished quiz attempts, 10 answers in the choice, one discussion |
| Page "Week 1" | text of about 500 words, a picture, a link, a table |
| A workshop | for a type that Rewind only records |

## Automatic tests

| What | Command from the Moodle root |
|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_rewind_testsuite` |
| One adapter | `vendor/bin/phpunit --filter quiz` |
| Browser tests | `vendor/bin/behat --config <behat.yml of the site> --tags @local_rewind` |

## Short round

- [ ] TP-01 Change one sentence of "Week 1" and save. The message after saving links to the change.
- [ ] TP-02 Open **History**. Two versions, the changed words are marked.
- [ ] TP-03 **Bring this back**, confirm. The old sentence is on the page.
- [ ] TP-04 **Undo this restore**. The new sentence is back.
- [ ] TP-05 Delete the picture in the text and save. The history shows the picture, and restoring brings the file back.
- [ ] TP-06 Change the due date of the assignment. The restore names the effect on students and waits for the tick.
- [ ] TP-07 Create the checkpoint "Before the exam", change three activities, choose **What has changed since then?** Exactly these
  three are listed.
- [ ] TP-08 **Undo these changes**. All three are as they were.
- [ ] TP-09 The submissions, attempts, answers and grades of the students are the same as before TP-06.
- [ ] TP-10 As a student, open the address of the history. No access.

## Single activities

- [ ] TP-20 Each of the ten types: change the name, the description and one own setting, restore, compare with the settings form.
- [ ] TP-21 Quiz without attempts: remove a question, change the order and the marks. All of it comes back.
- [ ] TP-22 Quiz with attempts: questions are shown for reference and cannot be ticked. The time limit can.
- [ ] TP-23 Choice: remove an option that nobody picked, restore. Its answers and those of the others stay.
- [ ] TP-24 Assignment with grades: change the maximum grade. The page says why it stays.
- [ ] TP-25 Book: delete a chapter, restore. The chapter has its old number, and links to it work.
- [ ] TP-26 Set a password in a quiz, change it, open the history. It says that the password changed and shows neither of them.
- [ ] TP-27 Restore only one of two changed places in the text of the page.
- [ ] TP-28 The workshop shows the history of its name and description, without a button to restore.

## Course

- [ ] TP-30 Move two activities, hide a section, rename another one. **Course history** lists the three changes and undoes them.
- [ ] TP-31 The second teacher edits four activities, the first one then edits one of them. Undo the changes of the second teacher since
  this morning: three come back, the fourth is named and left out.
- [ ] TP-32 Copy the course. The copy starts with an empty history.
- [ ] TP-33 Delete an activity. The course history links to the recycle bin.

## Roles

- [ ] TP-40 The non-editing teacher sees no link to the history and gets no access by address.
- [ ] TP-41 Take `moodle/course:manageactivities` from the second teacher. History yes, restore no.
- [ ] TP-42 A teacher of another course opens the history with a changed number in the address. No access.
- [ ] TP-43 As a manager, erase a version. It is gone from the history, and the activity has not changed.

## Failures

- [ ] TP-50 Open the restore page, let a student submit, then confirm. Nothing is restored, and the page asks to try again.
- [ ] TP-51 Open the same restore in two windows and confirm both. The second one says that the state has changed.
- [ ] TP-52 Log out in another window, then confirm. Login page, nothing changed.

## Real test

1. A real course with 100 activities or more, restored from a backup with users, and 500 students.
2. Two teachers work for an hour: texts, dates, order, quiz settings, files.
3. Set a checkpoint in between, then undo everything since the checkpoint.
4. Compare the course with a backup made at the checkpoint, and count submissions, attempts and grades before and after.
5. Pass: no difference in the course except for what the page announced, no difference in student data, no page over 3 seconds.

## Figures

| Version | What | Value |
|---|---|---|
| 0.9.2 | ten types restored in two courses, one of them with submissions and attempts, Moodle 5.3, PostgreSQL | 6 to 600 ms each, student data unchanged |

More figures are in the [guide for administrators](administrators.md#speed-and-storage).

## Tracing a problem

- No new version after saving: did the change come from a script that writes to the database? It appears with the next save.
- "Nothing was changed": the check after the restore found a difference. Turn on developer debugging and repeat it: the message names the
  setting.
- First versions are missing: look at the ad hoc task `first_recording`.
- Useful for a report: activity type, settings before and after, whether student data exists, database.
