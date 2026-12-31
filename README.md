# Rewind

**Undo for Moodle.**

[![Moodle Plugin CI](https://github.com/nexterday/moodle-local_rewind/actions/workflows/ci.yml/badge.svg)](https://github.com/nexterday/moodle-local_rewind/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_rewind?include_prereleases)](https://github.com/nexterday/moodle-local_rewind/releases)
[![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)](version.php)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%20or%20later-blue)](LICENSE)

Rewind keeps the history of activities in Moodle. A teacher who has made a mistake sees what the activity looked like before,
who changed it, and brings the good version back in place. Submissions, attempts and grades of students stay where they are.

It uses no AI and no outside service.

> **Status: pre-release.** The automated tests pass on Moodle 4.5 and 5.3, but no school or university has used it for a term yet.
> Try it on a test site first, and keep your normal backups. Rewind does not replace them.

![History of a page: a slider, the changed words and the earlier text](docs/images/history.png)

## What it does

| Situation | With Rewind |
|---|---|
| "I just saved the wrong thing." | The message after saving links to what changed and to the undo. |
| "It was different last week." | A slider moves through all versions. Changed words are marked, and the old text and pictures are shown. |
| "I only want that one paragraph back." | Single settings, and single places in long texts, can be brought back. |
| "Will this break anything for my students?" | Effects on students are named before the restore and need a tick. What cannot go back safely stays, with the reason. |
| "Somebody changed the quiz questions." | Without attempts, questions, order, pages and marks come back. With attempts they are shown for reference only. |
| "The exam course has to look like on Monday." | A checkpoint gives the state of an activity or a course a name. Later, everything that differs is listed and can be undone. |
| "A colleague edited twenty activities by mistake." | The course history undoes the changes of one person since a time. Newer work of others is left out and named. |

A restore is checked before it becomes final. If the result is not exactly what was announced, or if student data has changed,
nothing is changed at all. A restore can be undone too.

<details>
<summary>More screenshots</summary>

**An assignment with submissions**

![Assignment](docs/images/essay.png)

**Quiz questions in plain words**

![Quiz questions](docs/images/questions.png)

**Course history**

![Course history](docs/images/course.png)

**Changes since a checkpoint**

![Changes since a checkpoint](docs/images/undo.png)

**The notice in the settings form**

![Notice in the form](docs/images/form.png)

**Dark mode**

![Dark mode](docs/images/dark.png)

</details>

## Activity types

| Rewind can | Types |
|---|---|
| Show the history and undo | Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, URL |
| Show the history of name, description and common settings only | All others |
| Show the history and undo, for the course | Names, descriptions, visibility and order of sections, place of activities |

Other plugins can add support for their own type with the hook `\local_rewind\hook\register_adapters`. The classes in
`classes/local/adapter` are examples.

## Limits worth knowing first

* The history starts with the installation. There are no versions from before.
* Deleted activities are a matter for the recycle bin of Moodle. The course history links to it.
* Messages already sent and things already seen cannot be taken back.
* Passwords and keys are never stored, so they are not restored either.
* Versions are not part of course backups.

The full list is under [limits](docs/limitations.md).

## Requirements

* Moodle 4.5 to 5.3
* PHP 8.1 or later, as required by the Moodle version
* PostgreSQL, MariaDB or MySQL. The tests run on PostgreSQL and MariaDB.

## Installation

1. Download `local_rewind-v<version>.zip` from the [releases](https://github.com/nexterday/moodle-local_rewind/releases). The
   file next to it with the ending `.sha256` holds the checksum.
2. Upload the ZIP under *Site administration > Plugins > Install plugins*, or unpack it to `local/rewind`
   (Moodle 5.1 and later: `public/local/rewind`) and open *Site administration > Notifications*.

Rewind works without any settings. A background task then records a first version of the existing activities.
See the [guide for administrators](docs/administrators.md) for storage and age limits.

## Permissions

| Capability | Default roles | Allows |
|---|---|---|
| `local/rewind:view` | Teacher, manager | History, comparison and preview of an activity |
| `local/rewind:restore` | Teacher, manager | Bring back versions, together with `moodle/course:manageactivities` |
| `local/rewind:checkpoint` | Teacher, manager | Create, rename and delete checkpoints |
| `local/rewind:viewcourse` | Teacher, manager | Course history |
| `local/rewind:restorecourse` | Teacher, manager | Undo changes in a course, together with `moodle/course:update` |
| `local/rewind:erase` | Manager | Erase versions for good |
| `local/rewind:viewreport` | Manager | Storage overview |

"Teacher" is the role with editing rights. Settings that a person may not change in Moodle stay as they are when that person
restores a version.

## Speed and storage

Measured with Moodle 5.3 and PostgreSQL on one laptop, with the database in memory:

| Task | Time |
|---|---|
| Recording a version, added to each save | about 6 ms |
| History page with 201 versions | about 0.2 seconds |
| Course history with 500 activities | about 0.2 seconds |
| Comparing 250 changed activities with a checkpoint | about 2.3 seconds |

Other servers will give other numbers. Files that did not change take no extra space.

## Privacy

Rewind stores who saved, restored or named a version, and when. It does not store data of students. The names are part of the
privacy export. When the data of a person is deleted, versions stay as course content without the name.

## Quality

| What | How much (version 0.9.2) |
| --- | --- |
| Unit tests | 87 tests with 426 checks, on Moodle 4.5 with MariaDB, 5.0 and 5.3 with PostgreSQL |
| Browser tests | 11 scenarios with 202 steps in Chrome, on Moodle 4.5, 5.0 and 5.3 |
| Trial with student data | all ten activity types restored in two courses, submissions, attempts and grades unchanged |

Not tested: MySQL, and a site in daily use over a whole term. These numbers do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Documentation

* [Guide for teachers](docs/teachers.md)
* [Guide for administrators](docs/administrators.md)
* [Limits](docs/limitations.md)
* [Changelog](CHANGELOG.md) and [upgrade notes](UPGRADING.md)

## Help and contributions

See [SUPPORT.md](SUPPORT.md), [CONTRIBUTING.md](CONTRIBUTING.md) and, for security problems, [SECURITY.md](SECURITY.md).

## License

GNU General Public License v3 or later, see [LICENSE](LICENSE). Copyright 2026 [Nexterday](https://github.com/nexterday).

Use at your own risk.
