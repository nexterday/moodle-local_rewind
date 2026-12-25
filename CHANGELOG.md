# Changelog

## 0.9.2 - 2026-12-25
Faults found with a course of 69 activities and more than 600 versions.

- The history of a subsection opens on Moodle 5.3. Before, the page ended with an error
- The history of an activity no longer causes a script error in the browser. It came from the settings form, which Rewind asks for
  the names of settings and never shows
- The review option "Maximum marks" of a quiz has its name in the comparison. Before, the name was missing
- The links to the previous and the next activity no longer appear below the history and below the question before erasing
- Long names of checkpoints and activities wrap. Before, they ran out of the page
- Wide tables in "How it looked" scroll. Before, their words were torn apart
- The overview fits on a phone without scrolling sideways

## 0.9.1
Faults found with backups of real courses.

- Sections and the place of activities come back in courses with subsections. Before, this was refused and nothing changed
- A quiz with a question whose type is no longer installed: everything but the questions comes back. Before, the restore stopped
  with a technical message and nothing changed
- Files keep the note where they came from, without a warning in the log of the server, and files that have not changed are not
  replaced
- A deleted file that comes back belongs to the person who brought it back

## 0.9.0
First public version, a pre-release.

- History of an activity with a slider, the changed words, the earlier texts and pictures, and a comparison of any two versions
- Undo for Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area and URL: everything, single settings or
  single places in a text
- Quiz questions, their order, pages and marks come back as long as there are no attempts
- Check of student data before a restore becomes final, and a tick for effects on students
- Notice in the settings form when students have already worked in the activity
- Checkpoints for activities and courses
- Course history with filters, undo of a period or of one person, sections and the place of activities
- Overview for administrators, limits for age, number and space, command line, source for the report builder
- Erasing versions for good
- Hook and base class with which other plugins add their own activity type
- Passwords of quizzes that an earlier test version stored are removed during the upgrade, and so are the names of people who
  uploaded files

## 0.1.1
Test version, not published.

## 0.1.0
Test version, not published.
