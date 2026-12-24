# Guide for developers

## Support your own activity type

Without an adapter Rewind records only the name, the description and the common settings of an activity. An adapter says what else
belongs to a version and how it goes back.

`db/hooks.php` of your plugin:

```php
$callbacks = [
    [
        'hook' => \local_rewind\hook\register_adapters::class,
        'callback' => \mod_example\rewind::class . '::register',
    ],
];
```

`classes/rewind.php`:

```php
namespace mod_example;

class rewind {
    public static function register(\local_rewind\hook\register_adapters $hook): void {
        $hook->add('example', \mod_example\rewind_adapter::class);
    }
}
```

The hook is only called when Rewind is installed, so there is no dependency.

`classes/rewind_adapter.php` extends `\local_rewind\local\adapter\base`. One method is required:

```php
class rewind_adapter extends \local_rewind\local\adapter\base {
    public function prepare(\stdClass $data, array $target, array $drafts): void {
        // $data already holds the settings. Add what your form delivers in another shape than the table.
    }
}
```

| Method | Override it to |
|---|---|
| `ignored()` | leave out columns that are no settings, such as counters |
| `extra()` | record rows of other tables, as text by key |
| `areas()` | name file areas besides the description |
| `texts()` | name long texts, so that words are compared and previews are shown |
| `bundle()` | tie settings together that only make sense together |
| `label()`, `describe()`, `lines()` | show names and values in words |
| `order()` | name pairs of dates that must be in order |
| `guards()` | name what must stay, because of student data or a missing right |
| `effects()` | name what a restore does to students right now |
| `student_sources()` | name the tables with work and results of students, for the check before the commit |
| `completion_columns()` | name the columns of your completion rules |
| `finish()` | write what your form does not save. Called inside the transaction |

`classes/local/adapter/` holds ten examples. `url` is the shortest, `book` shows own tables.

Rules:

* Check in `guards()` every capability your own pages ask for beyond `moodle/course:manageactivities`.
* Never record data of students or secrets. Columns that look like a password or key are recognised by the form field and by name,
  but do not rely on it.
* An adapter that throws is replaced by the common history for that activity, and a developer message is written.

## Tell Rewind about a change

Rewind records a version when Moodle reports an activity as created or updated. If a page of your plugin changes content without
that event, call:

```php
if (class_exists(\local_rewind\api::class)) {
    \local_rewind\api::record($cm->id, $USER->id);
}
```

Several changes by one person within ten minutes become one version. The call never throws.

## How a restore works

1. A lock for the activity is taken.
2. The present state and the chosen version are compared with what the person has seen.
3. The present state is saved as a version.
4. In one transaction: `update_moduleinfo()` with the data of Moodle's own form, then `finish()` of the adapter.
5. The state is read again and must be exactly the announced one.
6. The student data named by the adapter must be the same as before.
7. Commit. Any difference before that rolls everything back.

Rewind writes to tables of Moodle through functions of Moodle, with one exception: `book_chapters`. Moodle has no function for
chapters, its own pages write to the table as well.

## Tables

| Table | Content |
|---|---|
| `local_rewind_snapshot` | One version of an activity |
| `local_rewind_course` | One version of the sections of a course and the place of activities |
| `local_rewind_checkpoint` | Name, course and activity of a checkpoint |
| `local_rewind_checkpoint_item` | Versions that belong to a checkpoint |

Files are in the file area `snapshot` of the activity and `course` of the course, both under the component `local_rewind`.

## Tests

See [CONTRIBUTING.md](../CONTRIBUTING.md).
