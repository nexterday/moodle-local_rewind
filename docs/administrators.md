# Guide for administrators

## After the installation

The task *Record a first version of existing activities* runs in the background and works in small steps. The overview shows how
many activities are still waiting. To do it at once:

```bash
php local/rewind/cli/rewind.php --record
```

On Moodle 5.1 and later the path is `public/local/rewind/cli/rewind.php`.

## Settings

*Site administration > Plugins > Local plugins > Rewind*

| Setting | Default | Meaning |
|---|---|---|
| Use Rewind | on | Off: nothing is recorded or restored. Recorded versions stay. |
| Activity types to leave out | none | No versions for these types |
| Keep every version (days) | 30 | Within this time every version stays |
| Keep one version a day (days) | 365 | After that, the last version of each day stays until this age |
| Most versions of one activity | 200 | The oldest go first |
| Most space for all versions (MB) | 0 | 0 means no limit. Otherwise the oldest go first, every night |

The newest version of each activity and the versions of checkpoints always stay, whatever the limits say.

## Overview

*Site administration > Reports > Rewind* shows the number of versions, the space they take, the courses with the most versions,
activities that still wait for a first version, and recordings that failed. A failed recording never stops a teacher from saving.

The report builder has the source *Rewind versions* for own reports.

## Command line

| Option | Does |
|---|---|
| `--status` | Shows what is stored |
| `--record` | Records a first version of all activities that have none |
| `--cleanup` | Removes versions by the settings above |

## Erasing a version

If something was published that must not be kept, correct the activity first. Then open its history, choose the version and select
**Erase this version for good** or **Erase this and all earlier versions for good**. This needs `local/rewind:erase`, by default
only managers have it. Other copies, such as course backups and the logs of the server, are not affected.

## Who sees what

* Versions may show texts that were hidden from students later or earlier. Give `local/rewind:view` only to people who may edit.
* The course history lists only activities a person can see and whose history they may see.
* With separate groups, numbers of students are not shown to teachers without `moodle/site:accessallgroups`.
* Nobody gains rights through a restore: settings and book chapters a person may not change stay as they are.

## Log

Restoring, erasing and creating or deleting checkpoints are written to the Moodle log. Each restored activity also appears there
as updated.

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
