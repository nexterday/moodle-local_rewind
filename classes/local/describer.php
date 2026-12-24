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

use local_rewind\local\adapter\base;
use stdClass;

/**
 * Says in words what a setting is called and what its value means, as far as possible in the words of Moodle's own form.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class describer {
    /** @var string[] References to other records: end of the key => [table, column with the name]. */
    private const REFERENCES = [
        'groupingid' => ['groupings', 'name'],
        'gradecat' => ['grade_categories', 'fullname'],
    ];

    /**
     * Constructor.
     *
     * @param base $adapter
     * @param stdClass $cm course module record
     * @param form|null $form null if the person may not edit the activity
     */
    public function __construct(
        /** @var base */
        private readonly base $adapter,
        /** @var stdClass */
        private readonly stdClass $cm,
        /** @var form|null */
        private readonly ?form $form = null,
    ) {
    }

    /**
     * Name of a setting or bundle.
     *
     * @param string $key
     * @return string plain text
     */
    public function name(string $key): string {
        $own = $this->adapter->label($key);
        if ($own !== null) {
            return $own;
        }
        if (label::known($key)) {
            return label::name($key);
        }
        $parts = explode('.', $key);
        return $this->form?->label(end($parts)) ?? label::name($key);
    }

    /**
     * Value of a setting.
     *
     * @param string $key
     * @param string|null $value
     * @return string plain text
     */
    public function value(string $key, ?string $value): string {
        $own = $this->adapter->describe($key, $value);
        if ($own !== null) {
            return $own;
        }
        if ($value !== null && $value !== '') {
            if ($key === 'cm.availability') {
                return $this->availability($value);
            }
            if ($key === 'tags') {
                return implode(', ', json_decode($value, true)) ?: get_string('empty', 'local_rewind');
            }
            $reference = $this->reference($key, (int)$value);
            if ($reference !== null) {
                return $reference;
            }
            $parts = explode('.', $key);
            $option = $this->form?->option(end($parts), $value);
            if ($option !== null) {
                return $option;
            }
        }
        if (preg_match('/^[aO]:\d+:|^\{"|^\[[\[{"]/', (string)$value)) {
            // Stored lists are not for readers. The short code only tells whether two of them are the same.
            return self::code($value);
        }
        return label::value($key, $value);
    }

    /**
     * A short code for a value nobody can read.
     *
     * @param string $value
     * @return string
     */
    private static function code(string $value): string {
        return get_string('version', 'local_rewind', substr(sha1($value), 0, 7));
    }

    /**
     * Name of the record a setting points to.
     *
     * @param string $key
     * @param int $id
     * @return string|null
     */
    private function reference(string $key, int $id): ?string {
        global $DB;
        foreach (self::REFERENCES as $end => [$table, $column]) {
            if (!str_ends_with($key, $end)) {
                continue;
            }
            if (!$id) {
                return get_string('none');
            }
            $name = $DB->get_field($table, $column, ['id' => $id, 'courseid' => $this->cm->course]);
            if ($name === false) {
                return get_string('deleted');
            }
            return $name === '?' ? get_string('uncategorised', 'grades') : format_string($name, true, ['escape' => false]);
        }
        return null;
    }

    /**
     * Restrictions in the words of Moodle.
     *
     * @param string $json
     * @return string
     */
    private function availability(string $json): string {
        try {
            $tree = new \core_availability\tree(json_decode($json, false, 50, JSON_THROW_ON_ERROR));
            if ($tree->is_empty()) {
                return get_string('empty', 'local_rewind');
            }
            $cminfo = get_fast_modinfo($this->cm->course)->get_cm($this->cm->id);
            $text = $tree->get_full_information(new \core_availability\info_module($cminfo));
            if (!is_string($text)) {
                global $PAGE;
                $text = $PAGE->get_renderer('core', 'availability')->render($text);
            }
            $text = \core_availability\info::format_info($text, $this->cm->course);
            return trim(html_entity_decode(strip_tags(str_replace('<li', ' <li', $text)), ENT_QUOTES)) ?: label::value('', $json);
        } catch (\Throwable $e) {
            // A restriction of a plugin that is gone.
            return self::code($json);
        }
    }
}
