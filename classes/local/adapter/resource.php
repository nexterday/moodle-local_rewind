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
 * File.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resource extends displayed {
    #[\Override]
    protected function ignored(): array {
        return ['tobemigrated', 'legacyfiles', 'legacyfileslast'];
    }

    #[\Override]
    public function areas(): array {
        return parent::areas() + ['content' => ['mod_resource', 'content', 0]];
    }

    /**
     * The files, the one that opens first.
     *
     * @return \stored_file[]
     */
    private function files(): array {
        $storage = get_file_storage();
        return $storage->get_area_files($this->context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id', false);
    }

    #[\Override]
    public function extra(): array {
        $first = array_values($this->files())[0] ?? null;
        return ['mainfile' => $first ? $first->get_filepath() . $first->get_filename() : ''];
    }

    #[\Override]
    public function bundle(string $key): string {
        return $key === 'mainfile' || str_starts_with($key, 'file.content/') ? 'mainfile' : parent::bundle($key);
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        parent::prepare($data, $target, $drafts);
        $data->files = $drafts['content'];
    }

    #[\Override]
    public function finish(array $target): void {
        parent::finish($target);
        foreach ($this->files() as $file) {
            $file->set_sortorder((int)($file->get_filepath() . $file->get_filename() === $target['mainfile']));
        }
    }
}
