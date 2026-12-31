# Rewind

Version history and in-place restore for Moodle activities.

Moodle keeps a record of what students do, but not of how an activity changes. When a teacher overwrites a text or a setting,
the earlier state is lost, and the only standard remedy is to restore a backup into a second copy, separated from the
submissions and grades of the first. Rewind records each state of an activity and can return the activity to it, in place, while
student work remains attached.

![Figure 1. Left: three stored versions of an activity, the newest with a wrong date. Right: the five steps of a restore, with a rollback if a comparison finds a difference.](docs/images/figure-1.svg)

*Figure 1. A restore either produces the announced state with student data intact, or changes nothing.*

## Design

| Decision | Reason | Cost |
|:--|:--|:--|
| Restore in place, not into a copy | Submissions, grades and links refer to the activity itself | Settings that would invalidate student work are kept as they are, and named beforehand |
| Save through Moodle's own update function | Gradebook, calendar and events stay consistent | Each activity type needs an adapter; ten exist |
| Verify before the commit | A partial restore during a course is worse than none | Above 20,000 rows, student data is compared by count, highest id and totals, not row by row |
| Leave versions out of course backups | A version may contain text that was removed on purpose | A copied course starts with an empty history |
| Never store passwords or keys | A history must not become a second place to steal them from | They cannot be restored |

A teacher can restore a single setting, one passage of a text or a whole activity, and can reverse the changes one person made
to a course since a given time. Later work by others is left in place and listed. A restore can itself be reversed.

## Scope

Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, and URL are fully supported. For other types,
Rewind records name, description and common settings only, and cannot restore them. A plugin can register its own adapter through
the hook `\local_rewind\hook\register_adapters`.

The history begins at installation. Deleted activities belong to Moodle's recycle bin. Once a quiz has attempts, its questions
are shown for reference but no longer changed. All boundaries are documented in [Limits](docs/limitations.md).

## Evidence

Version 0.9.2 passes 87 unit tests and 11 browser scenarios on Moodle 4.5 (MariaDB), 5.0 and 5.3 (PostgreSQL). In a trial
with student data, all ten activity types were restored and submissions, attempts and grades were unchanged.

Recording adds about 6 ms to a save. A history of 201 versions opens in about 0.2 s, and 250 changed activities are compared with
a checkpoint in about 2.3 s.[^1]

**This is a pre-release.** It has not been tested on MySQL, nor used in production over a full term. Evaluate it on a test site and
keep regular backups. The [test plan](docs/TEST_PLAN.md) allows every result to be reproduced.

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
