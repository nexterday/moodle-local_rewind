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

use context_course;
use core_courseformat\formatactions;
use moodle_exception;
use stdClass;

/**
 * Brings back the sections of a course and the order of its activities. Nothing is created and nothing is deleted.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_restorer {
    /** @var stdClass */
    private readonly stdClass $course;

    /** @var array[] */
    private readonly array $then;

    /**
     * Constructor.
     *
     * @param stdClass $version row of local_rewind_course
     */
    public function __construct(
        /** @var stdClass */
        private readonly stdClass $version,
    ) {
        $this->course = get_course($version->courseid);
        $this->then = json_decode($version->state, true);
    }

    /**
     * Whether the present user may restore sections.
     *
     * @param int $courseid
     * @return bool
     */
    public static function allowed(int $courseid): bool {
        return has_all_capabilities(
            ['local/rewind:restorecourse', 'moodle/course:update', 'moodle/course:manageactivities', 'moodle/course:movesections'],
            context_course::instance($courseid)
        );
    }

    /**
     * The state after a restore. Sections and activities that are new stay, those that are gone stay gone.
     *
     * @param array[] $now
     * @return array[]
     */
    public function target(array $now): array {
        $present = array_column($now, null, 'id');
        $then = array_intersect_key(array_column($this->then, null, 'id'), $present);
        $existing = array_merge([], ...array_column($now, 'sequence'));
        $placed = array_intersect(array_merge([], ...array_column($then, 'sequence')), $existing);
        $mayhide = has_capability('moodle/course:sectionvisibility', context_course::instance($this->course->id));
        $target = [];
        foreach ($then + $present as $id => $section) {
            $new = array_values(array_diff($present[$id]['sequence'], $placed));
            $old = isset($then[$id]) ? array_values(array_intersect($section['sequence'], $placed)) : [];
            $section['sequence'] = array_merge($old, $new);
            if (!$mayhide) {
                $section['visible'] = $present[$id]['visible'];
            }
            if (!references::exist($section['availability'], (int)$this->course->id)) {
                $section['availability'] = $present[$id]['availability'];
            }
            if ($present[$id]['component']) {
                // Name and visibility belong to the activity that owns the section.
                $section = array_replace($section, array_intersect_key($present[$id], array_flip(course_state::FIELDS)));
            }
            $target[] = $section;
        }
        return $this->may_move($present, $target) ? $target : array_map(
            fn(array $section): array => array_replace($section, ['sequence' => $present[$section['id']]['sequence']]),
            $target
        );
    }

    /**
     * Whether the present user may move all activities in the sections that change. The right can be taken away for one activity.
     *
     * @param array[] $present section id => section
     * @param array[] $target
     * @return bool
     */
    private function may_move(array $present, array $target): bool {
        $cms = get_fast_modinfo($this->course->id)->cms;
        foreach ($target as $section) {
            $before = $present[$section['id']]['sequence'];
            foreach ($section['sequence'] === $before ? [] : array_merge($before, $section['sequence']) as $cmid) {
                if (isset($cms[$cmid]) && !has_capability('moodle/course:manageactivities', $cms[$cmid]->context)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Identifies what the user has seen: the present state and the version that would come back.
     *
     * @param array[] $now
     * @return string
     */
    public function hash(array $now): string {
        return sha1($this->version->id . ' ' . course_state::hash($now));
    }

    /**
     * Restores the version, or changes nothing.
     *
     * @param string $expected hash of the state the user has seen
     * @return bool false if there was nothing to do
     */
    public function restore(string $expected): bool {
        global $DB, $USER;
        if (!self::allowed($this->course->id)) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('rewind:restorecourse', 'local_rewind'));
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_rewind')->get_lock("course{$this->course->id}", 10);
        if (!$lock) {
            throw new moodle_exception('locktimeout');
        }
        restorer::$running = true;
        try {
            $now = course_state::read($this->course->id);
            if ($this->hash($now) !== $expected) {
                throw new moodle_exception('changedsince', 'local_rewind');
            }
            $target = $this->target($now);
            if ($target === $now) {
                return false;
            }
            course_state::try_capture($this->course->id, 'baseline');
            $transaction = $DB->start_delegated_transaction();
            try {
                $this->apply($now, $target);
                if (course_state::read($this->course->id) !== $target) {
                    throw new moodle_exception('mismatch', 'local_rewind', '', get_string('coursestructure', 'local_rewind'));
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                try {
                    if (!$transaction->is_disposed()) {
                        $transaction->rollback($e);
                    }
                } finally {
                    \course_modinfo::purge_course_cache($this->course->id);
                    rebuild_course_cache($this->course->id, true);
                }
                throw $e;
            }
            course_state::try_capture($this->course->id, 'restore', $USER->id);
            \local_rewind\event\course_restored::create([
                'objectid' => $this->version->id, 'context' => context_course::instance($this->course->id),
            ])->trigger();
        } finally {
            restorer::$running = false;
            $lock->release();
        }
        return true;
    }

    /**
     * Makes the changes through the functions of the course.
     *
     * @param array[] $now
     * @param array[] $target
     */
    private function apply(array $now, array $target): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        foreach ($target as $position => $section) {
            // The order changes with every move, so the present place is read each time.
            $current = get_fast_modinfo($this->course->id)->get_section_info_by_id($section['id'], MUST_EXIST);
            if ($position > 0 && $current->section != $position) {
                $this->move_section($current, $position);
            }
        }
        $present = array_column($now, null, 'id');
        foreach ($target as $section) {
            if ($section['sequence'] !== $present[$section['id']]['sequence']) {
                foreach ($section['sequence'] as $cmid) {
                    $this->move_activity($cmid, $section['id']);
                }
            }
        }
        foreach ($target as $section) {
            $old = $present[$section['id']];
            $fields = array_filter(
                array_intersect_key($section, array_flip(course_state::FIELDS)),
                fn(?string $value, string $field): bool => $value !== $old[$field],
                ARRAY_FILTER_USE_BOTH
            );
            if ($fields) {
                $info = get_fast_modinfo($this->course->id)->get_section_info_by_id($section['id'], MUST_EXIST);
                formatactions::section($this->course)->update($info, $fields);
            }
            if ($section['files'] !== $old['files']) {
                $this->restore_files($section['id'], $section['files']);
            }
        }
    }

    /**
     * Moves a section.
     *
     * @param \section_info $section
     * @param int $position
     */
    private function move_section(\section_info $section, int $position): void {
        $actions = formatactions::section($this->course);
        if (method_exists($actions, 'move_at')) {
            $actions->move_at($section, $position);
        } else {
            move_section_to($this->course, $section->section, $position, true);
        }
    }

    /**
     * Moves an activity to the end of a section.
     *
     * @param int $cmid
     * @param int $sectionid
     */
    private function move_activity(int $cmid, int $sectionid): void {
        $actions = formatactions::cm($this->course);
        if (method_exists($actions, 'move_end_section')) {
            $actions->move_end_section($cmid, $sectionid);
            return;
        }
        $modinfo = get_fast_modinfo($this->course->id);
        moveto_module($modinfo->get_cm($cmid), $modinfo->get_section_info_by_id($sectionid, MUST_EXIST));
        rebuild_course_cache($this->course->id, true);
    }

    /**
     * Brings back the files in the description of a section. A file that is not in the version either is left out, and the check
     * after the restore notices it.
     *
     * @param int $sectionid
     * @param string[] $hashes path => content hash
     */
    private function restore_files(int $sectionid, array $hashes): void {
        global $USER;
        $storage = get_file_storage();
        $contextid = context_course::instance($this->course->id)->id;
        foreach ($storage->get_area_files($contextid, 'course', 'section', $sectionid, 'id', false) as $file) {
            // A file that is the same stays, with its author.
            $path = $file->get_filepath() . $file->get_filename();
            if (($hashes[$path] ?? null) === $file->get_contenthash()) {
                unset($hashes[$path]);
            } else {
                $file->delete();
            }
        }
        $saved = $storage->get_area_files($contextid, 'local_rewind', 'course', $this->version->id, 'filepath, filename', false);
        foreach ($saved as $file) {
            $path = preg_replace("~^/$sectionid/~", '/', $file->get_filepath(), 1, $count);
            if ($count && ($hashes[$path . $file->get_filename()] ?? null) === $file->get_contenthash()) {
                $storage->create_file_from_storedfile([
                    'contextid' => $contextid, 'component' => 'course', 'filearea' => 'section', 'itemid' => $sectionid,
                    'filepath' => $path, 'userid' => $USER->id,
                ], $file);
            }
        }
    }
}
