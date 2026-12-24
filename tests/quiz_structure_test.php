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

namespace local_rewind;

use local_rewind\local\adapter\quiz_structure;
use local_rewind\local\restorer;
use local_rewind\local\store;
use mod_quiz\quiz_settings;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(quiz_structure::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * Questions of a quiz come back as long as nobody has begun an attempt.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\adapter\quiz_structure
 * @covers     \local_rewind\observer
 */
final class quiz_structure_test extends \advanced_testcase {
    /** @var stdClass */
    private stdClass $quiz;

    /** @var stdClass[] */
    private array $questions;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $course->id, 'grade' => 10, 'sumgrades' => 0, 'questionsperpage' => 0,
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $context = \context_module::instance($this->quiz->cmid);
        $category = $generator->create_question_category(['contextid' => $context->id]);
        foreach (['Nile', 'Rhine', 'Amazon'] as $name) {
            $this->questions[] = $generator->create_question('truefalse', null, ['category' => $category->id, 'name' => $name]);
        }
        foreach ($this->questions as $page => $question) {
            quiz_add_quiz_question($question->id, $this->quiz, $page + 1, $page + 1);
        }
        $structure = $this->structure();
        $structure->add_random_questions(3, 1, [
            'filter' => ['category' => [
                'jointype' => \core_question\local\bank\condition::JOINTYPE_DEFAULT,
                'values' => [$category->id], 'filteroptions' => ['includesubcategories' => false],
            ]],
        ]);
        $structure = $this->structure();
        $structure->set_section_heading(array_values($structure->get_sections())[0]->id, 'Start');
        $structure->set_section_shuffle($structure->add_section_heading(3, 'End'), 1);
        $structure->create_grade_item($item = (object)['quizid' => $this->quiz->id, 'name' => 'Knowledge']);
        $structure = $this->structure();
        $structure->update_slot_grade_item($structure->get_slot_by_number(2), $item->id);
        $structure->update_slot_display_number($structure->get_slot_by_number(1)->id, 'A');
        $calculator = quiz_settings::create($this->quiz->id)->get_grade_calculator();
        $calculator->recompute_quiz_sumgrades();
        $calculator->update_quiz_maximum_grade(20);
    }

    /**
     * The structure as Moodle sees it.
     *
     * @return \mod_quiz\structure
     */
    private function structure(): \mod_quiz\structure {
        return quiz_settings::create($this->quiz->id)->get_structure();
    }

    /**
     * The structure straight from the database, without ids that a rebuilt quiz cannot keep.
     *
     * @return array
     */
    private function rows(): array {
        global $DB;
        return [
            $DB->get_records_sql(
                "SELECT s.slot, s.page, s.maxmark, s.requireprevious, s.displaynumber, i.name AS item, r.questionbankentryid,
                        t.filtercondition
                   FROM {quiz_slots} s
              LEFT JOIN {quiz_grade_items} i ON i.id = s.quizgradeitemid
              LEFT JOIN {question_references} r ON r.itemid = s.id AND r.component = 'mod_quiz' AND r.questionarea = 'slot'
              LEFT JOIN {question_set_references} t ON t.itemid = s.id AND t.component = 'mod_quiz' AND t.questionarea = 'slot'
                  WHERE s.quizid = ?
               ORDER BY s.slot",
                [$this->quiz->id]
            ),
            $DB->get_records('quiz_sections', ['quizid' => $this->quiz->id], '', 'firstslot, heading, shufflequestions'),
            $DB->get_fieldset_select('quiz_grade_items', 'name', 'quizid = ?', [$this->quiz->id]),
            $DB->get_record('quiz', ['id' => $this->quiz->id], 'grade, sumgrades'),
        ];
    }

    /**
     * Removes and changes questions.
     */
    private function spoil(): void {
        $structure = $this->structure();
        foreach ($structure->get_sections() as $section) {
            if ($section->firstslot > 1) {
                $structure->remove_section_heading($section->id);
            }
        }
        $structure = $this->structure();
        $structure->remove_slot(1);
        $structure = $this->structure();
        $structure->update_slot_maxmark($structure->get_slot_by_number(1), 7);
        $calculator = quiz_settings::create($this->quiz->id)->get_grade_calculator();
        $calculator->recompute_quiz_sumgrades();
        $calculator->update_quiz_maximum_grade(50);
    }

    public function test_structure_comes_back(): void {
        global $DB;
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $before = $this->rows();
        $this->assertCount(4, $before[0]);
        $this->assertCount(2, $before[1]);
        $this->spoil();
        $spoiled = $this->rows();
        $this->assertNotEquals($before, $spoiled);
        $this->assertSame('structure', store::latest($this->quiz->cmid)->source);

        $restorer = new restorer($snapshot);
        $plan = $restorer->plan();
        $this->assertSame([['structure'], []], [$plan->changes, $plan->kept]);
        $restorer->restore($plan->hash());
        $this->assertEquals($before, $this->rows());
        // Nothing is left behind for questions that are no longer in the quiz.
        $this->assertEquals(3, $DB->count_records('question_references', ['component' => 'mod_quiz']));
        $this->assertEquals(1, $DB->count_records('question_set_references', ['component' => 'mod_quiz']));

        $undo = store::before_restore($this->quiz->cmid);
        $restorer = new restorer($undo);
        $restorer->restore($restorer->plan()->hash());
        $this->assertEquals($spoiled, $this->rows());
    }

    public function test_readable(): void {
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $quiz = new quiz_structure(
            (object)['id' => $this->quiz->id, 'grade' => 20],
            \context_module::instance($this->quiz->cmid)
        );
        $text = implode("\n", $quiz->lines(json_decode(json_decode($snapshot->state, true)['structure'], true)));
        foreach (['A. Nile', '2. Rhine', 'Start', 'End', get_string('structurerandom', 'local_rewind')] as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }

    public function test_attempts_protect_the_questions(): void {
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $this->spoil();
        $spoiled = $this->rows();
        $course = get_course($this->quiz->course);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $GLOBALS['USER'];
        $this->setUser($student);
        $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($this->quiz->id, $student->id);
        $this->setUser($teacher);
        $plan = (new restorer($snapshot))->plan();
        $this->assertSame([[], ['structure' => 'structure']], [$plan->changes, $plan->kept]);
        // The questions of that time are still shown, but cannot be chosen.
        $cm = get_coursemodule_from_id('', $this->quiz->cmid, 0, false, MUST_EXIST);
        $renderer = $GLOBALS['PAGE']->get_renderer('core');
        $data = (new \local_rewind\output\version($snapshot, $cm))->export_for_template($renderer);
        $this->assertFalse($data['canrestore']);
        $this->assertNotEmpty($data['kept'][0]['places']);
        $this->assertEquals($spoiled, $this->rows());
    }

    public function test_changed_question_goes_back_to_its_version(): void {
        global $DB;
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $generator->update_question($this->questions[0], null, ['name' => 'Nile, wrong']);
        // The quiz was not touched, but students would see another question.
        $latest = store::latest($this->quiz->cmid);
        $this->assertGreaterThan($snapshot->id, $latest->id);
        $restorer = new restorer($snapshot);
        $restorer->restore($restorer->plan()->hash());
        $entry = get_question_bank_entry($this->questions[0]->id)->id;
        $this->assertEquals(1, $DB->get_field('question_references', 'version', ['questionbankentryid' => $entry]));
        $this->assertSame('Nile', $this->structure()->get_question_in_slot(1)->name);
    }

    public function test_question_of_a_missing_type_keeps_the_questions(): void {
        global $DB;
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $name = $DB->get_field('quiz', 'name', ['id' => $this->quiz->id]);
        $this->spoil();
        $DB->set_field('quiz', 'name', 'Oops', ['id' => $this->quiz->id]);
        $DB->set_field('question', 'qtype', 'gone', ['id' => $this->questions[0]->id]);
        $slots = $DB->get_records('quiz_slots', ['quizid' => $this->quiz->id]);
        $restorer = new restorer($snapshot);
        $plan = $restorer->restore($restorer->plan()->hash(), null, true);
        $this->assertSame(['structure' => 'questiontype'], $plan->kept);
        $this->assertSame($name, $DB->get_field('quiz', 'name', ['id' => $this->quiz->id]));
        $this->assertEquals($slots, $DB->get_records('quiz_slots', ['quizid' => $this->quiz->id]));
    }

    public function test_missing_question_and_missing_right(): void {
        global $DB;
        $snapshot = store::capture($this->quiz->cmid, 'edit');
        $this->spoil();
        $context = \context_module::instance($this->quiz->cmid);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/question:useall', CAP_PROHIBIT, $role, $context, true);
        assign_capability('moodle/question:usemine', CAP_PROHIBIT, $role, $context, true);
        $this->assertSame(['structure' => 'questionuse'], (new restorer($snapshot))->plan()->kept);
        question_delete_question($this->questions[0]->id);
        $this->assertSame(['structure' => 'questiongone'], (new restorer($snapshot))->plan()->kept);
    }
}
