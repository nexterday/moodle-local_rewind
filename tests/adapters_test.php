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

use local_rewind\local\adapter\base;
use local_rewind\local\restorer;
use local_rewind\local\selection;
use local_rewind\local\store;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\book::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\choice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\displayed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\folder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\forum::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\label::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\resource::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_rewind\local\adapter\url::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
/**
 * Restore of the simpler activity types.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rewind\local\adapter\book
 * @covers     \local_rewind\local\adapter\choice
 * @covers     \local_rewind\local\adapter\displayed
 * @covers     \local_rewind\local\adapter\folder
 * @covers     \local_rewind\local\adapter\forum
 * @covers     \local_rewind\local\adapter\label
 * @covers     \local_rewind\local\adapter\resource
 * @covers     \local_rewind\local\adapter\url
 * @covers     \local_rewind\api
 */
final class adapters_test extends \advanced_testcase {
    /** @var stdClass */
    private stdClass $course;

    /** @var stdClass */
    private stdClass $teacher;

    /** @var stdClass */
    private stdClass $student;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Creates an activity.
     *
     * @param string $type
     * @param array $settings
     * @return stdClass
     */
    private function create(string $type, array $settings = []): stdClass {
        return $this->getDataGenerator()->create_module($type, $settings + ['course' => $this->course->id, 'name' => 'Old']);
    }

    /**
     * Adds a file to an area of an activity.
     *
     * @param int $cmid
     * @param string $component
     * @param string $area
     * @param string $path
     * @param int $itemid
     * @param int $sortorder
     */
    private function file(int $cmid, string $component, string $area, string $path, int $itemid = 0, int $sortorder = 0): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cmid)->id, 'component' => $component, 'filearea' => $area,
            'itemid' => $itemid, 'filepath' => rtrim(dirname($path), '/') . '/', 'filename' => basename($path),
            'sortorder' => $sortorder,
        ], "Content of $path");
    }

    /**
     * Restores a version, and checks that this can be undone.
     *
     * @param stdClass $snapshot
     * @param array $kept
     * @param bool $accepted
     */
    private function round_trip(stdClass $snapshot, array $kept = [], bool $accepted = false): void {
        $spoiled = store::capture((int)$snapshot->cmid, 'edit', 1);
        $this->assertNotEquals($snapshot->id, $spoiled->id);
        $restorer = new restorer($snapshot);
        $plan = $restorer->plan();
        $this->assertSame($kept, $plan->kept);
        $restorer->restore($plan->hash(), null, $accepted);
        $restored = store::latest((int)$snapshot->cmid);
        $this->assertSame('restore', $restored->source);
        if (!$kept) {
            // Parts that were deleted may have come back under a new number.
            $adapter = base::create(get_coursemodule_from_id('', $snapshot->cmid));
            [$then, $now] = [json_decode($snapshot->state, true), json_decode($restored->state, true)];
            $this->assertSame([], \local_rewind\local\state::differences($adapter, $then, $now));
        }
        $restorer = new restorer($spoiled);
        $restorer->restore($restorer->plan()->hash(), null, true);
        $this->assertSame($spoiled->statehash, store::latest((int)$snapshot->cmid)->statehash);
        $restorer = new restorer($snapshot);
        $restorer->restore($restorer->plan()->hash(), null, true);
    }

    /**
     * Changes columns behind the back of the activity.
     *
     * @param string $type
     * @param stdClass $activity
     * @param array $values
     */
    private function spoil(string $type, stdClass $activity, array $values): void {
        global $DB;
        $DB->update_record($type, ['id' => $activity->id] + $values);
    }

    public function test_label(): void {
        global $DB;
        $label = $this->create('label', ['intro' => '<p>Welcome to the Nile</p>']);
        $this->spoil('label', $label, ['intro' => 'x', 'name' => 'x']);
        $this->round_trip(store::latest($label->cmid));
        $this->assertSame('<p>Welcome to the Nile</p>', $DB->get_field('label', 'intro', ['id' => $label->id]));
    }

    public function test_details_of_a_page_are_readable(): void {
        $page = $this->create('page', ['printintro' => 1, 'printlastmodified' => 1]);
        $adapter = base::create(get_coursemodule_from_id('', $page->cmid));
        $describer = new \local_rewind\local\describer($adapter, get_coursemodule_from_id('', $page->cmid));
        $options = serialize(['printintro' => '1', 'printlastmodified' => 0]);
        $words = $describer->value('instance.displayoptions', $options);
        $this->assertStringContainsString(get_string('printlastmodified', 'page') . ': ' . get_string('no'), $words);
        $this->assertStringNotContainsString('a:2', $words . $describer->value('instance.unknown', $options));
        $this->assertStringNotContainsString('{', $describer->value('instance.unknown', '{"a":1}'));
        // Numbers and texts with the same meaning are no change.
        $other = serialize(['printintro' => 1, 'printlastmodified' => '0']);
        $this->assertTrue($adapter->same('instance.displayoptions', $options, $other));
    }

    public function test_url(): void {
        global $DB;
        $url = $this->create('url', [
            'externalurl' => 'https://example.com/a', 'display' => RESOURCELIB_DISPLAY_POPUP, 'popupwidth' => 500,
            'popupheight' => 400, 'parameter_0' => 'who', 'variable_0' => 'userid',
        ]);
        $before = $DB->get_record('url', ['id' => $url->id]);
        $this->assertStringContainsString('500', $before->displayoptions);
        $this->spoil('url', $url, [
            'externalurl' => 'https://example.com/b', 'display' => RESOURCELIB_DISPLAY_EMBED, 'displayoptions' => serialize([]),
            'parameters' => serialize(['a' => 'courseid', 'b' => 'userid']),
        ]);
        $this->round_trip(store::latest($url->cmid));
        $after = $DB->get_record('url', ['id' => $url->id]);
        foreach (['externalurl', 'display', 'displayoptions', 'parameters'] as $column) {
            $this->assertEquals($before->$column, $after->$column);
        }
        $adapter = base::create(get_coursemodule_from_id('', $url->cmid));
        $this->assertSame('who = userid', $adapter->describe('instance.parameters', $after->parameters));
        $this->assertStringContainsString('500', $adapter->describe('instance.displayoptions', $after->displayoptions));
    }

    public function test_file(): void {
        $resource = $this->create('resource');
        $contextid = \context_module::instance($resource->cmid)->id;
        $storage = get_file_storage();
        $storage->delete_area_files($contextid, 'mod_resource');
        $this->file($resource->cmid, 'mod_resource', 'content', '/first.html', 0, 0);
        $this->file($resource->cmid, 'mod_resource', 'content', '/12/main.html', 0, 1);
        $snapshot = store::capture($resource->cmid, 'edit', 1);
        $storage->delete_area_files($contextid, 'mod_resource');
        $this->file($resource->cmid, 'mod_resource', 'content', '/other.html', 0, 1);
        $this->round_trip($snapshot);
        $files = array_values($storage->get_area_files($contextid, 'mod_resource', 'content', 0, 'sortorder DESC, id', false));
        $this->assertSame(['main.html', 'first.html'], array_map(fn(\stored_file $file) => $file->get_filename(), $files));
        $this->assertSame('/12/', $files[0]->get_filepath());
    }

    public function test_folder(): void {
        $folder = $this->create('folder');
        $contextid = \context_module::instance($folder->cmid)->id;
        $storage = get_file_storage();
        $this->file($folder->cmid, 'mod_folder', 'content', '/maps/nile.png');
        $storage->create_directory($contextid, 'mod_folder', 'content', 0, '/later/');
        $snapshot = store::capture($folder->cmid, 'edit', 1);
        $storage->delete_area_files($contextid, 'mod_folder', 'content');
        $this->file($folder->cmid, 'mod_folder', 'content', '/wrong.png');
        // Moodle reports a change of the files with an event of the folder.
        \mod_folder\event\folder_updated::create([
            'context' => \context_module::instance($folder->cmid), 'objectid' => $folder->id,
        ])->trigger();
        $this->assertSame('structure', store::latest($folder->cmid)->source);
        $this->round_trip($snapshot);
        $this->assertFalse($storage->file_exists($contextid, 'mod_folder', 'content', 0, '/', 'wrong.png'));
        $this->assertTrue($storage->file_exists($contextid, 'mod_folder', 'content', 0, '/maps/', 'nile.png'));
        $this->assertTrue($storage->file_exists($contextid, 'mod_folder', 'content', 0, '/later/', '.'));
    }

    public function test_forum(): void {
        global $DB;
        $forum = $this->create('forum', ['duedate' => 1800000000, 'blockafter' => 0, 'forcesubscribe' => FORUM_CHOOSESUBSCRIBE]);
        $snapshot = store::latest($forum->cmid);
        $post = ['course' => $this->course->id, 'forum' => $forum->id, 'userid' => $this->student->id];
        $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_discussion($post);
        $before = $DB->get_records('forum_posts');
        $this->spoil('forum', $forum, [
            'name' => 'New', 'duedate' => 0, 'type' => 'qanda', 'forcesubscribe' => FORUM_INITIALSUBSCRIBE, 'maxattachments' => 1,
        ]);
        $this->round_trip($snapshot, ['instance.type' => 'hasposts']);
        $this->assertEquals($before, $DB->get_records('forum_posts'));
        $after = $DB->get_record('forum', ['id' => $forum->id]);
        $this->assertEquals([1800000000, 'qanda', 'Old'], [$after->duedate, $after->type, $after->name]);
        $this->assertSame(1, base::create(get_coursemodule_from_id('', $forum->cmid))->work());
    }

    public function test_forum_that_subscribes_needs_consent(): void {
        $forum = $this->create('forum', ['forcesubscribe' => FORUM_FORCESUBSCRIBE]);
        $this->spoil('forum', $forum, ['forcesubscribe' => FORUM_CHOOSESUBSCRIBE]);
        $restorer = new restorer(store::latest($forum->cmid));
        $plan = $restorer->plan();
        $this->assertSame(['instance.forcesubscribe' => 'subscribes'], $plan->effects);
        $this->expectExceptionMessage(get_string('notaccepted', 'local_rewind'));
        $restorer->restore($plan->hash());
    }

    public function test_forum_with_a_single_discussion(): void {
        global $DB;
        $forum = $this->create('forum', ['type' => 'single', 'intro' => 'First text']);
        $this->file($forum->cmid, 'mod_forum', 'intro', '/map.png');
        $snapshot = store::capture($forum->cmid, 'edit', 1);
        $discussion = $DB->get_record('forum_discussions', ['forum' => $forum->id]);
        $reply = $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_post([
            'discussion' => $discussion->id, 'parent' => $discussion->firstpost, 'userid' => $this->student->id,
        ]);
        $this->spoil('forum', $forum, ['intro' => 'Other text']);
        $context = \context_module::instance($forum->cmid);
        get_file_storage()->delete_area_files($context->id, 'mod_forum', 'intro');
        $this->round_trip($snapshot);
        $this->assertSame('First text', $DB->get_field('forum_posts', 'message', ['id' => $discussion->firstpost]));
        $this->assertTrue(
            get_file_storage()->file_exists($context->id, 'mod_forum', 'post', $discussion->firstpost, '/', 'map.png')
        );
        $this->assertSame($reply->message, $DB->get_field('forum_posts', 'message', ['id' => $reply->id]));
    }

    public function test_choice_without_answers(): void {
        global $DB;
        $choice = $this->create('choice', ['option' => ['Nile', 'Rhine', 'Amazon'], 'limit' => [1, 2, 3], 'limitanswers' => 1]);
        [$first, $second] = array_keys($DB->get_records('choice_options', ['choiceid' => $choice->id], 'id'));
        $DB->delete_records('choice_options', ['id' => $first]);
        $DB->set_field('choice_options', 'text', 'Rhone', ['id' => $second]);
        $this->round_trip(store::latest($choice->cmid));
        $this->assertSame(
            [['Nile', '1'], ['Rhine', '2'], ['Amazon', '3']],
            array_values(array_map(
                fn(stdClass $option): array => [$option->text, (string)$option->maxanswers],
                $DB->get_records('choice_options', ['choiceid' => $choice->id], 'id')
            ))
        );
    }

    public function test_choice_with_answers(): void {
        global $DB;
        $choice = $this->create('choice', ['option' => ['Nile', 'Rhine'], 'publish' => 1, 'showresults' => 1]);
        $snapshot = store::latest($choice->cmid);
        $options = $DB->get_records_menu('choice_options', ['choiceid' => $choice->id], 'id', 'text, id');
        $added = $DB->insert_record('choice_options', ['choiceid' => $choice->id, 'text' => 'Amazon', 'maxanswers' => 0]);
        $answer = $DB->insert_record('choice_answers', [
            'choiceid' => $choice->id, 'userid' => $this->student->id, 'optionid' => $options['Nile'], 'timemodified' => 1,
        ]);
        $DB->set_field('choice_options', 'text', 'Mile', ['id' => $options['Nile']]);
        $this->spoil('choice', $choice, ['publish' => 0]);

        // The typing error goes, the unused option goes, the answer stays.
        $restorer = new restorer($snapshot);
        $plan = $restorer->plan();
        $this->assertSame([[], ['instance.publish' => 'names']], [$plan->kept, $plan->effects]);
        $restorer->restore($plan->hash(), null, true);
        $this->assertEquals($options, $DB->get_records_menu('choice_options', ['choiceid' => $choice->id], 'id', 'text, id'));
        $this->assertTrue($DB->record_exists('choice_answers', ['id' => $answer, 'optionid' => $options['Nile']]));

        // An option with answers never goes.
        $undo = store::before_restore($choice->cmid);
        $restorer = new restorer($undo);
        $this->assertSame('hasanswers', $restorer->plan()->kept['options']);
        $added = $DB->insert_record('choice_options', ['choiceid' => $choice->id, 'text' => 'Volga', 'maxanswers' => 0]);
        $DB->set_field('choice_answers', 'optionid', $added, ['id' => $answer]);
        $this->assertSame('hasanswers', (new restorer($snapshot))->plan()->kept['options']);
    }

    /**
     * A book with three chapters, the second with a picture and a tag.
     *
     * @return array activity, ids of the chapters and the version
     */
    private function book(): array {
        $book = $this->create('book');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $ids = [];
        foreach (['Source', 'Delta', 'Sea'] as $index => $title) {
            $ids[] = (int)$generator->create_chapter([
                'bookid' => $book->id, 'title' => $title, 'pagenum' => $index + 1, 'subchapter' => (int)($index === 1),
                'content' => "<p>Text of $title</p><p>More of $title</p>",
            ])->id;
        }
        $context = \context_module::instance($book->cmid);
        $this->file($book->cmid, 'mod_book', 'chapter', '/delta.png', $ids[1]);
        \core_tag_tag::set_item_tags('mod_book', 'book_chapters', $ids[1], $context, ['water']);
        return [$book, $ids, store::capture($book->cmid, 'edit', 1)];
    }

    /**
     * Deletes the second chapter as Moodle does.
     *
     * @param stdClass $book
     * @param int $id
     */
    private function delete_chapter(stdClass $book, int $id): void {
        global $DB;
        \core_tag_tag::remove_all_item_tags('mod_book', 'book_chapters', $id);
        get_file_storage()->delete_area_files(\context_module::instance($book->cmid)->id, 'mod_book', 'chapter', $id);
        $DB->delete_records('book_chapters', ['id' => $id]);
        $DB->set_field('book_chapters', 'pagenum', 2, ['bookid' => $book->id, 'pagenum' => 3]);
    }

    public function test_chapters_need_the_right_to_edit_the_book(): void {
        global $DB;
        [$book, $ids, $snapshot] = $this->book();
        $this->delete_chapter($book, $ids[1]);
        $DB->set_field('book_chapters', 'content', 'Oops', ['id' => $ids[0]]);
        $DB->set_field('book', 'name', 'New name', ['id' => $book->id]);
        $before = $DB->get_records('book_chapters', ['bookid' => $book->id], 'id');
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($book->course), 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/book:edit', CAP_PROHIBIT, $role, \context_course::instance($book->course), true);
        $this->setUser($teacher);
        $restorer = new restorer($snapshot);
        $plan = $restorer->plan();
        $this->assertSame(['instance.name'], $plan->changes);
        $this->assertSame(['locked'], array_values(array_unique($plan->kept)));
        $restorer->restore($plan->hash());
        $this->assertEquals($before, $DB->get_records('book_chapters', ['bookid' => $book->id], 'id'));
        $this->assertEquals($book->name, $DB->get_field('book', 'name', ['id' => $book->id]));
    }

    public function test_book(): void {
        global $DB;
        [$book, $ids, $snapshot] = $this->book();
        $before = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum', 'id, pagenum, title, content, subchapter');
        $this->delete_chapter($book, $ids[1]);
        $DB->set_field('book_chapters', 'content', 'Oops', ['id' => $ids[0]]);
        $this->getDataGenerator()->get_plugin_generator('mod_book')->create_chapter([
            'bookid' => $book->id, 'title' => 'New', 'pagenum' => 3,
        ]);
        $this->round_trip($snapshot);
        $after = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum', 'id, pagenum, title, content, subchapter');
        $this->assertEquals($before, $after);
        $contextid = \context_module::instance($book->cmid)->id;
        $this->assertTrue(get_file_storage()->file_exists($contextid, 'mod_book', 'chapter', $ids[1], '/', 'delta.png'));
        $tags = \core_tag_tag::get_item_tags_array('mod_book', 'book_chapters', $ids[1]);
        $this->assertSame(['water'], array_values($tags));
    }

    public function test_only_the_deleted_chapter_comes_back(): void {
        global $DB;
        [$book, $ids, $snapshot] = $this->book();
        $this->delete_chapter($book, $ids[1]);
        $DB->set_field('book_chapters', 'content', 'Better', ['id' => $ids[0]]);
        $restorer = new restorer($snapshot);
        $restorer->restore($restorer->plan()->hash(), new selection(["chapter.{$ids[1]}"]));
        $titles = $DB->get_records_menu('book_chapters', ['bookid' => $book->id], 'pagenum', 'pagenum, title');
        $this->assertSame(['Source', 'Delta', 'Sea'], array_values($titles));
        $this->assertSame('Better', $DB->get_field('book_chapters', 'content', ['id' => $ids[0]]));
    }

    public function test_versions_with_common_settings_only_do_not_delete_the_rest(): void {
        global $DB;
        [$book, $ids, $snapshot] = $this->book();
        // A version from a time without an adapter for books.
        $state = json_decode($snapshot->state, true);
        $common = array_filter(
            $state,
            fn(string $key): bool => !preg_match('/^(chapter|file|instance\.(?!name|intro))/', $key),
            ARRAY_FILTER_USE_KEY
        );
        $common['instance.name'] = 'Much older';
        $DB->set_field('local_rewind_snapshot', 'state', json_encode($common), ['id' => $snapshot->id]);
        $restorer = new restorer(store::get((int)$snapshot->id));
        $plan = $restorer->plan();
        $this->assertSame(['instance.name'], $plan->changes);
        $restorer->restore($plan->hash());
        $this->assertSame('Much older', $DB->get_field('book', 'name', ['id' => $book->id]));
        $this->assertEquals(3, $DB->count_records('book_chapters', ['bookid' => $book->id]));
    }
}
