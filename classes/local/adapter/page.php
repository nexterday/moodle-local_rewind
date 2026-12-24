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
 * Page.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page extends displayed {
    #[\Override]
    protected function ignored(): array {
        return ['legacyfiles', 'legacyfileslast'];
    }

    #[\Override]
    public function areas(): array {
        return parent::areas() + ['content' => ['mod_page', 'content', 0]];
    }

    #[\Override]
    public function texts(): array {
        return ['instance.content' => ['instance.contentformat', 'content']] + parent::texts();
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        parent::prepare($data, $target, $drafts);
        $data->page = [
            'text' => (string)$target['instance.content'],
            'format' => $target['instance.contentformat'],
            'itemid' => $drafts['content'],
        ];
    }
}
