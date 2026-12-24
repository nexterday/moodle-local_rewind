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

namespace local_rewind\task;

use local_rewind\local\retention;
use local_rewind\local\store;

/**
 * Removes versions that are too old.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('taskcleanup', 'local_rewind');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        store::delete_orphans();
        $removed = 0;
        $several = $DB->get_fieldset_sql('SELECT cmid FROM {local_rewind_snapshot} GROUP BY cmid HAVING COUNT(1) > 1');
        foreach ($several as $cmid) {
            $removed += retention::thin((int)$cmid);
        }
        $several = $DB->get_fieldset_sql('SELECT courseid FROM {local_rewind_course} GROUP BY courseid HAVING COUNT(1) > 1');
        foreach ($several as $courseid) {
            $removed += retention::thin_course((int)$courseid);
        }
        $removed += retention::limit_size();
        mtrace("Removed versions: $removed");
    }
}
