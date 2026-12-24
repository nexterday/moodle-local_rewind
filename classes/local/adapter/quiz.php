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
 * Quiz. Questions, marks and the maximum grade are watched, but never restored.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz extends base {
    #[\Override]
    protected function ignored(): array {
        // The sum of marks is part of the structure.
        return ['sumgrades', 'grade'];
    }

    /**
     * Overall feedback, highest grade first.
     *
     * @return stdClass[]
     */
    private function feedback(): array {
        global $DB;
        return array_values($DB->get_records('quiz_feedback', ['quizid' => $this->instance->id], 'mingrade DESC'));
    }

    #[\Override]
    public function extra(): array {
        $grade = (float)$this->instance->grade;
        $feedback = array_map(fn(stdClass $row): array => [
            'text' => $row->feedbacktext,
            'format' => (int)$row->feedbacktextformat,
            // A share of the maximum grade, so that it stays right if the maximum changes.
            'from' => $grade > 0 ? sprintf('%.10F', $row->mingrade / $grade) : '0',
        ], $this->feedback());
        return ['feedback' => json_encode($feedback), 'structure' => json_encode($this->structure())];
    }

    /**
     * Questions, sections, marks and the maximum grade.
     *
     * @return array
     */
    private function structure(): array {
        global $DB;
        $params = ['context' => $this->context->id, 'component' => 'mod_quiz', 'area' => 'slot', 'quiz' => $this->instance->id];
        $where = 'r.itemid = s.id AND r.usingcontextid = :context AND r.component = :component AND r.questionarea = :area';
        $slots = $DB->get_records_sql(
            "SELECT s.id, s.slot, s.page, s.maxmark, s.requireprevious, s.displaynumber, r.questionbankentryid, r.version
               FROM {quiz_slots} s
          LEFT JOIN {question_references} r ON $where
              WHERE s.quizid = :quiz
           ORDER BY s.slot",
            $params
        );
        $sets = $DB->get_records_sql_menu(
            "SELECT s.slot, r.filtercondition
               FROM {quiz_slots} s
               JOIN {question_set_references} r ON $where
              WHERE s.quizid = :quiz
           ORDER BY s.slot",
            $params
        );
        $sections = $DB->get_records(
            'quiz_sections',
            ['quizid' => $this->instance->id],
            'firstslot',
            'firstslot, heading, shufflequestions'
        );
        return [
            'grade' => $this->instance->grade,
            'slots' => array_map(fn(stdClass $slot): array => array_slice((array)$slot, 1), array_values($slots)),
            'random' => $sets,
            'sections' => array_values($sections),
        ];
    }

    #[\Override]
    public function areas(): array {
        $areas = parent::areas();
        foreach ($this->feedback() as $index => $row) {
            $areas["feedback/$index"] = ['mod_quiz', 'feedback', (int)$row->id];
        }
        return $areas;
    }

    #[\Override]
    public function completion_columns(): array {
        return ['completionattemptsexhausted', 'completionminattempts'];
    }

    #[\Override]
    public function same(string $key, ?string $a, ?string $b): bool {
        if ($key !== 'feedback' || $a === null || $b === null) {
            return parent::same($key, $a, $b);
        }
        // Moodle rounds the boundaries when the maximum grade changes.
        $round = fn(string $json): array => array_map(
            fn(array $row): array => ['from' => round((float)$row['from'], 4)] + $row,
            json_decode($json, true)
        );
        return $round($a) == $round($b);
    }

    #[\Override]
    public function guards(array $now, array $then): array {
        return ['structure' => 'structure'];
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $data->grade = $this->instance->grade + 0;
        $data->quizpassword = (string)$target['instance.password'];
        $data->feedbacktext = [];
        $data->feedbackboundaries = [];
        foreach (json_decode($target['feedback'], true) as $index => $row) {
            $data->feedbacktext[$index] = [
                'text' => $row['text'],
                'format' => $row['format'],
                'itemid' => $drafts["feedback/$index"] ?? file_get_unused_draft_itemid(),
            ];
            $data->feedbackboundaries[$index] = (float)$row['from'] * $data->grade;
        }
        if (!$data->feedbacktext) {
            $data->feedbacktext[0] = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()];
        }
        unset($data->repaginatenow);
        $data->completionminattemptsenabled = (int)!empty($target['instance.completionminattempts']);
    }
}
