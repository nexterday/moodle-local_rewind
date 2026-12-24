# Rewind for Moodle

`local_rewind` lets a teacher undo a change to an activity, in place, without touching student work.

**Status: proof of concept (0.1.1, alpha). Do not install it on a live site.**

## What it does

- Records the settings, texts and files of Page, Assignment and Quiz activities whenever they are saved.
- Shows who saved what and compares any earlier version with the activity as it is now.
- Restores an earlier version through the same Moodle functions that run when a teacher presses Save.
- Leaves alone what student work depends on, and says so before anything is restored.
- Changes nothing at all if the result would not be exactly what was announced.

## What it does not do yet

- Quiz questions, marks and the maximum grade are watched, but not restored.
- Settings of quiz access rules such as Safe Exam Browser, rubrics and outcomes are not recorded.
- Other activity types, course settings and sections are not covered.
- There is no backup support or clean-up of old versions. The versions of an activity are deleted together with it.

## Privacy

Rewind stores who saved which version of an activity and when. This is part of the privacy export of that person. When their
data is deleted, the versions stay as course content, but no longer say who saved them.

## Requirements

Moodle 4.5 to 5.3.

## License

GNU GPL v3 or later. Use at your own risk.
