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

/**
 * Shows which words of a text differ.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class textdiff {
    /** @var int Largest table for the comparison of words in one place. */
    private const BUDGET = 400000;

    /** @var int Places with differences that are shown. */
    private const MAXPLACES = 60;

    /**
     * The places where two texts differ.
     *
     * @param string $now
     * @param string $then
     * @param int $format
     * @return array[]|null places with number and parts, or null if the text is too long
     */
    public static function places(string $now, string $then, int $format): ?array {
        if (max(strlen($now), strlen($then)) > blocks::MAXBYTES) {
            return null;
        }
        $nowblocks = blocks::split($now, $format);
        $thenblocks = blocks::split($then, $format);
        $places = [];
        foreach (blocks::steps($nowblocks, $thenblocks) as $number => [$equal, $froma, $toa, $fromb, $tob]) {
            if ($equal) {
                continue;
            }
            if (count($places) === self::MAXPLACES) {
                return null;
            }
            $a = self::words(array_slice($nowblocks, $froma, $toa - $froma), $format);
            $b = self::words(array_slice($thenblocks, $fromb, $tob - $fromb), $format);
            $places[] = ['number' => $number, 'parts' => self::parts($a, $b)];
        }
        return $places;
    }

    /**
     * The places where two lists of lines differ.
     *
     * @param string[] $now
     * @param string[] $then
     * @return array[] places with number and parts
     */
    public static function lines(array $now, array $then): array {
        $places = [];
        $words = fn(array $lines): array
            => $lines ? preg_split('/(\s+)/u', implode("\n", $lines), -1, PREG_SPLIT_DELIM_CAPTURE) : [];
        foreach (blocks::steps($now, $then) as $number => [$equal, $froma, $toa, $fromb, $tob]) {
            if (!$equal && count($places) < self::MAXPLACES) {
                $places[] = ['number' => $number, 'parts' => self::parts(
                    $words(array_slice($now, $froma, $toa - $froma)),
                    $words(array_slice($then, $fromb, $tob - $fromb))
                )];
            }
        }
        return $places;
    }

    /**
     * Words and the space between them.
     *
     * @param string[] $blocks
     * @param int $format
     * @return string[]
     */
    private static function words(array $blocks, int $format): array {
        $text = trim(implode("\n", array_map(fn(string $block): string => self::plain($block, $format), $blocks)));
        return $text === '' ? [] : preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    }

    /**
     * Readable text of a block. Pictures and other objects are named, so that a changed picture is a visible change.
     *
     * @param string $block
     * @param int $format
     * @return string
     */
    private static function plain(string $block, int $format): string {
        if (!in_array($format, [(int)FORMAT_HTML, (int)FORMAT_MOODLE], true)) {
            return $block;
        }
        $named = preg_replace_callback(
            '~<(img|video|audio|source|iframe|embed)\b[^>]*?\bsrc\s*=\s*("[^"]*"|\'[^\']*\')[^>]*>~i',
            fn(array $match): string => ' [' . s(rawurldecode(basename(trim($match[2], '"\'')))) . '] ',
            $block
        );
        return trim(html_to_text($named, 0, false));
    }

    /**
     * Pieces of text with a mark for what goes and what comes back.
     *
     * @param string[] $a words now
     * @param string[] $b words then
     * @return array[] pieces with text, goes and returns
     */
    private static function parts(array $a, array $b): array {
        $parts = [];
        $add = function (array $words, bool $goes, bool $returns) use (&$parts): void {
            if ($words) {
                $parts[] = ['text' => implode('', $words), 'goes' => $goes, 'returns' => $returns];
            }
        };
        foreach (sequence::steps($a, $b, self::BUDGET) as [$equal, $froma, $toa, $fromb, $tob]) {
            if ($equal) {
                $add(array_slice($a, $froma, $toa - $froma), false, false);
            } else {
                $add(array_slice($a, $froma, $toa - $froma), true, false);
                $add(array_slice($b, $fromb, $tob - $fromb), false, true);
            }
        }
        if (!$parts) {
            // Only the formatting differs, such as bold print or a link.
            return [['text' => get_string('formatting', 'local_rewind'), 'goes' => false, 'returns' => false]];
        }
        if (!array_filter($parts, fn(array $part): bool => $part['goes'] || $part['returns'])) {
            $parts[] = ['text' => ' (' . get_string('formatting', 'local_rewind') . ')', 'goes' => false, 'returns' => false];
        }
        return $parts;
    }
}
