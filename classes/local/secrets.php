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
 * Passwords and keys are never kept in a version, only a mark that tells whether they changed.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class secrets {
    /** @var string Names that mean a password or key. */
    private const PATTERN = '/(password|passwd|secret|token|apikey|privatekey|resourcekey)$/i';

    /**
     * Whether a setting holds a secret, judged by its name.
     *
     * @param string $name setting or state key
     * @return bool
     */
    public static function is_secret(string $name): bool {
        return (bool)preg_match(self::PATTERN, $name);
    }

    /**
     * A mark that is the same for the same value on this site, and says nothing else about it.
     *
     * @param string|null $value
     * @return string|null
     */
    public static function mark(?string $value): ?string {
        if ($value === null || $value === '') {
            return $value;
        }
        $salt = get_config('local_rewind', 'salt');
        if (!$salt) {
            $salt = random_string(40);
            set_config('salt', $salt, 'local_rewind');
        }
        return 'mark:' . hash_hmac('sha256', $value, $salt);
    }
}
