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
 * Settings of the administrator, with their defaults.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var int[] Numbers and their defaults. */
    public const DEFAULTS = ['keepall' => 30, 'keepdaily' => 365, 'maxversions' => 200, 'maxsize' => 0];

    /**
     * Whether Rewind records and restores at all.
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_rewind', 'enabled');
        return $value === false || (bool)$value;
    }

    /**
     * Activity types that the administrator has switched off.
     *
     * @return string[]
     */
    public static function excluded(): array {
        return array_values(array_filter(explode(',', (string)get_config('local_rewind', 'excluded'))));
    }

    /**
     * Whether versions of an activity type are recorded.
     *
     * @param string $modname
     * @return bool
     */
    public static function records(string $modname): bool {
        return self::enabled() && !in_array($modname, self::excluded(), true);
    }

    /**
     * A number.
     *
     * @param string $name key of DEFAULTS
     * @return int
     */
    public static function number(string $name): int {
        $value = get_config('local_rewind', $name);
        return $value === false || $value === '' ? self::DEFAULTS[$name] : max(0, (int)$value);
    }
}
