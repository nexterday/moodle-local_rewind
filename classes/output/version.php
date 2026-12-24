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

namespace local_rewind\output;

use context_module;
use local_rewind\local\adapter\base;
use local_rewind\local\describer;
use local_rewind\local\label;
use local_rewind\local\plan;
use local_rewind\local\restorer;
use local_rewind\local\selection;
use local_rewind\local\state;
use local_rewind\local\textdiff;
use local_rewind\local\timeline;
use moodle_url;
use renderer_base;
use stdClass;

/**
 * One version of an activity: how it looked, and what is different.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version implements \core\output\renderable, \core\output\templatable {
    /** @var context_module */
    private readonly context_module $context;

    /** @var base */
    private readonly base $adapter;

    /** @var array state of the version */
    private readonly array $then;

    /** @var plan|null null if the person cannot restore this version */
    private readonly ?plan $plan;

    /** @var describer */
    private readonly describer $describer;

    /**
     * Constructor.
     *
     * @param stdClass $snapshot the version
     * @param stdClass $cm course module record with modname
     * @param stdClass|null $other another version to compare with, null for the activity as it is now
     */
    public function __construct(
        /** @var stdClass the version */
        private readonly stdClass $snapshot,
        /** @var stdClass course module record with modname */
        private readonly stdClass $cm,
        /** @var stdClass|null another version to compare with */
        private readonly ?stdClass $other = null,
    ) {
        $this->context = context_module::instance($cm->id);
        $this->adapter = base::create($cm) ?? throw new \moodle_exception('switchedoff', 'local_rewind');
        $this->then = json_decode($snapshot->state, true);
        $this->adapter->compare_with($this->then + ($other ? json_decode($other->state, true) : []));
        $restorer = self::may_restore($this->context) && $this->adapter->can_restore() ? new restorer($snapshot) : null;
        $this->plan = $other ? null : $restorer?->plan();
        $this->describer = new describer($this->adapter, $cm, $restorer?->form());
    }

    /**
     * Whether the present user may restore versions of an activity.
     *
     * @param \context $context
     * @return bool
     */
    public static function may_restore(\context $context): bool {
        return has_all_capabilities(['local/rewind:restore', 'moodle/course:manageactivities'], $context);
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        if ($this->other) {
            $now = json_decode($this->other->state, true);
        } else {
            $now = $this->plan->now ?? state::read($this->cm, $this->adapter);
        }
        $target = $this->plan->target ?? $this->then;
        $changes = $this->plan->changes ?? state::differences($this->adapter, $now, $this->then);
        $bundles = $this->bundles($now, $target, $changes);
        $kept = [];
        foreach ($this->plan->kept ?? [] as $key => $reason) {
            $name = $this->describer->name(selection::bundle($this->adapter, $key));
            $kept["$name $reason"] ??= ['name' => $name, 'reason' => $this->adapter->reason($reason), 'places' => []];
            if ($reason !== 'secret') {
                // For reference: how it was, although it stays.
                $kept["$name $reason"]['places'] = array_merge(
                    $kept["$name $reason"]['places'],
                    $this->compared($key, $now[$key] ?? null, $this->then[$key] ?? null) ?? []
                );
            }
        }
        $previews = $this->previews();
        return [
            'id' => $this->snapshot->id,
            'title' => timeline::title($this->snapshot),
            'nowtitle' => $this->other ? timeline::title($this->other) : get_string('now', 'local_rewind'),
            'previews' => $previews,
            'anypreviews' => (bool)$previews,
            'bundles' => $bundles,
            'anybundles' => (bool)$bundles,
            'kept' => array_values($kept),
            'anykept' => (bool)$kept,
            'canrestore' => $this->plan && $bundles,
            'watchonly' => !$this->adapter->can_restore(),
            'anyeffects' => (bool)($this->plan->effects ?? []),
            'expected' => $this->plan?->hash() ?? '',
            'sesskey' => sesskey(),
            'action' => (new moodle_url('/local/rewind/restore.php'))->out(false),
            'eraseurl' => has_capability('local/rewind:erase', $this->context)
                ? (new moodle_url('/local/rewind/erase.php', ['id' => $this->snapshot->id]))->out(false) : '',
            'eraseearlierurl' => (new moodle_url(
                '/local/rewind/erase.php',
                ['id' => $this->snapshot->id, 'earlier' => 1]
            ))->out(false),
        ];
    }

    /**
     * The differences, grouped by what belongs together.
     *
     * @param array $now
     * @param array $target
     * @param string[] $changes
     * @return array[]
     */
    private function bundles(array $now, array $target, array $changes): array {
        $texts = $this->adapter->texts();
        $bundles = [];
        foreach ($changes as $key) {
            $bundle = selection::bundle($this->adapter, $key);
            $bundles[$bundle] ??= [
                'bundle' => $bundle, 'name' => $this->describer->name($bundle), 'selectable' => (bool)$this->plan,
                'rows' => [], 'places' => [], 'effects' => [], 'toolong' => false,
            ];
            if (isset($this->plan->effects[$key])) {
                $bundles[$bundle]['effects'][] = $this->adapter->effect($this->plan->effects[$key]);
            }
            if (isset($texts[$key])) {
                $places = $this->places($now, $target, $key, $texts[$key][0]);
                $bundles[$bundle]['places'] = $places ?? [];
                $bundles[$bundle]['toolong'] = $places === null;
                continue;
            }
            $places = $this->compared($key, $now[$key] ?? null, $target[$key] ?? null);
            if ($places !== null) {
                $bundles[$bundle]['places'] = array_map(fn(array $place): array => $place + ['selectable' => false], $places);
                continue;
            }
            $bundles[$bundle]['rows'][] = $this->row($key, $now[$key] ?? null, $target[$key] ?? null);
        }
        foreach ($bundles as &$bundle) {
            $bundle['anyrows'] = (bool)$bundle['rows'];
        }
        return array_values($bundles);
    }

    /**
     * Compares a list that the adapter can show line by line.
     *
     * @param string $key
     * @param string|null $now
     * @param string|null $then
     * @return array[]|null places with their parts, null if the setting is no list
     */
    private function compared(string $key, ?string $now, ?string $then): ?array {
        $lines = $this->adapter->lines($key, $then);
        return $lines === null ? null : textdiff::lines((array)$this->adapter->lines($key, $now), $lines);
    }

    /**
     * One setting before and after.
     *
     * @param string $key
     * @param string|null $now
     * @param string|null $then
     * @return array
     */
    private function row(string $key, ?string $now, ?string $then): array {
        if (str_starts_with($key, 'file.')) {
            $missing = get_string('filemissing', 'local_rewind');
            $there = get_string($now !== null && $then !== null ? 'fileother' : 'filethere', 'local_rewind');
            $words = [$now === null ? $missing : get_string('filethere', 'local_rewind'), $then === null ? $missing : $there];
        } else {
            $words = [$this->describer->value($key, $now), $this->describer->value($key, $then)];
            if ($words[0] === $words[1]) {
                $words[1] .= ' ' . get_string('different', 'local_rewind');
            }
        }
        return ['name' => $this->describer->name($key), 'now' => $words[0], 'then' => $words[1]];
    }

    /**
     * The places where a text differs. Single places can only come back if both texts have the same format.
     *
     * @param array $now
     * @param array $target
     * @param string $key
     * @param string $format key of the format
     * @return array[]|null
     */
    private function places(array $now, array $target, string $key, string $format): ?array {
        $same = ($now[$format] ?? null) === ($target[$format] ?? null);
        $places = textdiff::places(
            (string)($now[$key] ?? ''),
            (string)($target[$key] ?? ''),
            (int)($target[$format] ?? FORMAT_HTML)
        );
        return $places === null ? null : array_map(fn(array $place): array => $place + [
            'id' => "$key#{$place['number']}",
            'selectable' => $this->plan && $same && count($places) > 1,
        ], $places);
    }

    /**
     * The texts as they looked. Cleaned, so that old scripts never run here.
     *
     * @return array[]
     */
    private function previews(): array {
        $previews = [];
        foreach ($this->adapter->texts() as $key => [$format, $area]) {
            $text = (string)($this->then[$key] ?? '');
            if (trim($text) === '') {
                continue;
            }
            $text = file_rewrite_pluginfile_urls(
                $text,
                'pluginfile.php',
                $this->context->id,
                'local_rewind',
                'snapshot',
                "{$this->snapshot->id}/$area"
            );
            $previews[] = [
                'name' => $this->describer->name($key),
                'html' => format_text($text, (int)$this->then[$format], ['context' => $this->context, 'noclean' => false]),
            ];
        }
        return $previews;
    }
}
