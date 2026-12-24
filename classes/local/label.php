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

/**
 * Words for state keys and their values.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class label {
    /** @var int Longest text shown in the comparison. */
    private const MAXLENGTH = 300;

    /**
     * Name of a setting.
     *
     * @param string $key
     * @return string
     */
    public static function name(string $key): string {
        if (str_starts_with($key, 'file.')) {
            return get_string('file', 'local_rewind', basename($key));
        }
        if (str_starts_with($key, 'plugin.')) {
            return get_string('pluginname', substr($key, strlen('plugin.')));
        }
        $name = preg_replace('/^(instance|cm|grade\.\d+)\./', '', $key);
        $id = 'field_' . $name;
        return get_string_manager()->string_exists($id, 'local_rewind') ? get_string($id, 'local_rewind') : ucfirst($name);
    }

    /**
     * Whether Rewind has a name of its own for a setting.
     *
     * @param string $key
     * @return bool
     */
    public static function known(string $key): bool {
        $name = preg_replace('/^(instance|cm|grade\.\d+)\./', '', $key);
        return (bool)preg_match('/^(file|plugin)\./', $key) || get_string_manager()->string_exists("field_$name", 'local_rewind');
    }

    /**
     * Value of a setting as plain text.
     *
     * @param string $key
     * @param string|null $value
     * @return string
     */
    public static function value(string $key, ?string $value): string {
        if ($value === null || $value === '') {
            return get_string('empty', 'local_rewind');
        }
        if (str_ends_with($key, 'password')) {
            return '••••••';
        }
        if (preg_match('/^(file|plugin|feedback|structure)/', $key)) {
            return get_string('version', 'local_rewind', substr(sha1($value), 0, 7));
        }
        if (preg_match('/(date|timeopen|timeclose|completionexpected)$/', $key)) {
            return $value ? userdate((int)$value) : get_string('empty', 'local_rewind');
        }
        if (in_array($key, ['instance.intro', 'instance.content', 'instance.activity'], true)) {
            $value = content_to_text($value, FORMAT_HTML);
        }
        return shorten_text($value, self::MAXLENGTH);
    }
}
