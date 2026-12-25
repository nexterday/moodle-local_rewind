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

namespace local_rewind\local;

use stdClass;

/**
 * Uses the activity's own settings form without showing it, to learn what Moodle expects and what it locks.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class form {
    /** @var \moodleform_mod */
    private readonly \moodleform_mod $form;

    /** @var \MoodleQuickForm */
    private readonly \MoodleQuickForm $quickform;

    /**
     * Constructor.
     *
     * @param stdClass $cm
     * @param stdClass $course
     * @param stdClass $data as from get_moduleinfo_data()
     */
    public function __construct(
        /** @var stdClass */
        private readonly stdClass $cm,
        /** @var stdClass */
        private readonly stdClass $course,
        /** @var stdClass as from get_moduleinfo_data() */
        private readonly stdClass $data,
    ) {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/moodleform_mod.php');
        require_once($CFG->dirroot . "/mod/{$cm->modname}/mod_form.php");
        $class = "mod_{$cm->modname}_mod_form";
        $this->form = $this->in_course(fn() => new $class($data, $data->section, $cm, $course));
        $this->form->set_data($data);
        $this->quickform = \Closure::bind(fn() => $this->_form, $this->form, \moodleform::class)();
    }

    /**
     * Forms of activities rely on the global course.
     *
     * @param callable $callback
     * @return mixed
     */
    private function in_course(callable $callback): mixed {
        global $COURSE, $PAGE;
        // Without a page, for example in a task, the theme would be set up while the form is built and change the global course.
        $PAGE->theme; // phpcs:ignore
        $previous = $COURSE;
        $COURSE = $this->course;
        // Nobody sees the form, so its scripts must not run in the page. They would look for fields that are not there.
        $iscollecting = !($PAGE->requires instanceof \fragment_requirements_manager);
        if ($iscollecting) {
            $PAGE->start_collecting_javascript_requirements();
        }
        try {
            return $callback();
        } finally {
            if ($iscollecting) {
                $PAGE->end_collecting_javascript_requirements();
            }
            $COURSE = $previous;
        }
    }

    /**
     * Names of the settings that Moodle does not let a teacher change now.
     *
     * @return string[]
     */
    public function locked(): array {
        $this->in_course(fn() => $this->form->definition_after_data());
        $frozen = array_filter($this->quickform->_elements, fn($element): bool => $element->isFrozen());
        return array_values(array_filter(array_map(fn($element): string => (string)$element->getName(), $frozen)));
    }

    /**
     * What the form calls a setting.
     *
     * @param string $name
     * @return string|null plain text
     */
    public function label(string $name): ?string {
        if (!$this->quickform->elementExists($name)) {
            return null;
        }
        $label = $this->quickform->getElement($name)->getLabel();
        $label = trim(html_entity_decode(strip_tags((string)$label), ENT_QUOTES));
        return $label === '' ? null : $label;
    }

    /**
     * What the form calls a value.
     *
     * @param string $name
     * @param string $value
     * @return string|null plain text, null if the setting is not a menu, a box or a time
     */
    public function option(string $name, string $value): ?string {
        if (!$this->quickform->elementExists($name)) {
            return null;
        }
        $element = $this->quickform->getElement($name);
        if ($element instanceof \HTML_QuickForm_select) {
            foreach ($element->_options as $option) {
                if ((string)($option['attr']['value'] ?? '') === $value) {
                    return trim(html_entity_decode(strip_tags((string)$option['text']), ENT_QUOTES));
                }
            }
            return null;
        }
        if ($element instanceof \HTML_QuickForm_checkbox) {
            return get_string($value ? 'yes' : 'no');
        }
        if ($element instanceof \MoodleQuickForm_duration) {
            return $value ? format_time((int)$value) : get_string('none');
        }
        if ($element instanceof \MoodleQuickForm_date_selector || $element instanceof \MoodleQuickForm_date_time_selector) {
            return $value ? userdate((int)$value) : get_string('none');
        }
        return null;
    }

    /**
     * The data the form would send if a teacher pressed Save.
     *
     * @return stdClass
     */
    public function data(): stdClass {
        $values = (array)$this->data;
        $this->form->data_preprocessing($values);
        // Names like "feedbacktext[0]" are filled in by the adapters.
        $values = array_filter(
            $values,
            fn($value, string $name): bool => $value !== null && !str_contains($name, '['),
            ARRAY_FILTER_USE_BOTH
        );
        $exported = $this->quickform->exportValues();
        return (object)array_merge($this->not_offered($exported), $exported, $values);
    }

    /**
     * Values of menus that no longer offer them, for example a file size above a new limit. The form leaves them out.
     *
     * @param array $exported
     * @return array
     */
    private function not_offered(array $exported): array {
        $values = [];
        foreach ($this->quickform->_elements as $element) {
            $name = (string)$element->getName();
            if ($element instanceof \HTML_QuickForm_select && !$element->getMultiple() && !isset($exported[$name])) {
                $value = $element->getValue();
                $values[$name] = is_array($value) ? reset($value) : $value;
            }
        }
        return array_filter($values, fn($value): bool => $value !== null && $value !== false);
    }
}
