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
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider. Snapshots are course content, so a deletion only removes who saved them.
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
    /**
     * Describes the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_rewind_snapshot', [
            'cmid' => 'privacy:metadata:snapshot:cmid',
            'userid' => 'privacy:metadata:snapshot:userid',
            'source' => 'privacy:metadata:snapshot:source',
            'timecreated' => 'privacy:metadata:snapshot:timecreated',
        ], 'privacy:metadata:snapshot');
        return $collection;
    }

    /**
     * The activities a user has saved.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {local_rewind_snapshot} s ON s.cmid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND s.userid = :userid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * The users who have saved an activity.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof context_module) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_rewind_snapshot} WHERE cmid = :cmid AND userid <> 0',
                ['cmid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports when a user has saved which activity.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }
            $where = ['cmid' => $context->instanceid, 'userid' => $userid];
            $versions = [];
            foreach ($DB->get_records('local_rewind_snapshot', $where, 'id', 'id, source, timecreated') as $snapshot) {
                $versions[] = [
                    'source' => get_string("source_{$snapshot->source}", 'local_rewind'),
                    'timecreated' => transform::datetime($snapshot->timecreated),
                ];
            }
            if ($versions) {
                $path = [get_string('pluginname', 'local_rewind')];
                writer::with_context($context)->export_data($path, (object)['versions' => $versions]);
            }
        }
    }

    /**
     * Forgets who saved an activity.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_module) {
            $DB->set_field('local_rewind_snapshot', 'userid', 0, ['cmid' => $context->instanceid]);
        }
    }

    /**
     * Forgets that a user has saved the approved activities.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::forget($context, [$contextlist->get_user()->id]);
        }
    }

    /**
     * Forgets that the approved users have saved an activity.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::forget($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Removes users from the snapshots of an activity.
     *
     * @param context $context
     * @param int[] $userids
     */
    private static function forget(context $context, array $userids): void {
        global $DB;
        if (!$context instanceof context_module || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['cmid'] = $context->instanceid;
        $DB->set_field_select('local_rewind_snapshot', 'userid', 0, "cmid = :cmid AND userid $insql", $params);
    }
}
