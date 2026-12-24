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

namespace local_rewind\privacy;

use context;
use context_course;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider. Versions are course content, so a deletion only removes who saved, restored or named them.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_rewind_snapshot', [
            'cmid' => 'privacy:metadata:snapshot:cmid',
            'userid' => 'privacy:metadata:snapshot:userid',
            'source' => 'privacy:metadata:snapshot:source',
            'timecreated' => 'privacy:metadata:snapshot:timecreated',
        ], 'privacy:metadata:snapshot');
        $collection->add_database_table('local_rewind_course', [
            'courseid' => 'privacy:metadata:course:courseid',
            'userid' => 'privacy:metadata:snapshot:userid',
            'source' => 'privacy:metadata:snapshot:source',
            'timecreated' => 'privacy:metadata:snapshot:timecreated',
        ], 'privacy:metadata:course');
        $collection->add_database_table('local_rewind_checkpoint', [
            'name' => 'privacy:metadata:checkpoint:name',
            'userid' => 'privacy:metadata:checkpoint:userid',
            'timecreated' => 'privacy:metadata:snapshot:timecreated',
        ], 'privacy:metadata:checkpoint');
        return $collection;
    }

    /**
     * The tables with people for a kind of context.
     *
     * @param context $context
     * @return array[] table => conditions
     */
    private static function tables(context $context): array {
        if ($context instanceof context_module) {
            $where = ['cmid' => $context->instanceid];
            return ['local_rewind_snapshot' => $where, 'local_rewind_checkpoint' => $where];
        }
        if ($context instanceof context_course) {
            $where = ['courseid' => $context->instanceid];
            return ['local_rewind_course' => $where, 'local_rewind_checkpoint' => $where + ['cmid' => 0]];
        }
        return [];
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sources = [
            [CONTEXT_MODULE, 'local_rewind_snapshot', 'cmid', ''],
            [CONTEXT_MODULE, 'local_rewind_checkpoint', 'cmid', ''],
            [CONTEXT_COURSE, 'local_rewind_course', 'courseid', ''],
            [CONTEXT_COURSE, 'local_rewind_checkpoint', 'courseid', 'AND t.cmid = 0'],
        ];
        foreach ($sources as [$level, $table, $column, $more]) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {{$table}} t ON t.$column = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND t.userid = :userid $more",
                ['level' => $level, 'userid' => $userid]
            );
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        foreach (self::tables($userlist->get_context()) as $table => $where) {
            $conditions = implode(' AND ', array_map(fn(string $column): string => "$column = :$column", array_keys($where)));
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE $conditions AND userid <> 0", $where);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $path = [get_string('pluginname', 'local_rewind')];
        foreach ($contextlist->get_contexts() as $context) {
            $data = [];
            foreach (self::tables($context) as $table => $where) {
                $where['userid'] = $contextlist->get_user()->id;
                $named = $table === 'local_rewind_checkpoint';
                $columns = 'id, timecreated, ' . ($named ? 'name' : 'source');
                foreach ($DB->get_records($table, $where, 'id', $columns) as $row) {
                    $data[$named ? 'checkpoints' : 'versions'][] = ($named ? ['name' => $row->name]
                        : ['source' => get_string("source_{$row->source}", 'local_rewind')])
                        + ['timecreated' => transform::datetime($row->timecreated)];
                }
            }
            if ($data) {
                writer::with_context($context)->export_data($path, (object)$data);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        foreach (self::tables($context) as $table => $where) {
            $DB->set_field($table, 'userid', 0, $where);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::forget($context, [$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::forget($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Removes people from the versions and checkpoints of a context.
     *
     * @param context $context
     * @param int[] $userids
     */
    private static function forget(context $context, array $userids): void {
        global $DB;
        foreach (self::tables($context) as $table => $where) {
            foreach ($userids as $userid) {
                $DB->set_field($table, 'userid', 0, $where + ['userid' => $userid]);
            }
        }
    }
}
