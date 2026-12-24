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

namespace local_rewind\hook;

use local_rewind\local\adapter\base;

/**
 * Lets other plugins teach Rewind how to restore an activity type.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets plugins add support for an activity type to Rewind')]
#[\core\attribute\tags('course')]
final class register_adapters {
    /** @var string[] module name => class name */
    private array $adapters = [];

    /**
     * Adds or replaces the adapter of an activity type.
     *
     * @param string $modname name of the activity type without "mod_"
     * @param string $classname a class that extends \local_rewind\local\adapter\base
     */
    public function add(string $modname, string $classname): void {
        if (!is_subclass_of($classname, base::class)) {
            throw new \coding_exception("$classname does not extend " . base::class);
        }
        $this->adapters[$modname] = $classname;
    }

    /**
     * All adapters that were added.
     *
     * @return string[] module name => class name
     */
    public function get_adapters(): array {
        return $this->adapters;
    }
}
