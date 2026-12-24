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

namespace local_rewind\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_rewind\local\store;
use local_rewind\output\version;

/**
 * Preview and comparison of one version, for the slider.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_version extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Version'),
            'with' => new external_value(PARAM_INT, 'Version to compare with, 0 for the activity as it is now', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Renders a version.
     *
     * @param int $id
     * @param int $with
     * @return array
     */
    public static function execute(int $id, int $with = 0): array {
        global $PAGE;
        ['id' => $id, 'with' => $with] = self::validate_parameters(self::execute_parameters(), ['id' => $id, 'with' => $with]);
        $snapshot = store::get($id);
        $context = \context_module::instance($snapshot->cmid);
        self::validate_context($context);
        require_capability('local/rewind:view', $context);
        $cm = get_coursemodule_from_id('', $snapshot->cmid, 0, false, MUST_EXIST);
        $version = new version($snapshot, $cm, store::other($snapshot, $with));
        $output = $PAGE->get_renderer('core');
        return ['html' => $output->render_from_template('local_rewind/version', $version->export_for_template($output))];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['html' => new external_value(PARAM_RAW, 'Rendered version')]);
    }
}
