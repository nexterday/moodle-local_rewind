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
    public function bundle(string $key): string {
        return match (true) {
            str_starts_with($key, 'file.feedback/') => 'feedback',
            str_starts_with($key, 'instance.review') => 'instance.review',
            default => $key,
        };
    }

    #[\Override]
    public function order(): array {
        return [
            ['instance.timeopen', 'instance.timeclose'],
            ['instance.timeopen', 'instance.duedate'],
            ['instance.duedate', 'instance.timeclose'],
        ];
    }

    #[\Override]
    public function label(string $key): ?string {
        $names = [
            'instance.review' => 'reviewoptionsheading', 'instance.reviewattempt' => 'theattempt',
            'instance.reviewoverallfeedback' => 'reviewoverallfeedback',
        ];
        $question = [
            'instance.reviewcorrectness' => 'whethercorrect', 'instance.reviewmaxmarks' => 'maxmarks',
            'instance.reviewmarks' => 'marks', 'instance.reviewspecificfeedback' => 'specificfeedback',
            'instance.reviewgeneralfeedback' => 'generalfeedback', 'instance.reviewrightanswer' => 'rightanswer',
        ];
        if (isset($names[$key])) {
            return get_string($names[$key], 'quiz');
        }
        return isset($question[$key]) ? get_string($question[$key], 'question') : null;
    }

    #[\Override]
    public function describe(string $key, ?string $value): ?string {
        if (str_starts_with($key, 'instance.review')) {
            $times = [
                'reviewduring' => 0x10000, 'reviewimmediately' => 0x01000, 'reviewopen' => 0x00100, 'reviewclosed' => 0x00010,
            ];
            $on = array_filter($times, fn(int $bit): bool => (bool)((int)$value & $bit));
            $words = array_map(fn(string $id): string => get_string($id, 'quiz'), array_keys($on));
            return implode('; ', $words) ?: get_string('never');
        }
        if ($key === 'feedback') {
            return implode(' | ', array_map(
                fn(array $row): string => format_float(100 * (float)$row['from'], 2, true, true) . '%: '
                    . shorten_text(trim(html_to_text($row['text'], 0, false)), 80),
                json_decode((string)$value, true) ?: []
            )) ?: get_string('empty', 'local_rewind');
        }
        return null;
    }

    #[\Override]
    public function effects(array $now, array $target): array {
        global $DB;
        $effects = parent::effects($now, $target);
        $differs = fn(string $key): bool => ($now[$key] ?? null) !== ($target[$key] ?? null);
        $open = "quiz = ? AND preview = 0 AND state IN ('inprogress', 'overdue')";
        if (
            ($differs('instance.timeclose') || $differs('instance.timelimit'))
            && $DB->record_exists_select('quiz_attempts', $open, [$this->instance->id])
        ) {
            $close = (int)($target['instance.timeclose'] ?? 0);
            if ($differs('instance.timeclose')) {
                $effects['instance.timeclose'] = $close && $close <= time() ? 'attemptsend' : 'attemptstime';
            }
            if ($differs('instance.timelimit')) {
                $effects['instance.timelimit'] = 'attemptstime';
            }
        }
        if ($differs('instance.grademethod') && $DB->record_exists('quiz_grades', ['quiz' => $this->instance->id])) {
            $effects['instance.grademethod'] = 'regrade';
        }
        return $effects;
    }

    #[\Override]
    public function student_sources(): array {
        $id = ['id' => $this->instance->id];
        $attempts = '{quiz_attempts} a ON a.uniqueid';
        return [
            'attempts' => [
                // Moodle deletes the previews of teachers whenever a quiz is saved, and plans anew when it looks at open attempts.
                'from' => '{quiz_attempts} t', 'where' => 't.quiz = :id AND t.preview = 0', 'params' => $id,
                'ignore' => ['timecheckstate'],
            ],
            'answers' => [
                'from' => "{question_attempts} t JOIN $attempts = t.questionusageid",
                'where' => 'a.quiz = :id AND a.preview = 0', 'params' => $id,
            ],
            'answersteps' => [
                'from' => "{question_attempt_steps} t JOIN {question_attempts} q ON q.id = t.questionattemptid
                           JOIN $attempts = q.questionusageid",
                'where' => 'a.quiz = :id AND a.preview = 0', 'params' => $id,
            ],
            'quizgrades' => [
                'from' => '{quiz_grades} t', 'where' => 't.quiz = :id', 'params' => $id, 'derived' => ['grade', 'timemodified'],
            ],
            'overrides' => ['from' => '{quiz_overrides} t', 'where' => 't.quiz = :id', 'params' => $id],
        ] + parent::student_sources();
    }

    #[\Override]
    public function work(): int {
        global $DB;
        return $DB->count_records('quiz_attempts', ['quiz' => $this->instance->id, 'preview' => 0]);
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
        $data->quizpassword = (string)$this->instance->password;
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
