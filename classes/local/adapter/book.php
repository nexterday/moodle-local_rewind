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
 * Book with its chapters. A deleted chapter comes back under its old number, so that links to it work again.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book extends base {
    /** @var int[] area key => draft item id */
    private array $drafts = [];

    /**
     * Chapters in their order.
     *
     * @return stdClass[] id => row
     */
    private function chapters(): array {
        global $DB;
        return $DB->get_records('book_chapters', ['bookid' => $this->instance->id], 'pagenum, id');
    }

    /**
     * Chapters of a state.
     *
     * @param array $state
     * @return array[] id => chapter
     */
    private static function listed(array $state): array {
        return array_column(json_decode($state['chapters'] ?? '[]', true), null, 'id');
    }

    #[\Override]
    public function extra(): array {
        $list = [];
        $state = [];
        foreach ($this->chapters() as $id => $chapter) {
            $list[] = [
                'id' => (int)$id, 'title' => $chapter->title, 'subchapter' => (int)$chapter->subchapter,
                'hidden' => (int)$chapter->hidden,
                'tags' => array_values(\core_tag_tag::get_item_tags_array('mod_book', 'book_chapters', $id)),
            ];
            $state["chapter.$id"] = $chapter->content;
            $state["chapter.$id.format"] = $chapter->contentformat;
        }
        return ['chapters' => json_encode($list)] + $state;
    }

    #[\Override]
    public function areas(): array {
        $areas = parent::areas();
        foreach (array_keys($this->chapters()) as $id) {
            $areas["chapter/$id"] = ['mod_book', 'chapter', (int)$id];
        }
        return $areas;
    }

    #[\Override]
    public function texts(): array {
        $texts = parent::texts();
        foreach (array_keys($this->chapters() + self::listed($this->then)) as $id) {
            $texts["chapter.$id"] = ["chapter.$id.format", "chapter/$id"];
        }
        return $texts;
    }

    #[\Override]
    public function label(string $key): ?string {
        if ($key === 'chapters') {
            return get_string('field_chapters', 'local_rewind');
        }
        if (!preg_match('/^chapter\.(\d+)(\.format)?$/', $key, $match)) {
            return null;
        }
        if (isset($match[2])) {
            return get_string('field_introformat', 'local_rewind');
        }
        $title = $this->chapters()[$match[1]]->title ?? self::listed($this->then)[$match[1]]['title'] ?? '';
        return get_string('chapter', 'local_rewind', $title);
    }

    #[\Override]
    public function lines(string $key, ?string $value): ?array {
        if ($key !== 'chapters') {
            return null;
        }
        return array_map(function (array $chapter): string {
            $line = ($chapter['subchapter'] ? '– ' : '') . $chapter['title'];
            $line .= $chapter['hidden'] ? ' (' . get_string('hiddenfromstudents') . ')' : '';
            return $line . ($chapter['tags'] ? ' [' . implode(', ', $chapter['tags']) . ']' : '');
        }, json_decode((string)$value, true) ?: []);
    }

    /**
     * The list and the texts of chapters can be chosen on their own. This makes them fit together again: a deleted chapter that was
     * chosen joins the list, a listed one gets its text, and a text without a chapter goes.
     *
     * @param array $now
     * @param array $target
     * @return array
     */
    #[\Override]
    public function complete(array $now, array $target): array {
        $list = self::listed($target);
        [$listednow, $listedthen] = [self::listed($now), self::listed($this->then)];
        foreach (array_keys($list + $listednow + $listedthen) as $id) {
            $hastext = isset($target["chapter.$id.format"]);
            if (isset($list[$id]) && !$hastext) {
                if (isset($listednow[$id])) {
                    unset($list[$id]);
                } else {
                    $target = self::keys($this->then, $id) + $target;
                }
            } else if (!isset($list[$id]) && $hastext) {
                if (isset($listednow[$id])) {
                    $target = array_diff_key($target, self::keys($target, $id));
                } else {
                    $list = self::insert($list, array_values($listedthen), $id);
                }
            }
        }
        $target['chapters'] = json_encode(array_values($list));
        return $target;
    }

    /**
     * Everything of one chapter in a state.
     *
     * @param array $state
     * @param int $id
     * @return array
     */
    private static function keys(array $state, int $id): array {
        return array_filter(
            $state,
            fn(string $key): bool => in_array($key, ["chapter.$id", "chapter.$id.format"], true)
                || str_starts_with($key, "file.chapter/$id/"),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Puts a chapter behind the one it once followed.
     *
     * @param array[] $list id => chapter
     * @param array[] $then the old list
     * @param int $id
     * @return array[]
     */
    private static function insert(array $list, array $then, int $id): array {
        $index = array_search($id, array_column($then, 'id'), true);
        $position = 0;
        for ($before = $index - 1; $before >= 0; $before--) {
            $found = array_search($then[$before]['id'], array_keys($list), true);
            if ($found !== false) {
                $position = $found + 1;
                break;
            }
        }
        return array_slice($list, 0, $position, true) + [$id => $then[$index]] + array_slice($list, $position, null, true);
    }

    #[\Override]
    public function guards(array $now, array $then): array {
        if (has_capability('mod/book:edit', $this->context)) {
            return [];
        }
        // Managing the activity does not include its chapters.
        $keys = preg_grep('~^(chapters$|chapter\.|file\.chapter/)~', array_map('strval', array_keys($now + $then)));
        return array_fill_keys($keys, 'locked');
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $this->drafts = $drafts;
    }

    #[\Override]
    public function finish(array $target): void {
        global $DB;
        $wanted = self::listed($target);
        $present = $this->chapters();
        foreach (array_diff_key($present, $wanted) as $chapter) {
            \core_tag_tag::remove_all_item_tags('mod_book', 'book_chapters', $chapter->id);
            get_file_storage()->delete_area_files($this->context->id, 'mod_book', 'chapter', $chapter->id);
            $DB->delete_records('book_chapters', ['id' => $chapter->id]);
            \mod_book\event\chapter_deleted::create_from_chapter($this->instance, $this->context, $chapter)->trigger();
        }
        $now = \local_rewind\local\state::read($this->cm, $this);
        $page = 0;
        foreach ($wanted as $id => $chapter) {
            $page++;
            $row = [
                'pagenum' => $page, 'subchapter' => $chapter['subchapter'], 'title' => $chapter['title'],
                'content' => (string)$target["chapter.$id"], 'contentformat' => (int)$target["chapter.$id.format"],
                'hidden' => $chapter['hidden'],
            ];
            $this->save_chapter($id, $row, $present[$id] ?? null);
            if (self::keys($now, $id) != self::keys($target, $id)) {
                $options = ['subdirs' => true, 'maxfiles' => -1, 'maxbytes' => 0];
                $draft = $this->drafts["chapter/$id"] ?? file_get_unused_draft_itemid();
                file_save_draft_area_files($draft, $this->context->id, 'mod_book', 'chapter', $id, $options);
            }
            \core_tag_tag::set_item_tags('mod_book', 'book_chapters', $id, $this->context, $chapter['tags']);
        }
    }

    /**
     * Saves one chapter. Moodle has no function for this, its own pages write to the table as well.
     *
     * @param int $id
     * @param array $row
     * @param stdClass|null $present
     */
    private function save_chapter(int $id, array $row, ?stdClass $present): void {
        global $DB;
        $time = \core\di::get(\core\clock::class)->time();
        if ($present) {
            if (array_diff_assoc($row, array_intersect_key((array)$present, $row))) {
                $DB->update_record('book_chapters', ['id' => $id, 'timemodified' => $time] + $row);
                $saved = $DB->get_record('book_chapters', ['id' => $id]);
                \mod_book\event\chapter_updated::create_from_chapter($this->instance, $this->context, $saved)->trigger();
            }
            return;
        }
        $row += [
            'id' => $id, 'bookid' => $this->instance->id, 'timecreated' => $time, 'timemodified' => $time, 'importsrc' => '',
        ];
        $DB->insert_record_raw('book_chapters', $row, false, false, true);
        $saved = $DB->get_record('book_chapters', ['id' => $id]);
        \mod_book\event\chapter_created::create_from_chapter($this->instance, $this->context, $saved)->trigger();
    }
}
