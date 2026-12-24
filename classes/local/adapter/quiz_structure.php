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

use mod_quiz\quiz_settings;
use stdClass;

/**
 * Questions, pages, sections, marks and grade items of a quiz.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_structure {
    /**
     * Constructor.
     *
     * @param stdClass $quiz row of the quiz table
     * @param \context_module $context
     */
    public function __construct(
        /** @var stdClass row of the quiz table */
        private readonly stdClass $quiz,
        /** @var \context_module */
        private readonly \context_module $context,
    ) {
    }

    /**
     * The present structure.
     *
     * @return array
     */
    public function read(): array {
        global $DB;
        $params = ['context' => $this->context->id, 'component' => 'mod_quiz', 'area' => 'slot', 'quiz' => $this->quiz->id];
        $where = 'r.itemid = s.id AND r.usingcontextid = :context AND r.component = :component AND r.questionarea = :area';
        $slots = $DB->get_records_sql(
            "SELECT s.id, s.slot, s.page, s.maxmark, s.requireprevious, s.displaynumber, s.quizgradeitemid,
                    r.questionbankentryid, r.version
               FROM {quiz_slots} s
          LEFT JOIN {question_references} r ON $where
              WHERE s.quizid = :quiz
           ORDER BY s.slot",
            $params
        );
        $random = $DB->get_records_sql_menu(
            "SELECT s.slot, r.filtercondition
               FROM {quiz_slots} s
               JOIN {question_set_references} r ON $where
              WHERE s.quizid = :quiz
           ORDER BY s.slot",
            $params
        );
        $sections = $DB->get_records(
            'quiz_sections',
            ['quizid' => $this->quiz->id],
            'firstslot',
            'firstslot, heading, shufflequestions'
        );
        $items = $DB->get_records('quiz_grade_items', ['quizid' => $this->quiz->id], 'sortorder, id', 'id, name');
        $positions = array_flip(array_keys($items));
        $latest = $this->latest(array_filter(array_column($slots, 'questionbankentryid')));
        return [
            'grade' => $this->quiz->grade,
            'slots' => array_values(array_map(fn(stdClass $slot): array => [
                'slot' => $slot->slot, 'page' => $slot->page, 'maxmark' => $slot->maxmark,
                'requireprevious' => $slot->requireprevious, 'displaynumber' => $slot->displaynumber,
                'entry' => $slot->questionbankentryid, 'version' => $slot->version,
                // The version students get now, also if the quiz always uses the newest one.
                'effective' => $slot->version ?? $latest[$slot->questionbankentryid] ?? null,
                'item' => $positions[$slot->quizgradeitemid] ?? null,
            ], $slots)),
            'random' => $random,
            'sections' => array_values(array_map(fn(stdClass $section): array => (array)$section, $sections)),
            'items' => array_column($items, 'name'),
        ];
    }

    /**
     * Newest usable versions of questions.
     *
     * @param int[] $entries question bank entries
     * @return int[] entry => version
     */
    private function latest(array $entries): array {
        global $DB;
        if (!$entries) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($entries));
        return $DB->get_records_sql_menu(
            "SELECT questionbankentryid, MAX(version)
               FROM {question_versions}
              WHERE questionbankentryid $insql AND status <> 'draft'
           GROUP BY questionbankentryid",
            $params
        );
    }

    /**
     * Whether two structures give students the same quiz.
     *
     * A question that is fixed to the newest version and one that always uses the newest version are the same today.
     *
     * @param array $a
     * @param array $b
     * @return bool
     */
    public static function same(array $a, array $b): bool {
        $plain = function (array $structure): array {
            foreach ($structure['slots'] as &$slot) {
                unset($slot['version']);
                $slot = array_map(fn($value): string => (string)$value, $slot);
            }
            $structure['random'] = array_map(fn(string $json) => json_decode($json, true), $structure['random'] ?? []);
            $structure['grade'] = (float)$structure['grade'];
            return $structure;
        };
        return $plain($a) == $plain($b);
    }

    /**
     * Why a structure cannot come back.
     *
     * @param array $then
     * @return string|null reason, null if it can
     */
    public function obstacle(array $then): ?string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        if (quiz_has_attempts($this->quiz->id)) {
            return 'structure';
        }
        if (!has_capability('mod/quiz:manage', $this->context)) {
            return 'locked';
        }
        foreach ($then['slots'] as $slot) {
            if (!$slot['entry']) {
                $filter = json_decode($then['random'][$slot['slot']] ?? '', true);
                $reason = $this->category_obstacle((int)($filter['filter']['category']['values'][0] ?? 0));
            } else {
                $question = $this->question($slot);
                $reason = match (true) {
                    !$question => 'questiongone',
                    !\question_bank::is_qtype_installed($question->qtype) => 'questiontype',
                    !question_has_capability_on($question->id, 'use') => 'questionuse',
                    default => null,
                };
            }
            if ($reason) {
                return $reason;
            }
        }
        return null;
    }

    /**
     * Why random questions of a category cannot be used.
     *
     * @param int $categoryid
     * @return string|null
     */
    private function category_obstacle(int $categoryid): ?string {
        global $DB;
        $contextid = $DB->get_field('question_categories', 'contextid', ['id' => $categoryid]);
        $context = $contextid ? \context::instance_by_id($contextid, IGNORE_MISSING) : null;
        if (!$context) {
            return 'questiongone';
        }
        return has_capability('moodle/question:useall', $context) ? null : 'questionuse';
    }

    /**
     * The question of a slot.
     *
     * @param array $slot
     * @return stdClass|null id, name and qtype
     */
    private function question(array $slot): ?stdClass {
        global $DB;
        return $DB->get_record_sql(
            'SELECT q.id, q.name, q.qtype
               FROM {question} q
               JOIN {question_versions} v ON v.questionid = q.id
              WHERE v.questionbankentryid = ? AND v.version = ?',
            [(int)$slot['entry'], (int)$slot['effective']]
        ) ?: null;
    }

    /**
     * A structure in words, one line for each section and question.
     *
     * @param array $structure
     * @return string[]
     */
    public function lines(array $structure): array {
        $lines = [get_string('structuregrade', 'local_rewind', format_float((float)$structure['grade'], 2, true, true))];
        $sections = array_column($structure['sections'], null, 'firstslot');
        foreach ($structure['slots'] as $slot) {
            $section = $sections[$slot['slot']] ?? null;
            if ($section && (string)$section['heading'] !== '') {
                $lines[] = get_string('structuresection', 'local_rewind', $section['heading']);
            }
            if ($section && $section['shufflequestions']) {
                $lines[] = get_string('structureshuffle', 'local_rewind');
            }
            $random = !$slot['entry'];
            $name = $random ? get_string('structurerandom', 'local_rewind') : $this->question($slot)->name ?? get_string('deleted');
            $line = get_string('structureslot', 'local_rewind', [
                'number' => $slot['displaynumber'] ?? $slot['slot'], 'name' => $name, 'page' => $slot['page'],
                'mark' => format_float((float)$slot['maxmark'], 2, true, true),
            ]);
            if (!$random) {
                $line .= ', ' . get_string('structureversion', 'local_rewind', $slot['effective']);
            }
            if ($slot['requireprevious']) {
                $line .= ', ' . get_string('structurerequires', 'local_rewind');
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * Rebuilds the structure through the functions of the quiz. Only for a quiz without attempts.
     *
     * @param array $then
     */
    public function restore(array $then): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $structure = quiz_settings::create($this->quiz->id)->get_structure();
        $structure->check_can_be_edited();
        foreach ($DB->get_records_select('quiz_sections', 'quizid = ? AND firstslot > 1', [$this->quiz->id]) as $section) {
            $structure->remove_section_heading($section->id);
        }
        for ($number = $DB->count_records('quiz_slots', ['quizid' => $this->quiz->id]); $number > 0; $number--) {
            // A structure keeps its last question in memory after removing it, so each step needs a new one.
            quiz_settings::create($this->quiz->id)->get_structure()->remove_slot($number);
        }
        $this->add_slots($then);
        $items = $this->restore_items($then['items'] ?? []);
        $this->finish_slots($then, $items);
        $this->restore_sections($then['sections']);

        $calculator = quiz_settings::create($this->quiz->id)->get_grade_calculator();
        $calculator->recompute_quiz_sumgrades();
        $calculator->update_quiz_maximum_grade((float)$then['grade']);
    }

    /**
     * Adds the questions in their order.
     *
     * @param array $then
     */
    private function add_slots(array $then): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $this->quiz->id], '*', MUST_EXIST);
        $quiz->cmid = $this->context->instanceid;
        foreach ($then['slots'] as $slot) {
            if ($slot['entry']) {
                quiz_add_quiz_question($this->question($slot)->id, $quiz, (int)$slot['page'], $slot['maxmark']);
            } else {
                $filter = json_decode($then['random'][$slot['slot']], true);
                quiz_settings::create($quiz->id)->get_structure()->add_random_questions((int)$slot['page'], 1, $filter);
            }
        }
    }

    /**
     * Brings back the names of the grade items.
     *
     * @param string[] $names
     * @return int[] position => id
     */
    private function restore_items(array $names): array {
        global $DB;
        $structure = quiz_settings::create($this->quiz->id)->get_structure();
        $records = $DB->get_records('quiz_grade_items', ['quizid' => $this->quiz->id], 'sortorder, id');
        $ids = array_map('intval', array_keys($records));
        foreach (array_slice($ids, count($names)) as $id) {
            $structure->delete_grade_item($id);
        }
        $ids = array_slice($ids, 0, count($names));
        foreach ($names as $position => $name) {
            if (isset($ids[$position])) {
                $structure->update_grade_item((object)['id' => $ids[$position], 'name' => $name]);
                continue;
            }
            $item = (object)['quizid' => $this->quiz->id, 'name' => $name];
            $structure->create_grade_item($item);
            $ids[$position] = (int)$item->id;
        }
        return $ids;
    }

    /**
     * Sets what can only be set once a question is in the quiz.
     *
     * @param array $then
     * @param int[] $items position => id of the grade item
     */
    private function finish_slots(array $then, array $items): void {
        $structure = quiz_settings::create($this->quiz->id)->get_structure();
        $latest = $this->latest(array_filter(array_column($then['slots'], 'entry')));
        foreach ($then['slots'] as $old) {
            $slot = $structure->get_slot_by_number((int)$old['slot']);
            $structure->update_slot_maxmark($slot, (float)$old['maxmark']);
            if ($old['requireprevious']) {
                $structure->update_question_dependency($slot->id, 1);
            }
            if ($old['displaynumber'] !== null) {
                $structure->update_slot_display_number($slot->id, $old['displaynumber']);
            }
            if ($old['item'] !== null && isset($items[$old['item']])) {
                $structure->update_slot_grade_item($slot, $items[$old['item']]);
            }
            // A question that has a newer version since then is fixed to the one the quiz had.
            if ($old['entry'] && ($old['version'] !== null || $old['effective'] != ($latest[$old['entry']] ?? null))) {
                $structure->update_slot_version($slot->id, (int)$old['effective']);
            }
        }
    }

    /**
     * Brings back the sections. The quiz always has a first one.
     *
     * @param array[] $sections
     */
    private function restore_sections(array $sections): void {
        global $DB;
        $structure = quiz_settings::create($this->quiz->id)->get_structure();
        foreach ($sections as $section) {
            $first = (int)$section['firstslot'];
            if ($first <= 1) {
                $id = $DB->get_field('quiz_sections', 'id', ['quizid' => $this->quiz->id, 'firstslot' => $first ?: 1], MUST_EXIST);
                $structure->set_section_heading($id, (string)$section['heading']);
            } else {
                $page = $DB->get_field('quiz_slots', 'page', ['quizid' => $this->quiz->id, 'slot' => $first], MUST_EXIST);
                $id = $structure->add_section_heading((int)$page, (string)$section['heading']);
            }
            $structure->set_section_shuffle($id, (int)$section['shufflequestions']);
        }
    }
}
