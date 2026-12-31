# Rewind

Version history and in-place restore for Moodle activities.

Moodle records what students do, but not how an activity changes. When a teacher overwrites a text or a setting, the earlier
state is lost. The usual remedy is to restore a backup. This creates a second copy, without the submissions and grades of the
first.

Rewind keeps the earlier states of an activity. A teacher can bring one back in the same activity, and student work stays
attached.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. A time line of one activity. Versions 41 and 42 have the exam date 12 January. Version 43 has the wrong date 14 January. A restore brings version 42 back, so the date is 12 January again. The student work below the line continues without a change."></picture>

*Figure 1. A restore brings back the earlier state and leaves student work as it is. If the check finds a difference, nothing changes. The dates are an example.*

## Design

| Decision | Reason | Cost |
|:--|:--|:--|
| Restore in place, not into a copy | Submissions, grades and links refer to the activity itself | Settings that would damage student work stay as they are; they are named beforehand |
| Save through Moodle's own functions | Gradebook, calendar and events stay consistent | Each activity type needs its own code (an adapter); ten exist |
| Check before the change becomes final | A partial restore during a course is worse than none | Above 20,000 rows, only the count, highest id and totals of student data are compared |
| Leave versions out of course backups | A version may contain text that was removed on purpose | A copied course starts with an empty history |
| Never store passwords or keys | A history must not become a second place to steal them from | They cannot be restored |

A teacher can restore a single setting, one passage of a text or a whole activity. It is also possible to reverse what one person
changed in a course since a given time. Later work by others stays in place and is listed. A restore can itself be reversed.

## Scope

Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, and URL are fully supported. For other types,
Rewind records only the name, the description and common settings, and cannot restore them. Developers can add an adapter for
their own plugin through the hook `\local_rewind\hook\register_adapters`.

The history begins at installation. Deleted activities are not covered; Moodle's recycle bin keeps those. Once a quiz has
attempts, its questions are shown but no longer changed. [Limits](docs/limitations.md) lists all boundaries.

## Evidence

Version 0.9.2 passes 87 unit tests and 11 browser scenarios on Moodle 4.5 (MariaDB), 5.0 and 5.3 (PostgreSQL). In a trial
with student data, all ten activity types were restored and submissions, attempts and grades were unchanged.

Recording adds about 6 ms to a save. A history of 201 versions opens in about 0.2 s. A checkpoint is a state that somebody has
named; comparing 250 changed activities with one takes about 2.3 s.[^1]

**This is a pre-release.** It has not been tested on MySQL, nor used on a real site for a full term. Try it on a test site first,
and keep regular backups. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Operation

Requires Moodle 4.5 to 5.3. Install a [release](https://github.com/nexterday/moodle-local_rewind/releases) to `local/rewind`
(`public/local/rewind` from Moodle 5.1) and run the upgrade. No configuration is needed. By default every version is kept for 30
days, then one per day for a year; both periods can be changed.

Further reading: [administration](docs/administrators.md), [use by teachers](docs/teachers.md), [changes](CHANGELOG.md),
[contributing](CONTRIBUTING.md). Please report vulnerabilities as described in the [security policy](SECURITY.md).

Rewind stores who saved, restored or named a version, and no student data. It contacts no external service.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-local_rewind/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_rewind/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_rewind?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_rewind/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty.

[^1]: Moodle 5.3 with PostgreSQL on a single laptop, database in memory. Results on other systems will differ.
