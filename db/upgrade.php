<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Upgrade steps.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_rewind_upgrade($oldversion): bool {
    global $DB;
    if ($oldversion < 2026122301) {
        // Snapshots stayed behind when a course was deleted.
        \local_rewind\local\store::delete_orphans();
        upgrade_plugin_savepoint(true, 2026122301, 'local', 'rewind');
    }

    if ($oldversion < 2026122400) {
        $dbman = $DB->get_manager();
        $file = __DIR__ . '/install.xml';
        foreach (['local_rewind_course', 'local_rewind_checkpoint', 'local_rewind_checkpoint_item'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($file, $name);
            }
        }
        $table = new xmldb_table('local_rewind_snapshot');
        $fields = [
            new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'cmid'),
            new xmldb_field('changes', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'source'),
            new xmldb_field('format', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'changes'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $indexes = [
            new xmldb_index('courseid-id', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'id']),
            new xmldb_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']),
        ];
        foreach ($indexes as $index) {
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        $DB->execute('UPDATE {local_rewind_snapshot}
                         SET courseid = COALESCE((SELECT cm.course
                                                    FROM {course_modules} cm
                                                   WHERE cm.id = {local_rewind_snapshot}.cmid), 0)');
        // Earlier versions kept the passwords of quizzes.
        \local_rewind\local\store::remove_secrets();
        upgrade_plugin_savepoint(true, 2026122400, 'local', 'rewind');
    }

    if ($oldversion < 2026122406) {
        // Copies of files kept the name of the person who had uploaded them.
        foreach (['userid', 'author'] as $column) {
            $DB->set_field('files', $column, null, ['component' => 'local_rewind']);
        }
        upgrade_plugin_savepoint(true, 2026122406, 'local', 'rewind');
    }

    return true;
}
