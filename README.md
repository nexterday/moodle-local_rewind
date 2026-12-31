# Rewind

Keeps the earlier versions of Moodle activities, and brings one back in the same place.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="A task with 212 essays of students says by mistake that a river flows south. A backup makes a second copy that says north, but it has no essays. With this plugin, the same task says north again and keeps its 212 essays."></picture>

Moodle records what students do, but not how an activity changes. When a teacher overwrites a text or a setting, the earlier state is lost.
With Rewind, teachers open **History** in the menu of the activity, see what was different, and bring it back. The work of students stays
attached.

**This is a pre-release.** Please read [what was tested](#evidence) first.

## What happens when ...

Five cases. The numbered boxes are the versions of a page. Names and numbers are examples.

### ... a teacher saves something wrong?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-1-dark.svg"><img src="docs/images/scene-1-light.svg" width="100%" alt="Three steps. A teacher saves the sentence: the Nile flows south. The history shows the changed word: south is struck out, north was there before. The teacher brings version 1 back, and the page says north again. The history now has three versions."></picture>

**Teacher:** opens *History* and chooses *Bring this back*. It also works for a single setting or one place in a long text.
[Guide](docs/teachers.md#bring-something-back)

### ... students have already handed in their work?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-2-dark.svg"><img src="docs/images/scene-2-light.svg" width="100%" alt="Three steps. An assignment already has work of students. The page says what comes back, the text and the due date, and what stays, the maximum grade. The teacher agrees that students notice the new due date. After the restore the message says: 212 submissions and 180 grades, none changed."></picture>

**Teacher:** reads what stays as it is, and agrees if students will notice. **Students:** nothing to do.
[What stays](docs/limitations.md#what-stays-although-it-was-different)

### ... a colleague changed many things by mistake?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-3-dark.svg"><img src="docs/images/scene-3-light.svg" width="100%" alt="Three steps. Ben has changed a page, a quiz, a forum and an essay in the wrong course. Anna has changed the essay after him. The preview says that three activities come back and the essay is left out. After the confirmation the three are as before, and the work of Anna is still there."></picture>

**Teacher:** opens *Course history*, chooses person and time, and confirms *Undo these changes*. [Guide](docs/teachers.md#course-history)

### ... bringing it back was the mistake?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-4-dark.svg"><img src="docs/images/scene-4-light.svg" width="100%" alt="Three steps. A teacher brought back version 1 with 3 exercises. Then it turns out that version 2 with 5 exercises was right. The teacher selects Undo this restore, and the page has 5 exercises again, as version 4."></picture>

**Teacher:** chooses *Undo this restore*. A restore is one more version, so it can be reversed as well.

### ... something must not stay in the history?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-5-dark.svg"><img src="docs/images/scene-5-light.svg" width="100%" alt="Three steps. A page shows the phone number of a student by mistake. The teacher removes it, but version 1 still holds it. A manager erases version 1 for good, and only the corrected version stays."></picture>

**Teacher:** corrects the page and tells a manager. **Manager:** erases the version. Course backups and server logs can still hold the text.
[Guide](docs/administrators.md#erasing-a-version)

## What it cannot do

- **It does not know the past.** The history begins at installation.
- **Deleted activities do not come back.** Moodle's recycle bin keeps those.
- **Quiz questions stay once a quiz has attempts.** The earlier ones are shown, but no longer changed.
- **Ten activity types can be restored:** Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, and URL. For others it
  records only the name, the description and common settings.
- **Passwords and keys are never stored,** so they cannot come back.

[Limits](docs/limitations.md) lists all boundaries.

## Set it up

1. Install a [release](https://github.com/nexterday/moodle-local_rewind/releases) to `local/rewind` (`public/local/rewind` from Moodle 5.1).
   Moodle 4.5 to 5.3 is required.
2. Run the upgrade. No configuration is needed.
3. Change a sentence on a page, save, and open **History** in the menu of the page. It may be under **More**.

By default every version is kept for 30 days, then one per day for a year; both periods can be changed.

## Evidence

Version 0.9.2 passes 87 unit tests and 11 browser scenarios on Moodle 4.5 (MariaDB), 5.0 and 5.3 (PostgreSQL). In a trial
with student data, all ten activity types were restored and submissions, attempts and grades were unchanged.

Recording adds about 6 ms to a save. A history of 201 versions opens in about 0.2 s. A checkpoint is a state that somebody has
named; comparing 250 changed activities with one takes about 2.3 s.[^1]

**This is a pre-release.** It has not been tested on MySQL, nor used on a real site for a full term. Try it on a test site first,
and keep regular backups. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Read more

| You want to | Page |
|:--|:--|
| Use it as a teacher | [Guide for teachers, with screenshots](docs/teachers.md) |
| Change settings, storage or permissions | [Guide for administrators](docs/administrators.md) |
| Know why it works like this, or add an activity type | [Design](docs/design.md) |
| Repeat the tests | [Test plan](docs/TEST_PLAN.md) |
| Get help, or join the work | [Support](SUPPORT.md), [contributing](CONTRIBUTING.md), [changes](CHANGELOG.md) |

Please report vulnerabilities as described in the [security policy](SECURITY.md).

Rewind stores who saved, restored or named a version, and no student data. It contacts no external service.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-local_rewind/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_rewind/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_rewind?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_rewind/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty.

[^1]: Moodle 5.3 with PostgreSQL on a single laptop, database in memory. Results on other systems will differ.
