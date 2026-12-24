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
    store::try_capture((int)$cm->id, 'baseline');
    $notice = local_rewind_form_notice(get_coursemodule_from_id('', $cm->id, 0, false, MUST_EXIST));
    if ($notice !== '') {
        // The first element, above everything a teacher can change.
        $element = $mform->createElement('html', html_writer::div(s($notice), 'alert alert-info'));
        $first = array_key_first($mform->_elements);
        $name = $first === null ? '' : (string)$mform->_elements[$first]->getName();
        if ($name !== '' && $mform->elementExists($name)) {
            $mform->insertElementBefore($element, $name);
        } else {
            $mform->addElement($element);
        }
    }
}

/**
 * Says before a change that students have worked here, and that the change can be undone.
 *
 * @param stdClass $cm
 * @return string empty if nobody has worked here
 */
function local_rewind_form_notice(stdClass $cm): string {
    $adapter = base::create($cm);
    $work = $adapter?->can_restore() ? $adapter->work() : 0;
    if (!$work || !has_capability('local/rewind:restore', context_module::instance($cm->id))) {
        return '';
    }
    $words = \local_rewind\local\restorer::sees_everybody($cm)
        ? get_string('formnotice', 'local_rewind', $work) : get_string('formnoticegroups', 'local_rewind');
    return $words . ' ' . get_string('formnoticeundo', 'local_rewind');
}

/**
 * Serves the files of a version for its preview.
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false if there is no such file
 */
function local_rewind_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if (!$context instanceof context_module || $filearea !== 'snapshot') {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('local/rewind:view', $context);
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_rewind', 'snapshot', $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, HOURSECS, 0, $forcedownload, ['cacheability' => 'private'] + $options);
}

/**
 * Adds "Course history" to the menu of a course.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_rewind_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (\local_rewind\local\config::enabled() && has_capability('local/rewind:viewcourse', $context)) {
        $url = new moodle_url('/local/rewind/course.php', ['id' => $course->id]);
        $name = get_string('coursehistory', 'local_rewind');
        $navigation->add($name, $url, navigation_node::TYPE_SETTING, null, 'local_rewind', new pix_icon('i/history', ''));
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
