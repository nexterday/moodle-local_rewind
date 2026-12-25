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

use local_rewind\external\get_version;
use local_rewind\local\blocks;
use local_rewind\local\sequence;
use local_rewind\local\store;
use local_rewind\local\textdiff;
use local_rewind\output\version;

#[\PHPUnit\Framework\Attributes\CoversClass(blocks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sequence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(textdiff::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(version::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_version::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\describer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\timeline::class)]
/**
 * What a teacher sees of a version, and who sees it.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\blocks
 * @covers     \local_rewind\local\sequence
 * @covers     \local_rewind\local\textdiff
 * @covers     \local_rewind\output\version
 * @covers     \local_rewind\external\get_version
 * @covers     \local_rewind\local\describer
 * @covers     \local_rewind\local\timeline
 */
final class history_test extends \advanced_testcase {
    /**
     * Texts to take apart.
     *
     * @return array[]
     */
    public static function split_provider(): array {
        return [
            'nothing' => ['', 0],
            'plain' => ['no element', 1],
            'paragraphs' => ["<p>a</p>\n<ul><li>x<br>y</li></ul><hr/><p title=\"1>2\">b</p>", 3],
            'comment and script' => ['<!-- <p> --><p>q</p><script>if (a < b) { "</p>" }</script><p>r</p>', 2],
            'missing end' => ['<p>a<p>b', 1],
            'wrong end' => ['<b>x</p>', 1],
        ];
    }

    /**
     * No byte is lost when a text is taken apart.
     *
     * @dataProvider split_provider
     * @param string $text
     * @param int $count
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('split_provider')]
    public function test_split(string $text, int $count): void {
        $blocks = blocks::split($text);
        $this->assertCount($count, $blocks);
        $this->assertSame($text, implode('', $blocks));
    }

    public function test_steps_and_merge(): void {
        $this->assertSame(
            [[true, 0, 1, 0, 1], [false, 1, 2, 1, 3], [true, 2, 3, 3, 4]],
            sequence::steps(['a', 'b', 'c'], ['a', 'x', 'y', 'c'])
        );
        // Without a budget the middle is one difference, but the result is still right.
        $this->assertSame([[false, 0, 3, 0, 3]], sequence::steps(['a', 'b', 'c'], ['x', 'b', 'y'], 1));
        [$text, $back] = blocks::merge('<p>a</p><p>b</p><p>c</p>', '<p>A</p><p>b</p><p>C</p>', FORMAT_HTML, [2]);
        $this->assertSame(['<p>a</p><p>b</p><p>C</p>', ['<p>C</p>']], [$text, $back]);
    }

    public function test_words(): void {
        $places = textdiff::places('<p>The Nile flows south</p>', '<p>The Nile flows north</p>', FORMAT_HTML);
        $this->assertSame([
            ['text' => 'The Nile flows ', 'goes' => false, 'returns' => false],
            ['text' => 'south', 'goes' => true, 'returns' => false],
            ['text' => 'north', 'goes' => false, 'returns' => true],
        ], $places[0]['parts']);
        $formatting = textdiff::places('<p>a <a href="https://example.com/1">b</a></p>', '<p>a b</p>', FORMAT_HTML);
        $this->assertStringContainsString(get_string('formatting', 'local_rewind'), json_encode($formatting));
        $picture = textdiff::places('', '<p><img src="river.png"></p>', FORMAT_HTML);
        $this->assertStringContainsString('river.png', json_encode($picture));
        $this->assertNull(textdiff::places(str_repeat('a', blocks::MAXBYTES + 1), '', FORMAT_HTML));
    }

    /**
     * A page with two versions.
     *
     * @return array [course, page, teacher]
     */
    private function page(): array {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', ['firstname' => 'Tom & Co']);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $course->id, 'name' => '<i>Week</i> n<30',
            'content' => '<p onclick="alert(1)">Old</p><script>alert(2)</script><p><img src="@@PLUGINFILE@@/a.png" alt="A"></p>',
        ]);
        $this->setUser($teacher);
        $DB->set_field('page', 'content', '<p>New</p>', ['id' => $page->id]);
        $DB->set_field('page', 'name', 'Changed', ['id' => $page->id]);
        store::capture($page->cmid, 'edit', $teacher->id);
        return [$course, $page, $teacher];
    }

    public function test_get_version(): void {
        [$course, $page] = $this->page();
        [$new, $old] = array_values(store::history($page->cmid));
        $result = \core_external\external_api::clean_returnvalue(get_version::execute_returns(), get_version::execute($old->id));
        $html = $result['html'];
        $this->assertStringContainsString('Old', $html);
        $this->assertStringContainsString("/local_rewind/snapshot/{$old->id}/content/a.png", $html);
        $this->assertStringNotContainsString('alert(', $html);
        $this->assertStringNotContainsString('<i>Week', $html);
        $this->assertStringContainsString('name="expected"', $html);
        $this->assertStringContainsString(get_string('restore', 'local_rewind'), $html);
        $this->assertStringNotContainsString('erase.php', $html);

        // Two versions can be compared, but only with each other's activity.
        $html = get_version::execute($old->id, $new->id)['html'];
        $this->assertStringNotContainsString(get_string('restore', 'local_rewind'), $html);
        $this->assertStringContainsString('Tom &amp; Co', $html);
        $other = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->expectException(\moodle_exception::class);
        get_version::execute($old->id, store::latest($other->cmid)->id);
    }

    public function test_who_sees_a_version(): void {
        global $DB;
        [$course, $page] = $this->page();
        $old = array_values(store::history($page->cmid))[1];
        // The right to look does not include the right to restore.
        $viewer = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('local/rewind:view', CAP_ALLOW, $role, \context_course::instance($course->id));
        $this->setUser($viewer);
        $html = get_version::execute($old->id)['html'];
        $this->assertStringContainsString('Old', $html);
        $this->assertStringNotContainsString(get_string('restore', 'local_rewind'), $html);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->expectException(\required_capability_exception::class);
        get_version::execute($old->id);
    }

    public function test_settings_have_names_from_the_form(): void {
        global $CFG, $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $CFG->enableavailability = 1;
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'timelimit' => 3600]);
        $snapshot = store::latest($quiz->cmid);
        $DB->update_record('quiz', [
            'id' => $quiz->id, 'timelimit' => 0, 'navmethod' => 'sequential', 'reviewmarks' => 0x00010, 'reviewmaxmarks' => 0x00010,
        ]);
        $version = new version($snapshot, get_coursemodule_from_id('', $quiz->cmid));
        $data = $version->export_for_template($PAGE->get_renderer('core'));
        $rows = array_column($data['bundles'], 'rows', 'name');
        $this->assertSame(format_time(3600), $rows[get_string('timelimit', 'quiz')][0]['then']);
        $this->assertSame(get_string('navmethod_seq', 'quiz'), $rows[get_string('navmethod', 'quiz')][0]['now']);
        $this->assertSame(
            get_string('reviewclosed', 'quiz'),
            $rows[get_string('reviewoptionsheading', 'quiz')][0]['now']
        );
        $names = array_column($rows[get_string('reviewoptionsheading', 'quiz')], 'name');
        $this->assertContains(get_string('maxmarks', 'quiz'), $names);
        // The settings form was only asked for names. Its scripts would fail in a page without its fields.
        $this->assertStringNotContainsString('core_availability', $PAGE->requires->get_end_code());
    }
}
