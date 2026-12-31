# Design

<picture><source media="(prefers-color-scheme: dark)" srcset="images/figure-1-dark.svg"><img src="images/figure-1-light.svg" width="100%" alt="Figure 1. A time line of one activity. Versions 41 and 42 have the exam date 12 January. Version 43 has the wrong date 14 January. A restore brings version 42 back, so the date is 12 January again. The student work below the line continues without a change."></picture>

*Figure 1. A restore brings back the earlier state and leaves student work as it is. If the check finds a difference, nothing changes. The dates are an example.*

## Five decisions

| Decision | Reason | Cost |
|:--|:--|:--|
| Restore in place, not into a copy | Submissions, grades and links refer to the activity itself | Settings that would damage student work stay as they are; they are named beforehand |
| Save through Moodle's own functions | Gradebook, calendar and events stay consistent | Each activity type needs its own code (an adapter); ten exist |
| Check before the change becomes final | A partial restore during a course is worse than none | Above 20,000 rows, only the count, highest id and totals of student data are compared |
| Leave versions out of course backups | A version may contain text that was removed on purpose | A copied course starts with an empty history |
| Never store passwords or keys | A history must not become a second place to steal them from | They cannot be restored |

A teacher can restore a single setting, one passage of a text or a whole activity. It is also possible to reverse what one person
changed in a course since a given time. Later work by others stays in place and is listed. A restore can itself be reversed.

## Activity types

Assignment, Book, Choice, File, Folder, Forum, Page, Quiz, Text and media area, and URL are fully supported. For other types,
Rewind records only the name, the description and common settings, and cannot restore them. Developers can add an adapter for
their own plugin through the hook `\local_rewind\hook\register_adapters`.

What is not covered is listed under [Limits](limitations.md).
