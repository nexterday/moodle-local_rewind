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

use context_module;
use local_rewind\hook\register_adapters;
use local_rewind\local\adapter\base;
use local_rewind\local\adapter\common;
use stdClass;

/**
 * Knows which adapter belongs to which activity type.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var string[] Activity types that Rewind supports itself. */
    private const BUILTIN = [
        'assign' => adapter\assign::class,
        'book' => adapter\book::class,
        'choice' => adapter\choice::class,
        'folder' => adapter\folder::class,
        'forum' => adapter\forum::class,
        'label' => adapter\label::class,
        'page' => adapter\page::class,
        'quiz' => adapter\quiz::class,
        'resource' => adapter\resource::class,
        'url' => adapter\url::class,
    ];

    /**
     * Adapter classes by activity type.
     *
     * @return string[] module name => class name
     */
    public static function classes(): array {
        $hook = new register_adapters();
        try {
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
        } catch (\Throwable $e) {
            // The adapter of another plugin must never stop a page or the saving of an activity.
            debugging('Rewind: an adapter could not be registered: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $hook->get_adapters() + self::BUILTIN;
    }

    /**
     * Whether an activity type can be restored, not only watched.
     *
     * @param string $modname
     * @return bool
     */
    public static function restorable(string $modname): bool {
        return isset(self::classes()[$modname]);
    }

    /**
     * The adapter for a course module.
     *
     * @param stdClass $cm course module record with modname
     * @return base|null null if the administrator has switched the activity type off
     */
    public static function create(stdClass $cm): ?base {
        global $DB;
        if (!config::records($cm->modname)) {
            return null;
        }
        $class = self::classes()[$cm->modname] ?? common::class;
        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance], '*', MUST_EXIST);
        $context = context_module::instance($cm->id);
        try {
            return new $class($cm, $instance, $context);
        } catch (\Throwable $e) {
            debugging("Rewind: the adapter $class does not work: " . $e->getMessage(), DEBUG_DEVELOPER);
            return new common($cm, $instance, $context);
        }
    }
}
