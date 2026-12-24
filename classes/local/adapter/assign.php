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

use local_rewind\local\secrets;
use stdClass;

/**
 * Assignment.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign extends base {
    #[\Override]
    protected function ignored(): array {
        // Set while students work or graders grade, not in the settings.
        return ['nosubmissions', 'revealidentities'];
    }

    #[\Override]
    public function extra(): array {
        global $DB;
        $plugins = [];
        $rows = $DB->get_records('assign_plugin_config', ['assignment' => $this->instance->id], 'subtype, plugin, name');
        foreach ($rows as $row) {
            if (secrets::is_secret($row->name)) {
                continue;
            }
            $plugins["plugin.{$row->subtype}_{$row->plugin}"][$row->name] = (string)$row->value;
        }
        // The options of a type that is switched off have no effect.
        $enabled = array_filter($plugins, fn(array $config): bool => !empty($config['enabled']));
        return array_map(fn(array $config): string => json_encode($config), $enabled);
    }

    #[\Override]
    public function areas(): array {
        return parent::areas() + [
            'introattachment' => ['mod_assign', 'introattachment', 0],
            'activityattachment' => ['mod_assign', 'activityattachment', 0],
        ];
    }

    #[\Override]
    public function texts(): array {
        return parent::texts() + ['instance.activity' => ['instance.activityformat', 'activityattachment']];
    }

    #[\Override]
    public function order(): array {
        return [
            ['instance.allowsubmissionsfromdate', 'instance.duedate'],
            ['instance.allowsubmissionsfromdate', 'instance.cutoffdate'],
            ['instance.duedate', 'instance.cutoffdate'],
            ['instance.duedate', 'instance.gradingduedate'],
        ];
    }

    #[\Override]
    public function describe(string $key, ?string $value): ?string {
        if (!str_starts_with($key, 'plugin.')) {
            return null;
        }
        if ($value === null) {
            return get_string('no');
        }
        $config = array_diff_key(json_decode($value, true), ['enabled' => 1]);
        $options = array_map(fn(string $name): string => "$name: {$config[$name]}", array_keys($config));
        return get_string('yes') . ($options ? ' (' . shorten_text(implode(', ', $options), 200) . ')' : '');
    }

    #[\Override]
    public function student_sources(): array {
        $id = ['id' => $this->instance->id];
        $sources = [
            'submissions' => [
                // Moodle adds a row as soon as somebody opens the assignment.
                'from' => '{assign_submission} t', 'where' => 't.assignment = :id', 'params' => $id,
                'shown' => "t.latest = 1 AND t.status <> 'new'",
            ],
            'marking' => ['from' => '{assign_grades} t', 'where' => 't.assignment = :id', 'params' => $id],
            'flags' => ['from' => '{assign_user_flags} t', 'where' => 't.assignment = :id', 'params' => $id],
            'identities' => ['from' => '{assign_user_mapping} t', 'where' => 't.assignment = :id', 'params' => $id],
            'overrides' => ['from' => '{assign_overrides} t', 'where' => 't.assignid = :id', 'params' => $id],
            'comments' => [
                'from' => '{comments} t', 'where' => 't.contextid = :context', 'params' => ['context' => $this->context->id],
            ],
            'files' => [
                'from' => '{files} t',
                'where' => "t.contextid = :context
                            AND (t.component LIKE 'assignsubmission%' OR t.component LIKE 'assignfeedback%')",
                'params' => ['context' => $this->context->id],
            ],
        ];
        // Tables of the types that come with Moodle.
        $tables = ['assignsubmission_onlinetext', 'assignsubmission_file', 'assignfeedback_comments', 'assignfeedback_file'];
        foreach ($tables as $table) {
            $sources[$table] = ['from' => "{{$table}} t", 'where' => 't.assignment = :id', 'params' => $id];
        }
        return $sources + parent::student_sources();
    }

    #[\Override]
    public function work(): int {
        global $DB;
        return $DB->count_records_select(
            'assign_submission',
            "assignment = ? AND latest = 1 AND status <> 'new'",
            [$this->instance->id]
        );
    }

    #[\Override]
    public function completion_columns(): array {
        return ['completionsubmit'];
    }

    #[\Override]
    public function guards(array $now, array $then): array {
        global $DB;
        $guards = [];
        if ($DB->record_exists_select('assign_grades', 'assignment = ? AND grade >= 0', [$this->instance->id])) {
            foreach (['grade', 'markercount', 'optionalmarkercount', 'multimarkmethod', 'multimarkrounding'] as $column) {
                $guards["instance.$column"] = 'hasgrades';
            }
            $guards += array_fill_keys($this->switched_on('assignfeedback', $now, $then), 'inuse');
        }
        $used = array_filter($this->switched_on('assignsubmission', $now, $then), [$this, 'has_work']);
        return $guards + array_fill_keys($used, 'inuse');
    }

    /**
     * Types that are on now and were off then. Switching them off can hide work.
     *
     * @param string $subtype
     * @param array $now
     * @param array $then
     * @return string[] state keys
     */
    private function switched_on(string $subtype, array $now, array $then): array {
        return array_filter(
            array_keys(array_diff_key($now, $then)),
            fn(string $key): bool => str_starts_with($key, "plugin.{$subtype}_")
        );
    }

    /**
     * Whether students may have handed in something of a submission type. In doubt the answer is yes.
     *
     * @param string $key state key
     * @return bool
     */
    private function has_work(string $key): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $submissions = $DB->get_records('assign_submission', ['assignment' => $this->instance->id]);
        if (!$submissions) {
            return false;
        }
        $type = substr($key, strlen('plugin.assignsubmission_'));
        $plugin = (new \assign($this->context, null, null))->get_submission_plugin_by_type($type);
        // Types without an own answer inherit "always empty", and comments have no submission to look at.
        if (
            !$plugin || !$plugin->allow_submissions()
            || (new \ReflectionMethod($plugin, 'is_empty'))->class === \assign_plugin::class
        ) {
            return true;
        }
        foreach ($submissions as $submission) {
            if (!$plugin->is_empty($submission)) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function same(string $key, ?string $a, ?string $b): bool {
        if ($key === 'instance.markercount') {
            // Moodle saves "no value" as one marker.
            return max(1, (int)$a) === max(1, (int)$b);
        }
        return parent::same($key, $a, $b);
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $data->introattachments = $drafts['introattachment'];
        $data->activityeditor = [
            'text' => (string)$target['instance.activity'],
            'format' => $target['instance.activityformat'],
            'itemid' => $drafts['activityattachment'],
        ];
    }

    #[\Override]
    public function finish(array $target): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($this->context, null, null);
        foreach (array_merge($assign->get_submission_plugins(), $assign->get_feedback_plugins()) as $plugin) {
            $key = "plugin.{$plugin->get_subtype()}_{$plugin->get_type()}";
            if (!isset($target[$key])) {
                if ($plugin->get_config('enabled')) {
                    $plugin->disable();
                }
                continue;
            }
            $config = json_decode($target[$key], true);
            foreach ($config as $name => $value) {
                $plugin->set_config($name, $value);
            }
            $where = ['assignment' => $this->instance->id, 'subtype' => $plugin->get_subtype(), 'plugin' => $plugin->get_type()];
            foreach ($DB->get_records('assign_plugin_config', $where, '', 'id, name') as $row) {
                if (!array_key_exists($row->name, $config) && !secrets::is_secret($row->name)) {
                    $DB->delete_records('assign_plugin_config', ['id' => $row->id]);
                }
            }
        }
    }
}
