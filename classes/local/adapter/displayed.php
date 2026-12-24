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
 * Activities with a choice of how something is displayed: its details are kept in one serialised column.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class displayed extends base {
    /** @var string[] Details of the display => component of their names. */
    private const DETAILS = [
        'popupwidth' => 'url', 'popupheight' => 'url', 'printintro' => 'url', 'showsize' => 'resource', 'showtype' => 'resource',
        'showdate' => 'resource', 'printlastmodified' => 'page',
    ];

    /**
     * A serialised list.
     *
     * @param string|null $value
     * @return array
     */
    protected static function unpack(?string $value): array {
        return $value ? (array)unserialize_array($value) : [];
    }

    #[\Override]
    public function bundle(string $key): string {
        return $key === 'instance.displayoptions' ? 'instance.display' : parent::bundle($key);
    }

    #[\Override]
    public function describe(string $key, ?string $value): ?string {
        if ($key !== 'instance.displayoptions') {
            return null;
        }
        $words = [];
        foreach (array_intersect_key(self::unpack($value), self::DETAILS) as $name => $detail) {
            $detail = str_starts_with($name, 'popup') ? (int)$detail : get_string($detail ? 'yes' : 'no');
            $words[] = get_string($name, self::DETAILS[$name]) . ': ' . $detail;
        }
        return implode(', ', $words) ?: get_string('empty', 'local_rewind');
    }

    #[\Override]
    public function same(string $key, ?string $a, ?string $b): bool {
        if ($key === 'instance.displayoptions') {
            return array_map('strval', self::unpack($a)) == array_map('strval', self::unpack($b));
        }
        return parent::same($key, $a, $b);
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $details = self::unpack($target['instance.displayoptions']);
        foreach (array_keys(self::DETAILS) as $name) {
            $data->$name = $details[$name] ?? 0;
        }
    }

    #[\Override]
    public function finish(array $target): void {
        global $DB;
        // The form leaves out details that have no effect, for example the size of a window that does not open.
        $saved = $DB->get_field($this->cm->modname, 'displayoptions', ['id' => $this->instance->id], MUST_EXIST);
        if (!$this->same('instance.displayoptions', $saved, $target['instance.displayoptions'])) {
            $value = serialize(self::unpack($target['instance.displayoptions']));
            $DB->set_field($this->cm->modname, 'displayoptions', $value, ['id' => $this->instance->id]);
        }
    }
}
