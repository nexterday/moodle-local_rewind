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
 * Forum. Discussions, posts, subscriptions and ratings belong to the people who made them and never change.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum extends base {
    #[\Override]
    public function can_restore(): bool {
        global $DB;
        // Moodle rewrites the only discussion of such a forum with every save. With more of them it does not know which to take.
        return $this->instance->type !== 'single'
            || $DB->count_records('forum_discussions', ['forum' => $this->instance->id]) === 1;
    }

    #[\Override]
    public function bundle(string $key): string {
        return match ($key) {
            'instance.assesstimestart', 'instance.assesstimefinish', 'instance.scale' => 'instance.assessed',
            'instance.warnafter', 'instance.blockperiod' => 'instance.blockafter',
            'instance.rssarticles' => 'instance.rsstype',
            default => $key,
        };
    }

    #[\Override]
    public function order(): array {
        return [
            ['instance.duedate', 'instance.cutoffdate'],
            ['instance.assesstimestart', 'instance.assesstimefinish'],
        ];
    }

    #[\Override]
    public function guards(array $now, array $then): array {
        global $DB;
        $guards = [];
        $single = in_array('single', [$now['instance.type'], $then['instance.type'] ?? null], true);
        if ($single || $DB->record_exists('forum_discussions', ['forum' => $this->instance->id])) {
            $guards['instance.type'] = 'hasposts';
        }
        if ($this->has_ratings()) {
            $guards['instance.assessed'] = $guards['instance.scale'] = 'hasgrades';
        }
        if ($DB->record_exists_select('forum_grades', 'forum = ? AND grade IS NOT NULL', [$this->instance->id])) {
            $guards['instance.grade_forum'] = 'hasgrades';
        }
        return $guards;
    }

    /**
     * Whether posts were rated.
     *
     * @return bool
     */
    private function has_ratings(): bool {
        global $DB;
        return $DB->record_exists('rating', ['contextid' => $this->context->id, 'component' => 'mod_forum']);
    }

    #[\Override]
    public function effects(array $now, array $target): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $effects = parent::effects($now, $target);
        $key = 'instance.forcesubscribe';
        if ($now[$key] != $target[$key] && in_array($target[$key], [FORUM_INITIALSUBSCRIBE, FORUM_FORCESUBSCRIBE])) {
            $effects[$key] = 'subscribes';
        }
        return $effects;
    }

    #[\Override]
    public function student_sources(): array {
        $id = ['id' => $this->instance->id];
        $context = ['context' => $this->context->id];
        // The first post of a forum with a single discussion is the description, which belongs to the teacher.
        $first = $this->instance->type === 'single' ? ' AND t.parent <> 0' : '';
        return [
            'posts' => [
                'from' => '{forum_posts} t JOIN {forum_discussions} d ON d.id = t.discussion', 'where' => "d.forum = :id$first",
                'params' => $id,
            ],
            'discussions' => [
                'from' => '{forum_discussions} t', 'where' => 't.forum = :id', 'params' => $id,
                'ignore' => $first ? ['name'] : [],
            ],
            'ratings' => ['from' => '{rating} t', 'where' => 't.contextid = :context', 'params' => $context],
            'marking' => ['from' => '{forum_grades} t', 'where' => 't.forum = :id', 'params' => $id],
            'subscriptions' => ['from' => '{forum_subscriptions} t', 'where' => 't.forum = :id', 'params' => $id],
            'discussionsubscriptions' => ['from' => '{forum_discussion_subs} t', 'where' => 't.forum = :id', 'params' => $id],
            'digests' => ['from' => '{forum_digests} t', 'where' => 't.forum = :id', 'params' => $id],
            'read' => ['from' => '{forum_read} t', 'where' => 't.forumid = :id', 'params' => $id],
        ] + parent::student_sources();
    }

    #[\Override]
    public function work(): int {
        global $DB;
        $first = $this->instance->type === 'single' ? 'AND p.parent <> 0' : '';
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {forum_posts} p
               JOIN {forum_discussions} d ON d.id = p.discussion
              WHERE d.forum = ? $first",
            [$this->instance->id]
        );
    }

    #[\Override]
    public function completion_columns(): array {
        return ['completiondiscussions', 'completionreplies', 'completionposts'];
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $data->ratingtime = (int)($target['instance.assesstimestart'] || $target['instance.assesstimefinish']);
        foreach ($this->completion_columns() as $column) {
            $data->$column = (int)$target["instance.$column"];
            $data->{"{$column}enabled"} = (int)!empty($data->$column);
        }
    }

    #[\Override]
    public function finish(array $target): void {
        global $DB;
        if ($this->instance->type !== 'single') {
            return;
        }
        // Moodle copies the description into the first post, but its files only if they come from the form.
        $post = (int)$DB->get_field('forum_discussions', 'firstpost', ['forum' => $this->instance->id], MUST_EXIST);
        $storage = get_file_storage();
        $storage->delete_area_files($this->context->id, 'mod_forum', 'post', $post);
        foreach ($storage->get_area_files($this->context->id, 'mod_forum', 'intro', 0, 'id', false) as $file) {
            $storage->create_file_from_storedfile(['filearea' => 'post', 'itemid' => $post], $file);
        }
    }
}
