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

use local_rewind\local\state;
use stdClass;

/**
 * Folder.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class folder extends base {
    /** @var int draft area with the files to bring back */
    private int $draft = 0;

    #[\Override]
    public function areas(): array {
        return parent::areas() + ['content' => ['mod_folder', 'content', 0]];
    }

    /**
     * Folders without a file.
     *
     * @return \stored_file[] path => entry of the folder
     */
    private function empty_folders(): array {
        $entries = get_file_storage()->get_area_files($this->context->id, 'mod_folder', 'content', 0, 'filepath, filename');
        $files = array_filter($entries, fn(\stored_file $entry): bool => !$entry->is_directory());
        $paths = array_map(fn(\stored_file $file): string => $file->get_filepath(), $files);
        $empty = [];
        foreach ($entries as $entry) {
            $path = $entry->get_filepath();
            $used = array_filter($paths, fn(string $other): bool => str_starts_with($other, $path));
            if ($entry->is_directory() && $path !== '/' && !$used) {
                $empty[$path] = $entry;
            }
        }
        return $empty;
    }

    #[\Override]
    public function extra(): array {
        $paths = array_keys($this->empty_folders());
        sort($paths, SORT_STRING);
        return ['emptyfolders' => json_encode($paths)];
    }

    #[\Override]
    public function describe(string $key, ?string $value): ?string {
        if ($key !== 'emptyfolders') {
            return null;
        }
        return implode(', ', json_decode((string)$value, true) ?: []) ?: get_string('empty', 'local_rewind');
    }

    #[\Override]
    public function prepare(stdClass $data, array $target, array $drafts): void {
        $data->files = 0;
        $this->draft = $drafts['content'];
    }

    #[\Override]
    public function finish(array $target): void {
        $chosen = fn(array $state): array => array_filter(
            $state,
            fn(string $key): bool => str_starts_with($key, 'file.content/'),
            ARRAY_FILTER_USE_KEY
        );
        if ($chosen(state::read($this->cm, $this)) != $chosen($target)) {
            // Moodle takes the files of a folder from the request, not from the form data.
            file_save_draft_area_files($this->draft, $this->context->id, 'mod_folder', 'content', 0, ['subdirs' => true]);
        }
        $wanted = json_decode($target['emptyfolders'], true);
        foreach (array_diff_key($this->empty_folders(), array_flip($wanted)) as $folder) {
            $folder->delete();
        }
        foreach ($wanted as $path) {
            get_file_storage()->create_directory($this->context->id, 'mod_folder', 'content', 0, $path);
        }
    }
}
