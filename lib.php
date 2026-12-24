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
 * Callbacks.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_rewind\local\adapter\base;
use local_rewind\local\store;

/**
 * Records the state before a change. Moodle builds the settings form before it saves, both to show it and to process it.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_rewind_coursemodule_standard_elements($formwrapper, $mform): void {
    $cm = $formwrapper->get_coursemodule();
    if (!$cm || \local_rewind\local\restorer::$running) {
        return;
    }
    try {
        store::capture($cm->id, 'baseline');
    } catch (Throwable $e) {
        debugging('Rewind could not record a snapshot: ' . $e->getMessage(), DEBUG_NORMAL, $e->getTrace());
    }
}

/**
 * Adds "History" to the menu of an activity.
 *
 * @param settings_navigation $navigation
 * @param context $context
 */
function local_rewind_extend_settings_navigation(settings_navigation $navigation, context $context): void {
    $node = $navigation->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$node || !$context instanceof context_module || !has_capability('local/rewind:view', $context)) {
        return;
    }
    $cm = get_coursemodule_from_id('', $context->instanceid);
    if ($cm && base::create($cm)) {
        $url = new moodle_url('/local/rewind/history.php', ['cmid' => $cm->id]);
        $node->add(get_string('history', 'local_rewind'), $url, navigation_node::TYPE_SETTING, null, 'local_rewind');
    }
}
