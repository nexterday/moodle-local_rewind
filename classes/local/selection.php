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

namespace local_rewind\local;

use local_rewind\local\adapter\base;

/**
 * Settings that only make sense together, and what a teacher has chosen to bring back.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class selection {
    /**
     * Constructor.
     *
     * @param string[]|null $bundles names of chosen bundles, null for everything
     * @param array[] $places bundle => numbers of chosen places in its text
     */
    public function __construct(
        /** @var string[]|null */
        private readonly ?array $bundles = null,
        /** @var array[] */
        private readonly array $places = [],
    ) {
    }

    /**
     * Reads the choice from a form.
     *
     * @param string[] $bundles
     * @param string[] $places such as "instance.content#3"
     * @return self
     */
    public static function from_form(array $bundles, array $places): self {
        $numbers = [];
        foreach ($places as $place) {
            if (preg_match('/^([a-z0-9_.]+)#(\d{1,6})$/', $place, $match) && !in_array($match[1], $bundles, true)) {
                $numbers[$match[1]][] = (int)$match[2];
            }
        }
        return new self($bundles, $numbers);
    }

    /**
     * The bundle a state key belongs to.
     *
     * @param base $adapter
     * @param string $key
     * @return string
     */
    public static function bundle(base $adapter, string $key): string {
        foreach ($adapter->texts() as $text => [$format, $area]) {
            if ($key === $text || $key === $format || str_starts_with($key, "file.$area/")) {
                return $text;
            }
        }
        if (in_array($key, restorer::completion_keys($adapter), true)) {
            return 'cm.completion';
        }
        return $adapter->bundle($key);
    }

    /**
     * Whether everything is chosen.
     *
     * @return bool
     */
    public function all(): bool {
        return $this->bundles === null;
    }

    /**
     * Whether a bundle comes back as a whole.
     *
     * @param string $bundle
     * @return bool
     */
    public function has(string $bundle): bool {
        return $this->bundles === null || in_array($bundle, $this->bundles, true);
    }

    /**
     * Chosen places in the text of a bundle.
     *
     * @param string $bundle
     * @return int[]
     */
    public function places(string $bundle): array {
        return $this->places[$bundle] ?? [];
    }

    /**
     * Puts the chosen part of an earlier state into the present one.
     *
     * @param base $adapter
     * @param array $now
     * @param array $target complete target state
     * @return array
     */
    public function apply(base $adapter, array $now, array $target): array {
        if ($this->all()) {
            return $target;
        }
        $result = $now;
        foreach (array_keys($now + $target) as $key) {
            if ($this->has(self::bundle($adapter, $key))) {
                unset($result[$key]);
                if (array_key_exists($key, $target)) {
                    $result[$key] = $target[$key];
                }
            }
        }
        foreach ($adapter->texts() as $key => [$format, $area]) {
            if ($this->places($key) && ($now[$format] ?? null) === ($target[$format] ?? null)) {
                [$result[$key], $back] = blocks::merge(
                    (string)$now[$key],
                    (string)$target[$key],
                    (int)$now[$format],
                    $this->places($key)
                );
                $result = self::files($area, implode('', $back), $target) + $result;
            }
        }
        return $result;
    }

    /**
     * Files that a text refers to.
     *
     * @param string $area
     * @param string $text
     * @param array $target
     * @return array state keys of files
     */
    private static function files(string $area, string $text, array $target): array {
        $files = [];
        preg_match_all('~@@PLUGINFILE@@(/[^"\'?#\s>)]+)~', $text, $matches);
        foreach ($matches[1] as $path) {
            $key = "file.$area" . rawurldecode(html_entity_decode($path));
            if (isset($target[$key])) {
                $files[$key] = $target[$key];
            }
        }
        return $files;
    }
}
