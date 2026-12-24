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

namespace local_rewind\local\adapter;

use stdClass;

/**
 * URL.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url extends displayed {
    #[\Override]
    public function describe(string $key, ?string $value): ?string {
        if ($key !== 'instance.parameters') {
            return parent::describe($key, $value);
        }
        $parameters = self::unpack($value);
        $words = array_map(fn($name): string => "$name = {$parameters[$name]}", array_keys($parameters));
        return implode(', ', $words) ?: get_string('empty', 'local_rewind');
    }

    #[\Override]
    public function same(string $key, ?string $a, ?string $b): bool {
        return $key === 'instance.parameters' ? self::unpack($a) == self::unpack($b) : parent::same($key, $a, $b);
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        parent::prepare($data, $target, $drafts);
        for ($index = 0; $index < 100; $index++) {
            unset($data->{"parameter_$index"}, $data->{"variable_$index"});
        }
        $index = 0;
        foreach (self::unpack($target['instance.parameters']) as $name => $variable) {
            $data->{"parameter_$index"} = $name;
            $data->{"variable_$index"} = $variable;
            $index++;
        }
    }
}
