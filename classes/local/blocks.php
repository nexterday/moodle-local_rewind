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
 * Takes a long text apart into paragraphs, lists, tables and so on, and puts it together again without changing a byte.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blocks {
    /** @var int Longest text that is compared in detail. */
    public const MAXBYTES = 200000;

    /** @var int Largest table for the comparison of blocks. */
    private const BUDGET = 250000;

    /** @var string[] Elements without an end tag. */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    /**
     * The blocks of a text. Joined together they are the text again.
     *
     * @param string $text
     * @param int $format FORMAT_* constant
     * @return string[]
     */
    public static function split(string $text, int $format = FORMAT_HTML): array {
        if ($text === '') {
            return [];
        }
        if (!in_array($format, [(int)FORMAT_HTML, (int)FORMAT_MOODLE], true)) {
            return preg_split('/(?<=\n)(?=[^\n])(?<=\n\n)/', $text) ?: [$text];
        }
        $pattern = '~<!--.*?-->|<(script|style|textarea)\b[^>]*>.*?</\1\s*>|' .
            '<(/?)([a-z][a-z0-9-]*)((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>~is';
        if (!preg_match_all($pattern, $text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [$text];
        }
        $ends = [];
        $open = [];
        foreach ($tags as $tag) {
            $name = strtolower($tag[3][0] ?? '');
            if ($name === '' || in_array($name, self::VOID, true) || str_ends_with($tag[4][0], '/')) {
                continue;
            }
            if ($tag[2][0] === '') {
                $open[] = $name;
                continue;
            }
            if (array_pop($open) !== $name) {
                // Not well-formed: nobody can say where a block ends, so the text stays in one piece.
                return [$text];
            }
            if (!$open) {
                $ends[] = $tag[0][1] + strlen($tag[0][0]);
            }
        }
        return $open ? [$text] : self::cut($text, $ends);
    }

    /**
     * Cuts a text at the given places. White space belongs to the block before it.
     *
     * @param string $text
     * @param int[] $ends
     * @return string[]
     */
    private static function cut(string $text, array $ends): array {
        $blocks = [];
        $from = 0;
        foreach ($ends as $end) {
            $end += strspn($text, " \t\r\n", $end);
            $blocks[] = substr($text, $from, $end - $from);
            $from = $end;
        }
        if ($from < strlen($text)) {
            $blocks[] = substr($text, $from);
        }
        return $blocks;
    }

    /**
     * Steps from the present text to the earlier one. Neighbours that were changed one by one are steps of their own.
     *
     * @param string[] $now
     * @param string[] $then
     * @return array[] steps like those of sequence::steps()
     */
    public static function steps(array $now, array $then): array {
        $steps = [];
        foreach (sequence::steps(array_map('trim', $now), array_map('trim', $then), self::BUDGET) as $step) {
            [$equal, $froma, $toa, $fromb, $tob] = $step;
            if ($equal || $toa - $froma !== $tob - $fromb) {
                $steps[] = $step;
                continue;
            }
            for ($i = 0; $i < $toa - $froma; $i++) {
                $steps[] = [false, $froma + $i, $froma + $i + 1, $fromb + $i, $fromb + $i + 1];
            }
        }
        return $steps;
    }

    /**
     * The present text with some places as they were earlier.
     *
     * @param string $now
     * @param string $then
     * @param int $format
     * @param int[] $chosen numbers of the steps to bring back
     * @return array [text, the blocks that came back]
     */
    public static function merge(string $now, string $then, int $format, array $chosen): array {
        $nowblocks = self::split($now, $format);
        $thenblocks = self::split($then, $format);
        $text = '';
        $back = [];
        foreach (self::steps($nowblocks, $thenblocks) as $number => [$equal, $froma, $toa, $fromb, $tob]) {
            if (!$equal && in_array($number, $chosen, true)) {
                $part = array_slice($thenblocks, $fromb, $tob - $fromb);
                $back = array_merge($back, $part);
            } else {
                $part = array_slice($nowblocks, $froma, $toa - $froma);
            }
            $text .= implode('', $part);
        }
        return [$text, $back];
    }
}
