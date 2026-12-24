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

use local_rewind\local\form;
use local_rewind\local\references;
use local_rewind\local\restorer;
use local_rewind\local\selection;
use local_rewind\local\store;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(restorer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\plan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\assign::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(references::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(selection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\studentdata::class)]
/**
 * Undo brings back what the teacher changed and leaves student data alone.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\restorer
 * @covers     \local_rewind\local\store
 * @covers     \local_rewind\local\state
 * @covers     \local_rewind\local\form
 * @covers     \local_rewind\local\plan
 * @covers     \local_rewind\local\adapter\base
 * @covers     \local_rewind\local\adapter\page
 * @covers     \local_rewind\local\adapter\assign
 * @covers     \local_rewind\local\adapter\quiz
 * @covers     \local_rewind\observer
 * @covers     \local_rewind\local\references
 * @covers     \local_rewind\local\selection
 * @covers     \local_rewind\local\studentdata
 */
final class restorer_test extends \advanced_testcase {
    /** @var string[] Every table with work or results of students in the three activities. */
    private const STUDENTTABLES = [
        'assign_submission', 'assign_grades', 'assign_user_flags', 'assign_user_mapping', 'assign_overrides',
        'assignsubmission_onlinetext', 'assignsubmission_file', 'assignfeedback_comments', 'comments',
        'quiz_attempts', 'quiz_grades', 'quiz_overrides', 'question_usages', 'question_attempts', 'question_attempt_steps',
        'question_attempt_step_data', 'grade_grades', 'course_modules_completion', 'course_modules_viewed',
    ];

    /** @var stdClass */
    private stdClass $course;

    /** @var stdClass */
    private stdClass $teacher;

    /** @var stdClass[] */
    private array $students;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Observers that wait for the commit only run without the transaction around the test.
        $this->preventResetByRollback();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->students = [
            $generator->create_and_enrol($this->course, 'student'),
            $generator->create_and_enrol($this->course, 'student'),
        ];
        $this->setUser($this->teacher);
    }

    /**
     * Saves an activity the way the settings page does.
     *
     * @param int $cmid
     * @param callable $change gets the form data
     */
    private function edit(int $cmid, callable $change): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        $this->setUser($this->teacher);
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        [$cm, , , $data] = get_moduleinfo_data($cm, $this->course);
        $data->update = $cmid;
        $form = new form($cm, $this->course, $data);
        $data = $form->data();
        foreach (['introeditor', 'activityeditor'] as $editor) {
            // A browser sends an empty text and a format, never null.
            if (isset($data->$editor)) {
                $data->{$editor}['text'] = (string)$data->{$editor}['text'];
                $data->{$editor}['format'] ??= FORMAT_HTML;
            }
        }
        $change($data);
        update_moduleinfo($cm, $data, $this->course);
    }

    /**
     * The settings and files of an activity straight from the database, without the code under test.
     *
     * The quiz leaves the files of replaced feedback behind whenever it is saved, so only files in use count.
     *
     * @param int $cmid
     * @return array
     */
    private function teacher_data(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('', $cmid);
        $instance = (array)$DB->get_record($cm->modname, ['id' => $cm->instance]);
        unset($instance['timemodified'], $instance['revision']);
        $item = ['itemmodule' => $cm->modname, 'iteminstance' => $cm->instance];
        $data = [
            'instance' => $instance,
            'cm' => (array)$DB->get_record('course_modules', ['id' => $cmid]),
            'grade' => $DB->get_records('grade_items', $item, 'id', 'id, categoryid, grademax, grademin, gradepass, scaleid'),
            'tags' => array_values(\core_tag_tag::get_item_tags_array('core', 'course_modules', $cmid)),
            'config' => $DB->get_records_menu(
                'assign_plugin_config',
                ['assignment' => $cm->modname === 'assign' ? $cm->instance : 0],
                'subtype, plugin, name',
                $DB->sql_concat('subtype', "'_'", 'plugin', "'_'", 'name') . ' AS k, value'
            ),
            'feedback' => array_values($DB->get_records(
                'quiz_feedback',
                ['quizid' => $cm->modname === 'quiz' ? $cm->instance : 0],
                'mingrade',
                'mingrade, maxgrade, feedbacktext, feedbacktextformat'
            )),
            'slots' => $cm->modname === 'quiz' ? $DB->get_records('quiz_slots', ['quizid' => $cm->instance], 'id') : [],
            'files' => $DB->get_fieldset_sql(
                "SELECT " . $DB->sql_concat('filearea', 'filepath', 'filename', "' '", 'contenthash') . "
                   FROM {files}
                  WHERE contextid = ? AND component = ? AND filename <> '.'
                        AND (filearea <> 'feedback' OR itemid IN (SELECT id FROM {quiz_feedback}))
               ORDER BY filearea, filepath, filename",
                [\context_module::instance($cmid)->id, "mod_{$cm->modname}"]
            ),
        ];
        return $data;
    }

    /**
     * Every row and file that belongs to students.
     *
     * @return array
     */
    private function student_data(): array {
        global $DB;
        $data = [];
        foreach (self::STUDENTTABLES as $table) {
            $data[$table] = $DB->get_records($table, null, 'id');
        }
        $data['files'] = $DB->get_records_select(
            'files',
            "component LIKE 'assignsubmission%' OR component LIKE 'assignfeedback%' OR component = 'question'",
            null,
            'id'
        );
        return $data;
    }

    /**
     * Goes back to a snapshot as the teacher.
     *
     * @param stdClass $snapshot
     * @return \local_rewind\local\plan
     */
    private function undo(stdClass $snapshot): \local_rewind\local\plan {
        $this->setUser($this->teacher);
        $restorer = new restorer($snapshot);
        return $restorer->restore($restorer->plan()->hash(), null, true);
    }

    /**
     * A draft area with one file.
     *
     * @param string $filename
     * @param string $content
     * @param int|null $itemid
     * @return int
     */
    private function draft(string $filename, string $content, ?int $itemid = null): int {
        $itemid ??= file_get_unused_draft_itemid();
        $record = [
            'contextid' => \context_user::instance($this->teacher->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $itemid, 'filepath' => '/', 'filename' => $filename,
        ];
        $storage = get_file_storage();
        $old = $storage->get_file($record['contextid'], 'user', 'draft', $itemid, '/', $filename);
        if ($old) {
            $old->delete();
        }
        $storage->create_file_from_string($record, $content);
        return $itemid;
    }

    /**
     * An assignment with two submissions, a file, a grade with a comment, an override and an extension.
     *
     * @return int course module id
     */
    private function assignment_in_use(): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_assign');
        $assign = $generator->create_instance([
            'course' => $this->course->id, 'name' => 'Essay', 'intro' => '<p>Write about rivers.</p>', 'grade' => 100,
            'duedate' => 1800000000, 'cutoffdate' => 1800100000, 'gradepass' => 50,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_onlinetext_wordlimit_enabled' => 1,
            'assignsubmission_onlinetext_wordlimit' => 500, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 3, 'assignsubmission_file_maxsizebytes' => 1048576,
            'assignsubmission_file_filetypes' => '.txt,.pdf', 'assignfeedback_comments_enabled' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1, 'completionview' => 1,
        ]);
        // The generator skips what the settings page always saves, such as the hidden options of submission comments.
        $this->edit((int)$assign->cmid, fn(stdClass $data) => $data);
        $count = $DB->count_records('local_rewind_snapshot');
        $this->edit((int)$assign->cmid, fn(stdClass $data) => $data);
        $this->assertEquals($count, $DB->count_records('local_rewind_snapshot'), 'Saving without a change is not a version.');
        foreach ($this->students as $student) {
            $generator->create_submission([
                'userid' => $student->id, 'cmid' => $assign->cmid, 'onlinetext' => "Text of {$student->id}",
                'file' => 'mod/assign/feedback/editpdf/tests/fixtures/submission.txt',
            ]);
        }
        [$course, $cm] = get_course_and_cm_from_cmid($assign->cmid);
        (new \completion_info($course))->set_module_viewed($cm, $this->students[0]->id);
        $generator->create_override(['assignid' => $assign->id, 'userid' => $this->students[0]->id, 'duedate' => 1800050000]);
        $generator->create_extension([
            'cmid' => $assign->cmid, 'userid' => $this->students[1]->id, 'extensionduedate' => 1800200000,
        ]);
        $this->setUser($this->teacher);
        $object = new \assign(\context_module::instance($assign->cmid), $cm, $course);
        $object->save_grade($this->students[0]->id, (object)[
            'grade' => 73.5, 'attemptnumber' => -1, 'addattempt' => 0, 'workflowstate' => '', 'applytoall' => 0,
            'assignfeedbackcomments_editor' => ['text' => 'Good work', 'format' => FORMAT_HTML],
        ]);
        $this->assertEquals(2, $DB->count_records('assignsubmission_file'));
        $this->assertEquals(1, $DB->count_records('assignfeedback_comments'));
        $this->assertGreaterThan(0, $DB->count_records('course_modules_completion'));
        return (int)$assign->cmid;
    }

    /**
     * A quiz with three questions, two finished attempts of one student, an open one of another and an override.
     *
     * @return int course module id
     */
    private function quiz_in_use(): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = $generator->create_instance([
            'course' => $this->course->id, 'name' => 'Rivers', 'intro' => '<p>Three questions.</p>',
            'grade' => 30, 'sumgrades' => 3,
            'grademethod' => QUIZ_GRADEHIGHEST, 'attempts' => 0, 'timelimit' => 3600, 'timeclose' => 1900000000,
            'quizpassword' => 'delta', 'preferredbehaviour' => 'deferredfeedback', 'gradepass' => 15,
            'feedbacktext' => [
                ['text' => 'Excellent', 'format' => FORMAT_HTML, 'itemid' => $this->draft('star.png', 'star')],
                ['text' => 'Try again', 'format' => FORMAT_HTML, 'itemid' => 0],
            ],
            'feedbackboundaries' => ['33.33333%'],
        ]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        for ($i = 0; $i < 3; $i++) {
            quiz_add_quiz_question($questions->create_question('truefalse', null, ['category' => $category->id])->id, $quiz);
        }
        $generator->create_override(['quiz' => $quiz->id, 'userid' => $this->students[1]->id, 'timelimit' => 7200]);
        $answers = [[$this->students[0], 1, true], [$this->students[0], 3, true], [$this->students[1], 2, false]];
        foreach ($answers as [$student, $right, $finish]) {
            $this->setUser($student);
            $attempt = $generator->create_attempt($quiz->id, $student->id);
            $responses = [];
            foreach ([1, 2, 3] as $slot) {
                $responses[$slot] = $slot <= $right ? 'True' : 'False';
            }
            $generator->submit_responses($attempt->id, $responses, false, $finish);
        }
        $this->setUser($this->teacher);
        $this->assertEquals(3, $DB->count_records('quiz_attempts'));
        $this->assertEquals(30, $DB->get_field('quiz_grades', 'grade', ['userid' => $this->students[0]->id]));
        return (int)$quiz->cmid;
    }

    public function test_page_with_files_and_views(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'name' => 'Week 1', 'intro' => '<p>Intro</p>',
            'content' => '<p>Old <img src="@@PLUGINFILE@@/river.png" alt="River"></p>',
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1, 'tags' => ['water', 'maps'],
        ]);
        $where = ['contextid' => \context_module::instance($page->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/sub/', 'filename' => 'river.png'];
        get_file_storage()->create_file_from_string($where, 'old picture');
        $this->setUser($this->students[0]);
        [$course, $cm] = get_course_and_cm_from_cmid($page->cmid);
        page_view($page, $course, $cm, \context_module::instance($cm->id));
        $this->assertEquals(1, $DB->count_records('course_modules_completion', ['completionstate' => COMPLETION_COMPLETE]));

        $before = $this->teacher_data($page->cmid);
        $students = $this->student_data();
        $this->edit($page->cmid, function (stdClass $data): void {
            $data->name = 'Weak 1';
            $data->introeditor['text'] = 'Gone';
            $data->page = ['text' => 'Overwritten', 'format' => FORMAT_PLAIN, 'itemid' => $this->draft('other.png', 'new')];
            $data->printlastmodified = 0;
            $data->visible = 0;
            $data->tags = ['fire'];
        });
        $after = $this->teacher_data($page->cmid);
        $this->assertNotEquals($before, $after);

        [$latest, $first] = array_values(store::history($page->cmid));
        $this->assertSame('edit', $latest->source);
        $this->assertEquals($this->teacher->id, $latest->userid);
        $plan = $this->undo($first);
        $this->assertSame([], $plan->kept);
        $this->assertEquals($before, $this->teacher_data($page->cmid));
        $this->assertEquals($students, $this->student_data());

        // The undo can be undone.
        $this->undo($latest);
        $this->assertEquals($after, $this->teacher_data($page->cmid));
        $this->assertEquals($students, $this->student_data());
    }

    public function test_assignment_with_submissions_and_grades(): void {
        $cmid = $this->assignment_in_use();
        $before = $this->teacher_data($cmid);
        $students = $this->student_data();
        $this->edit($cmid, function (stdClass $data): void {
            $data->name = 'Essai';
            $data->introeditor['text'] = '';
            $data->introattachments = $this->draft('wrong.pdf', 'wrong');
            $data->activityeditor = ['text' => 'New task', 'format' => FORMAT_HTML, 'itemid' => $this->draft('task.png', 'task')];
            $data->duedate = 0;
            $data->cutoffdate = 1700000000;
            $data->maxattempts = 5;
            $data->gradepass = 90;
            $data->assignsubmission_file_enabled = 0;
            $data->assignsubmission_onlinetext_wordlimit = 10;
            $data->availabilityconditionsjson = '{"op":"&","c":[{"type":"date","d":">=","t":1900000000}],"showc":[true]}';
        });
        $this->assertNotEquals($before, $this->teacher_data($cmid));

        $plan = $this->undo(array_values(store::history($cmid))[1]);
        $this->assertSame([], $plan->kept);
        $this->assertEquals($before, $this->teacher_data($cmid));
        $this->assertEquals($students, $this->student_data());
    }

    public function test_assignment_keeps_what_grades_depend_on(): void {
        global $DB;
        $cmid = $this->assignment_in_use();
        $this->edit($cmid, function (stdClass $data): void {
            $data->grade = 200;
            $data->name = 'Changed';
        });
        $students = $this->student_data();
        $plan = $this->undo(array_values(store::history($cmid))[1]);
        $this->assertSame(['instance.grade' => 'hasgrades'], $plan->kept);
        $this->assertEquals('Essay', $DB->get_field('assign', 'name', []));
        $this->assertEquals(200, $DB->get_field('assign', 'grade', []));
        $this->assertEquals($students, $this->student_data());
    }

    public function test_submission_type_in_use_stays_on(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_assign');
        $assign = $generator->create_instance([
            'course' => $this->course->id, 'assignsubmission_onlinetext_enabled' => 0, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 1, 'assignsubmission_file_maxsizebytes' => 1000,
        ]);
        $this->edit($assign->cmid, fn(stdClass $data) => $data);
        $this->edit($assign->cmid, fn(stdClass $data) => $data->assignsubmission_onlinetext_enabled = 1);
        $generator->create_submission(['userid' => $this->students[0]->id, 'cmid' => $assign->cmid, 'onlinetext' => 'My text']);
        $students = $this->student_data();
        $first = array_values(store::history($assign->cmid))[1];
        $plan = (new restorer($first))->plan();
        $this->assertSame(['plugin.assignsubmission_onlinetext' => 'inuse'], $plan->kept);
        $this->assertSame([], $plan->changes);
        $this->assertEquals($students, $this->student_data());

        // A type that was switched on by mistake can go off again, although there is a submission of another type.
        $before = store::latest($assign->cmid);
        $this->edit($assign->cmid, fn(stdClass $data) => $data->assignsubmission_onlinetext_enabled = 0);
        $this->edit($assign->cmid, fn(stdClass $data) => $data->assignsubmission_file_enabled = 0);
        $off = store::latest($assign->cmid);
        $this->edit($assign->cmid, fn(stdClass $data) => $data->assignsubmission_file_enabled = 1);
        $plan = $this->undo($off);
        $this->assertSame([[], ['plugin.assignsubmission_file']], [$plan->kept, $plan->changes]);
        $this->undo($before);
        $this->assertEquals($students, $this->student_data());

        // Without submissions the type can be switched off again.
        $DB->delete_records('assign_submission');
        $this->undo($first);
        $where = ['plugin' => 'onlinetext', 'name' => 'enabled'];
        $this->assertEquals(0, $DB->get_field('assign_plugin_config', 'value', $where));
        // A size that the site no longer offers in the menu survives.
        $this->assertEquals(1000, $DB->get_field('assign_plugin_config', 'value', ['name' => 'maxsubmissionsizebytes']));
    }

    public function test_quiz_with_attempts(): void {
        $cmid = $this->quiz_in_use();
        $before = $this->teacher_data($cmid);
        $students = $this->student_data();
        $this->edit($cmid, function (stdClass $data): void {
            $data->name = 'Lakes';
            $data->quizpassword = '';
            $data->timeclose = 1850000000;
            $data->attempts = 1;
            $data->shuffleanswers = 0;
            $data->marksimmediately = 0;
            $data->rightanswerclosed = 0;
            $data->browsersecurity = 'securewindow';
            $data->gradepass = 3;
            $data->feedbacktext = [['text' => 'Only one', 'format' => FORMAT_HTML, 'itemid' => 0]];
            $data->feedbackboundaries = [];
        });
        $changed = $this->teacher_data($cmid);
        $this->assertCount(1, $changed['feedback']);
        $this->assertNotEquals($before['instance']['reviewmarks'], $changed['instance']['reviewmarks']);

        $plan = $this->undo(array_values(store::history($cmid))[1]);
        $this->assertSame(['instance.password' => 'secret'], $plan->kept);
        $before['instance']['password'] = '';
        $this->assertEquals($before, $this->teacher_data($cmid));
        $this->assertEquals($students, $this->student_data());
    }

    public function test_quiz_grading_method_brings_grades_back(): void {
        global $DB;
        $cmid = $this->quiz_in_use();
        $before = $this->teacher_data($cmid);
        $grade = fn() => $DB->get_field('quiz_grades', 'grade', ['userid' => $this->students[0]->id]);
        $final = fn() => $DB->get_field_sql(
            "SELECT g.finalgrade FROM {grade_grades} g JOIN {grade_items} i ON i.id = g.itemid
              WHERE i.itemmodule = 'quiz' AND g.userid = ?",
            [$this->students[0]->id]
        );
        $this->edit($cmid, fn(stdClass $data) => $data->grademethod = QUIZ_ATTEMPTFIRST);
        $this->assertEquals(10, $grade());
        $this->assertEquals(10, $final());
        $this->undo(array_values(store::history($cmid))[1]);
        $this->assertEquals($before, $this->teacher_data($cmid));
        $this->assertEquals(30, $grade());
        $this->assertEquals(30, $final());
    }

    public function test_quiz_questions_and_maximum_grade_are_not_touched(): void {
        global $DB;
        $cmid = $this->quiz_in_use();
        $this->edit($cmid, fn(stdClass $data) => $data->name = 'Lakes');
        $quizobj = \mod_quiz\quiz_settings::create_for_cmid($cmid);
        $structure = $quizobj->get_structure();
        $structure->update_slot_maxmark($structure->get_slot_by_number(1), 5);
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        $quizobj->get_grade_calculator()->update_quiz_maximum_grade(60);
        $students = $this->student_data();
        $slots = $this->teacher_data($cmid)['slots'];
        // The change of the questions is a version of its own.
        $plan = $this->undo(array_values(store::history($cmid))[2]);
        $this->assertSame(['structure' => 'structure'], $plan->kept);
        $quiz = $DB->get_record('quiz', []);
        $this->assertEquals(['Rivers', 60], [$quiz->name, $quiz->grade]);
        $this->assertEquals($slots, $this->teacher_data($cmid)['slots']);
        $this->assertEquals($students, $this->student_data());
    }

    public function test_files_keep_their_origin(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'content' => 'Text']);
        $where = ['contextid' => \context_module::instance($page->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/'];
        $storage = get_file_storage();
        // Moodle stores the name of an uploaded file as its origin.
        $keep = $storage->create_file_from_string($where + ['filename' => 'keep.png', 'source' => 'keep.png'], 'one');
        $gone = $storage->create_file_from_string($where + ['filename' => 'gone.png', 'source' => 'gone.png'], 'two');
        $snapshot = store::capture((int)$page->cmid, 'edit', (int)$this->teacher->id);
        $gone->delete();
        $DB->set_field('page', 'content', 'Oops', ['id' => $page->id]);
        $this->undo($snapshot);
        $files = $DB->get_records_select(
            'files',
            "contextid = ? AND component = ? AND filename <> '.'",
            [$where['contextid'], 'mod_page'],
            'filename DESC',
            'id, filename, source'
        );
        $this->assertSame(['keep.png', 'gone.png'], array_column($files, 'source'));
        // A file that has not changed is not replaced.
        $this->assertEquals($keep->get_id(), reset($files)->id);
    }

    public function test_only_what_was_chosen_comes_back(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'name' => 'Week 1', 'intro' => '<p>Intro</p>', 'contentformat' => FORMAT_HTML,
            'content' => '<p>One</p><p>Two</p><p><img src="@@PLUGINFILE@@/a%20b.png" alt=""></p><p>Four</p>',
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($page->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'a b.png',
        ], 'old picture');
        $this->edit($page->cmid, function (stdClass $data): void {
            $data->name = 'Weak 1';
            $data->page = [
                'text' => '<p>1</p><p>Two</p><p>No picture</p><p>Four, new</p>', 'format' => FORMAT_HTML,
                'itemid' => $this->draft('new.png', 'new picture'),
            ];
        });
        $first = array_values(store::history($page->cmid))[1];
        $restore = function (array $bundles, array $places) use ($first): \local_rewind\local\plan {
            $restorer = new restorer($first);
            return $restorer->restore($restorer->plan()->hash(), selection::from_form($bundles, $places));
        };
        $this->assertSame([], $restore([], ['instance.nothing#1', 'nonsense'])->changes);

        $restore(['instance.name'], []);
        $row = $DB->get_record('page', ['id' => $page->id]);
        $this->assertSame(['Week 1', '<p>1</p>'], [$row->name, substr($row->content, 0, 8)]);

        // One place with its picture. Everything else, and the new picture, stays.
        $restore([], ['instance.content#2']);
        $content = $DB->get_field('page', 'content', ['id' => $page->id]);
        $this->assertSame(
            '<p>1</p><p>Two</p><p><img src="@@PLUGINFILE@@/a%20b.png" alt=""></p><p>Four, new</p>',
            $content
        );
        $context = \context_module::instance($page->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_page', 'content', 0, 'filename', false);
        $this->assertSame(['a b.png', 'new.png'], array_values(array_map(fn($file) => $file->get_filename(), $files)));
    }

    public function test_dates_in_the_wrong_order_are_refused(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id, 'allowsubmissionsfromdate' => 1000, 'duedate' => 2000, 'cutoffdate' => 0,
        ]);
        $this->edit($assign->cmid, function (stdClass $data): void {
            $data->allowsubmissionsfromdate = 5000;
            $data->duedate = 6000;
        });
        $restorer = new restorer(array_values(store::history($assign->cmid))[1]);
        $hash = $restorer->plan()->hash();
        try {
            $restorer->restore($hash, selection::from_form(['instance.duedate'], []));
            $this->fail('The due date is before the start.');
        } catch (\moodle_exception $e) {
            $this->assertSame('wrongorder', $e->errorcode);
        }
        $restorer->restore($hash);
        $this->assertEquals(2000, $DB->get_field('assign', 'duedate', ['id' => $assign->id]));
    }

    public function test_effects_on_students_need_consent(): void {
        global $DB;
        $cmid = $this->quiz_in_use();
        $DB->set_field('quiz', 'timeclose', time() - HOURSECS);
        $past = store::capture($cmid, 'edit');
        $this->edit($cmid, fn(stdClass $data) => $data->timeclose = time() + DAYSECS);
        $restorer = new restorer($past);
        $plan = $restorer->plan();
        $this->assertSame(['instance.timeclose' => 'attemptsend'], $plan->effects);
        try {
            $restorer->restore($plan->hash());
            $this->fail('Open attempts would have ended without a warning.');
        } catch (\moodle_exception $e) {
            $this->assertSame('notaccepted', $e->errorcode);
        }
        $plan = $restorer->restore($plan->hash(), null, true);
        $this->assertSame([3, true], $plan->checked['attempts']);
        $this->assertStringContainsString('attempts: 3', $restorer->report($plan));
    }

    /**
     * Settings with a right of their own.
     *
     * @return array[]
     */
    public static function rights_provider(): array {
        return [
            'Course page' => ['visibleoncoursepage', 0, 1, 'moodle/course:activityvisibility'],
            'Language' => ['lang', 'en', '', 'moodle/course:setforcedlanguage'],
            'Download' => ['downloadcontent', 0, 1, 'moodle/course:configuredownloadcontent'],
        ];
    }

    /**
     * A setting the teacher has no right for stays, and the rest still comes back.
     *
     * @dataProvider rights_provider
     * @param string $column
     * @param mixed $then
     * @param mixed $now
     * @param string $capability
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rights_provider')]
    public function test_settings_with_their_own_right(string $column, $then, $now, string $capability): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Old']);
        $DB->set_field('course_modules', $column, $then, ['id' => $page->cmid]);
        $snapshot = store::capture($page->cmid, 'edit', 1);
        $DB->set_field('course_modules', $column, $now, ['id' => $page->cmid]);
        $DB->set_field('page', 'name', 'New', ['id' => $page->id]);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability($capability, CAP_PROHIBIT, $role, \context_course::instance($this->course->id), true);
        $plan = $this->undo($snapshot);
        $this->assertSame(["cm.$column" => 'locked'], $plan->kept);
        $this->assertEquals('Old', $DB->get_field('page', 'name', ['id' => $page->id]));
        $this->assertEquals($now, $DB->get_field('course_modules', $column, ['id' => $page->cmid]));
    }

    public function test_restrictions_that_name_something_deleted_stay_away(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id]);
        $other = $generator->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $rule = fn(array $conditions): string => json_encode(['op' => '!|', 'c' => $conditions, 'show' => true]);
        $courseid = (int)$this->course->id;
        $ingroup = ['type' => 'group', 'id' => (int)$group->id];
        $done = ['op' => '&', 'c' => [['type' => 'completion', 'cm' => (int)$other->cmid, 'e' => 1]]];
        $this->assertTrue(references::exist(null, $courseid));
        $any = [['type' => 'group'], ['type' => 'completion', 'cm' => -1, 'e' => 1]];
        $this->assertTrue(references::exist($rule($any), $courseid));
        $this->assertTrue(references::exist($rule([$ingroup, $done]), $courseid));
        $this->assertFalse(references::exist($rule([$ingroup]), $courseid + 1));

        $page = $generator->create_module('page', ['course' => $courseid]);
        $DB->set_field('course_modules', 'availability', $rule([$done, $ingroup]), ['id' => $page->cmid]);
        $snapshot = store::capture($page->cmid, 'edit', 1);
        $DB->set_field('course_modules', 'availability', null, ['id' => $page->cmid]);
        $this->assertSame([], (new restorer($snapshot))->plan()->kept);
        groups_delete_group($group->id);
        $plan = (new restorer($snapshot))->plan();
        $this->assertSame([[], ['cm.availability' => 'missing']], [$plan->changes, $plan->kept]);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $other->cmid]);
        $this->assertFalse(references::exist($rule([$done]), $courseid));
    }

    public function test_versions_do_not_name_who_uploaded_files(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'content' => 'Old']);
        $record = [
            'contextid' => \context_module::instance($page->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'a.png', 'userid' => $this->teacher->id, 'author' => 'Tom Weber',
        ];
        $storage = get_file_storage();
        $storage->create_file_from_string($record, 'A');
        $snapshot = store::capture($page->cmid, 'edit', 1);
        $copies = $storage->get_area_files($record['contextid'], 'local_rewind', 'snapshot', $snapshot->id, 'id', false);
        $copy = reset($copies);
        $this->assertSame([null, null], [$copy->get_userid(), $copy->get_author()]);
        // A file that never changed keeps its author.
        $GLOBALS['DB']->set_field('page', 'content', 'New', ['id' => $page->id]);
        $this->undo($snapshot);
        $file = $storage->get_file($record['contextid'], 'mod_page', 'content', 0, '/', 'a.png');
        $this->assertSame('Tom Weber', $file->get_author());
        // A deleted one belongs to the person who brings it back.
        $file->delete();
        $this->undo($snapshot);
        $file = $storage->get_file($record['contextid'], 'mod_page', 'content', 0, '/', 'a.png');
        $this->assertEquals([$this->teacher->id, null], [$file->get_userid(), $file->get_author()]);
    }

    public function test_what_is_gone_is_not_pointed_to(): void {
        global $DB;
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $this->course->id]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Old']);
        $DB->set_field('course_modules', 'groupingid', $grouping->id, ['id' => $page->cmid]);
        $snapshot = store::capture($page->cmid, 'edit', 1);
        $DB->set_field('course_modules', 'groupingid', 0, ['id' => $page->cmid]);
        $DB->set_field('page', 'name', 'New', ['id' => $page->id]);
        groups_delete_grouping($grouping->id);
        $restorer = new restorer($snapshot);
        $plan = $restorer->plan();
        $this->assertSame([['instance.name'], ['cm.groupingid' => 'missing']], [$plan->changes, $plan->kept]);
        $restorer->restore($plan->hash());
        $this->assertEquals(0, $DB->get_field('course_modules', 'groupingid', ['id' => $page->cmid]));
    }

    public function test_only_real_submissions_are_named(): void {
        global $DB;
        $cmid = $this->assignment_in_use();
        $visitor = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        // Moodle adds such a row when somebody only opens the page.
        $DB->insert_record('assign_submission', [
            'assignment' => $DB->get_field('course_modules', 'instance', ['id' => $cmid]), 'userid' => $visitor->id,
            'status' => 'new', 'latest' => 1, 'groupid' => 0, 'attemptnumber' => 0, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $this->edit($cmid, fn(stdClass $data) => $data->name = 'Changed');
        $restorer = new restorer(array_values(store::history($cmid))[1]);
        $plan = $restorer->restore($restorer->plan()->hash());
        $this->assertSame([2, true], $plan->checked['submissions']);
    }

    public function test_changed_student_work_rolls_everything_back(): void {
        global $DB;
        $cmid = $this->assignment_in_use();
        $this->edit($cmid, fn(stdClass $data) => $data->name = 'Changed');
        $first = array_values(store::history($cmid))[1];
        // Something that runs during the save touches a submission.
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\core\event\course_module_updated',
            'callback' => self::class . '::touch_submission',
        ]]);
        try {
            $this->undo($first);
            $this->fail('Damaged student work was not noticed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('studentdata', $e->errorcode);
        }
        // The first reset only clears the mark of the replacement, the one after the test loads the real observers again.
        \core\event\manager::phpunit_reset();
        $this->assertEquals('Changed', $DB->get_field('assign', 'name', []));
        $this->assertFalse($DB->record_exists('assign_submission', ['timemodified' => 42]));
    }

    /**
     * Damages the work of a student.
     */
    public static function touch_submission(): void {
        global $DB;
        $DB->set_field('assign_submission', 'timemodified', 42);
    }

    public function test_numbers_of_other_groups_stay_hidden(): void {
        global $DB;
        $cmid = $this->assignment_in_use();
        $this->edit($cmid, fn(stdClass $data) => $data->name = 'Changed');
        $cm = get_coursemodule_from_id('', $cmid);
        $this->assertStringContainsString('2', local_rewind_form_notice($cm));
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cmid]);
        rebuild_course_cache((int)$this->course->id);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, \context_course::instance($this->course->id));
        $cm = get_coursemodule_from_id('', $cmid);
        $this->assertStringNotContainsString('2', local_rewind_form_notice($cm));
        $restorer = new restorer(store::latest($cmid));
        $plan = $restorer->plan();
        $plan->checked = ['submissions' => [2, true]];
        $this->assertStringNotContainsString('2', $restorer->report($plan));
    }

    public function test_completion_rules_stay_when_students_have_data(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $this->edit($page->cmid, function (stdClass $data): void {
            $data->name = 'Changed';
            $data->completion = COMPLETION_TRACKING_AUTOMATIC;
            $data->completionview = 1;
            $data->completionunlocked = 1;
        });
        $first = array_values(store::history($page->cmid))[1];
        // Nobody has opened the page yet, so the rules can go back.
        $this->undo($first);
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $DB->get_field('course_modules', 'completion', ['id' => $page->cmid]));

        $this->undo(array_values(store::history($page->cmid))[1]);
        $this->setUser($this->students[0]);
        [$course, $cm] = get_course_and_cm_from_cmid($page->cmid);
        page_view($page, $course, $cm, \context_module::instance($cm->id));
        $students = $this->student_data();
        $this->assertCount(1, $students['course_modules_viewed']);
        $plan = $this->undo($first);
        $this->assertSame(['cm.completion' => 'completion', 'cm.completionview' => 'completion'], $plan->kept);
        $this->assertNotContains('cm.completion', $plan->changes);
        $this->assertEquals($students, $this->student_data());
    }

    public function test_somebody_else_saved_in_between(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'A']);
        $this->edit($page->cmid, fn(stdClass $data) => $data->name = 'B');
        $first = array_values(store::history($page->cmid))[1];
        $seen = (new restorer($first))->plan()->hash();
        $this->edit($page->cmid, fn(stdClass $data) => $data->name = 'C');
        $before = $this->teacher_data($page->cmid);
        try {
            (new restorer($first))->restore($seen);
            $this->fail('The change of the other teacher was overwritten.');
        } catch (\moodle_exception $e) {
            $this->assertSame('changedsince', $e->errorcode);
        }
        $this->assertEquals($before, $this->teacher_data($page->cmid));
    }

    public function test_nothing_changes_if_the_result_is_not_exact(): void {
        global $DB;
        $cmid = $this->assignment_in_use();
        $this->edit($cmid, fn(stdClass $data) => $data->introattachments = $this->draft('task.pdf', 'task'));
        $good = store::latest($cmid);
        $this->edit($cmid, function (stdClass $data): void {
            $data->name = 'Changed';
            $data->duedate = 0;
            $data->introattachments = $this->draft('new.pdf', 'new');
        });
        $before = $this->teacher_data($cmid);
        $students = $this->student_data();
        $events = $DB->get_records('event', null, 'id');
        // The file of the snapshot is lost, so the restore can only be partial.
        $DB->delete_records('files', ['component' => 'local_rewind', 'filename' => 'task.pdf']);
        try {
            $this->undo($good);
            $this->fail('A partial restore was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('mismatch', $e->errorcode);
            $this->assertStringContainsString('task.pdf', $e->getMessage());
        }
        $this->assertFalse(restorer::$running);
        $this->assertFalse($DB->is_transaction_started());
        $this->assertEquals($before, $this->teacher_data($cmid));
        $this->assertEquals($students, $this->student_data());
        $this->assertEquals($events, $DB->get_records('event', null, 'id'));
    }

    public function test_what_the_teacher_may_not_change_stays(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'A']);
        $this->edit($page->cmid, function (stdClass $data): void {
            $data->name = 'B';
            $data->visible = 0;
        });
        $role = $this->getDataGenerator()->create_role();
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/course:activityvisibility', CAP_PROHIBIT, $role, $context);
        role_assign($role, $this->teacher->id, $context);
        $plan = $this->undo(array_values(store::history($page->cmid))[1]);
        $this->assertSame(['cm.visible' => 'locked'], $plan->kept);
        $this->assertEquals('A', $DB->get_field('page', 'name', ['id' => $page->id]));
        $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $page->cmid]));
    }

    public function test_history_goes_with_the_activity(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->assertTrue($DB->record_exists('local_rewind_snapshot', ['cmid' => $page->cmid]));
        $actions = \core_courseformat\formatactions::cm($this->course);
        if (method_exists($actions, 'delete')) {
            $actions->delete($page->cmid);
        } else {
            course_delete_module($page->cmid);
        }
        $this->assertFalse($DB->record_exists('local_rewind_snapshot', ['cmid' => $page->cmid]));
        $this->assertFalse($DB->record_exists('files', ['component' => 'local_rewind']));
    }

    public function test_course_deleted(): void {
        $generator = $this->getDataGenerator();
        $other = $generator->create_module('page', ['course' => $generator->create_course()->id]);
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        store::capture($other->cmid, 'baseline');
        store::capture($page->cmid, 'baseline');
        $this->assertNotNull(store::latest($page->cmid));

        delete_course($this->course, false);
        $this->assertNull(store::latest($page->cmid));
        $this->assertNotNull(store::latest($other->cmid));
    }
}
