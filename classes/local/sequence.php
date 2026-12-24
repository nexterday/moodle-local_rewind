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
 * Finds what two lists have in common, with a limit for the work it may cost.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sequence {
    /**
     * Steps that turn one list into another. Equal and different steps take turns.
     *
     * @param string[] $a
     * @param string[] $b
     * @param int $budget largest table to calculate; above it, the middle part counts as replaced
     * @return array[] steps [equal, start in a, end in a, start in b, end in b], ends not included
     */
    public static function steps(array $a, array $b, int $budget = 1000000): array {
        $counta = count($a);
        $countb = count($b);
        $start = 0;
        while ($start < $counta && $start < $countb && $a[$start] === $b[$start]) {
            $start++;
        }
        $enda = $counta;
        $endb = $countb;
        while ($enda > $start && $endb > $start && $a[$enda - 1] === $b[$endb - 1]) {
            $enda--;
            $endb--;
        }
        $pairs = [];
        for ($i = 0; $i < $start; $i++) {
            $pairs[] = [$i, $i];
        }
        if (($enda - $start) * ($endb - $start) <= $budget) {
            foreach (self::common(array_slice($a, $start, $enda - $start), array_slice($b, $start, $endb - $start)) as [$i, $j]) {
                $pairs[] = [$start + $i, $start + $j];
            }
        }
        for ($i = $enda, $j = $endb; $i < $counta; $i++, $j++) {
            $pairs[] = [$i, $j];
        }
        return self::group($pairs, $counta, $countb);
    }

    /**
     * Positions of a longest common subsequence.
     *
     * @param string[] $a
     * @param string[] $b
     * @return array[] pairs of positions
     */
    private static function common(array $a, array $b): array {
        $counta = count($a);
        $countb = count($b);
        $lengths = array_fill(0, $counta + 1, null);
        $lengths[$counta] = new \SplFixedArray($countb + 1);
        for ($i = $counta - 1; $i >= 0; $i--) {
            $row = new \SplFixedArray($countb + 1);
            $below = $lengths[$i + 1];
            for ($j = $countb - 1; $j >= 0; $j--) {
                $row[$j] = $a[$i] === $b[$j] ? 1 + (int)$below[$j + 1] : max((int)$below[$j], (int)$row[$j + 1]);
            }
            $lengths[$i] = $row;
        }
        $pairs = [];
        for ($i = 0, $j = 0; $i < $counta && $j < $countb;) {
            if ($a[$i] === $b[$j]) {
                $pairs[] = [$i++, $j++];
            } else if ((int)$lengths[$i + 1][$j] >= (int)$lengths[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }
        return $pairs;
    }

    /**
     * Joins neighbours into steps.
     *
     * @param array[] $pairs
     * @param int $counta
     * @param int $countb
     * @return array[]
     */
    private static function group(array $pairs, int $counta, int $countb): array {
        $steps = [];
        $i = 0;
        $j = 0;
        foreach (array_merge($pairs, [[$counta, $countb]]) as [$nexti, $nextj]) {
            if ($nexti > $i || $nextj > $j) {
                $steps[] = [false, $i, $nexti, $j, $nextj];
            }
            if ($nexti === $counta && $nextj === $countb) {
                break;
            }
            $last = count($steps) - 1;
            if ($last >= 0 && $steps[$last][0]) {
                $steps[$last][2]++;
                $steps[$last][4]++;
            } else {
                $steps[] = [true, $nexti, $nexti + 1, $nextj, $nextj + 1];
            }
            $i = $nexti + 1;
            $j = $nextj + 1;
        }
        return $steps;
    }
}
