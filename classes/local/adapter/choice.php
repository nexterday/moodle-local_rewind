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
 * Choice. An option that somebody has chosen never disappears.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class choice extends base {
    /**
     * Options in their order.
     *
     * @return stdClass[] id => id, text and maxanswers
     */
    private function options(): array {
        global $DB;
        return $DB->get_records('choice_options', ['choiceid' => $this->instance->id], 'id', 'id, text, maxanswers');
    }

    #[\Override]
    public function extra(): array {
        return ['options' => json_encode(array_values(array_map(fn(stdClass $option): array => [
            'id' => (int)$option->id, 'text' => (string)$option->text, 'limit' => (int)$option->maxanswers,
        ], $this->options())))];
    }

    #[\Override]
    public function bundle(string $key): string {
        return $key === 'instance.limitanswers' ? 'options' : $key;
    }

    #[\Override]
    public function lines(string $key, ?string $value): ?array {
        if ($key !== 'options') {
            return null;
        }
        return array_map(
            fn(array $option): string => $option['text'] . ($option['limit'] ? " ({$option['limit']})" : ''),
            json_decode((string)$value, true) ?: []
        );
    }

    #[\Override]
    public function same(string $key, ?string $a, ?string $b): bool {
        if ($key !== 'options') {
            return parent::same($key, $a, $b);
        }
        return $this->lines($key, $a) === $this->lines($key, $b);
    }

    #[\Override]
    public function order(): array {
        return [['instance.timeopen', 'instance.timeclose']];
    }

    /**
     * Options with answers.
     *
     * @return int[]
     */
    private function chosen(): array {
        global $DB;
        $ids = $DB->get_fieldset_sql('SELECT DISTINCT optionid FROM {choice_answers} WHERE choiceid = ?', [$this->instance->id]);
        return array_map('intval', $ids);
    }

    #[\Override]
    public function guards(array $now, array $then): array {
        $chosen = $this->chosen();
        if (!$chosen) {
            return [];
        }
        $guards = ['instance.allowmultiple' => 'hasanswers'];
        $ids = fn(array $state): array => array_column(json_decode($state['options'] ?? '[]', true), 'id');
        // Moodle shows options by their number. A deleted one would come back with a new number, at the end.
        $gone = array_diff($ids($then), $ids($now));
        if ($gone || array_diff($chosen, $ids($then))) {
            $guards += ['options' => 'hasanswers', 'instance.limitanswers' => 'hasanswers'];
        }
        return $guards;
    }

    #[\Override]
    public function effects(array $now, array $target): array {
        $effects = parent::effects($now, $target);
        if (!$now['instance.publish'] && $target['instance.publish'] && $target['instance.showresults'] && $this->chosen()) {
            $effects['instance.publish'] = 'names';
        }
        return $effects;
    }

    #[\Override]
    public function student_sources(): array {
        return [
            'answers' => [
                'from' => '{choice_answers} t', 'where' => 't.choiceid = :id', 'params' => ['id' => $this->instance->id],
            ],
        ] + parent::student_sources();
    }

    #[\Override]
    public function work(): int {
        global $DB;
        return $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {choice_answers} WHERE choiceid = ?',
            [$this->instance->id]
        );
    }

    #[\Override]
    public function completion_columns(): array {
        return ['completionsubmit'];
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $wanted = json_decode($target['options'], true);
        $present = array_keys($this->options());
        // With answers each option keeps its number. Without answers only the order counts.
        $ids = $this->chosen() ? array_column($wanted, 'id') : array_slice($present, 0, count($wanted));
        $data->option = array_column($wanted, 'text');
        $data->limit = array_column($wanted, 'limit');
        $data->optionid = array_map(fn(int $index): int => $ids[$index] ?? 0, array_keys($wanted));
        foreach (array_diff($present, $ids) as $surplus) {
            $data->option[] = '';
            $data->limit[] = 0;
            $data->optionid[] = $surplus;
        }
        $data->completionsubmit = (int)$target['instance.completionsubmit'];
    }
}
