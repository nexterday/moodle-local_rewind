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

namespace local_rewind\task;

use local_rewind\local\batch;
use local_rewind\local\config;

/**
 * Brings back many activities in the background, with the rights the person has when it runs.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class undo extends \core\task\adhoc_task {
    /**
     * Queues the task for the present user.
     *
     * @param array $source what to bring back, as for batch::from_source()
     * @param string[] $chosen course module id => hash of the state the user has seen
     * @param string $structure
     * @param bool $accepted
     */
    public static function queue(array $source, array $chosen, string $structure, bool $accepted): void {
        global $USER;
        $task = new self();
        $task->set_userid($USER->id);
        $task->set_custom_data(compact('source', 'chosen', 'structure', 'accepted'));
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('taskundo', 'local_rewind');
    }

    #[\Override]
    public function execute(): void {
        global $DB, $USER;
        $data = json_decode($this->get_custom_data_as_string(), true);
        $course = $DB->get_record('course', ['id' => $data['source']['courseid']]);
        if (!$course || !config::enabled()) {
            return;
        }
        $context = \context_course::instance($course->id);
        $allowed = can_access_course($course, $USER, '', true)
            && has_all_capabilities(
                ['local/rewind:viewcourse', 'local/rewind:restorecourse', 'moodle/course:update'],
                $context
            );
        $results = $allowed
            ? batch::from_source($data['source'])->run($data['chosen'], $data['structure'], $data['accepted']) : [];
        $failed = array_filter($results, fn(array $result): bool => $result['error'] !== '');
        $lines = [
            get_string('batchdone', 'local_rewind', count($results) - count($failed)),
            get_string('batchfailed', 'local_rewind', count($failed)),
        ];
        foreach ($failed as $result) {
            $lines[] = '– ' . html_entity_decode($result['name'], ENT_QUOTES) . ': ' . $result['error'];
        }
        if (!$allowed) {
            $lines = [get_string('norightanymore', 'local_rewind')];
        }
        $this->tell($course, implode("\n", $lines));
    }

    /**
     * Sends the result to the person.
     *
     * @param \stdClass $course
     * @param string $text
     */
    private function tell(\stdClass $course, string $text): void {
        global $USER;
        $message = new \core\message\message();
        $message->component = 'local_rewind';
        $message->name = 'undone';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $USER;
        $name = format_string($course->shortname, true, ['escape' => false]);
        $message->subject = get_string('undonesubject', 'local_rewind', $name);
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $course->id;
        $message->contexturl = (new \moodle_url('/local/rewind/course.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = get_string('coursehistory', 'local_rewind');
        message_send($message);
    }
}
