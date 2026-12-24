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

/**
 * Command line: status, first recording and clean-up.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unknown] = cli_get_params(
    ['help' => false, 'status' => false, 'record' => false, 'cleanup' => false],
    ['h' => 'help', 's' => 'status', 'r' => 'record', 'c' => 'cleanup']
);
if ($unknown) {
    cli_error(get_string('cliunknowoption', 'core_admin', implode(PHP_EOL, $unknown)));
}
if ($options['help'] || !array_filter($options)) {
    cli_writeln('Rewind: history and undo of activities.

Options:
 -s, --status   Show what is stored
 -r, --record   Record a first version of all activities that have none
 -c, --cleanup  Remove versions that are too old
 -h, --help     This help

Example:
$ php local/rewind/cli/rewind.php --status');
    exit(0);
}
if ($options['record']) {
    $task = new \local_rewind\task\first_recording();
    do {
        $waiting = \local_rewind\local\statistics::totals()['waiting'];
        $task->execute();
        $left = \local_rewind\local\statistics::totals()['waiting'];
        cli_writeln("Activities without a version: $left");
    } while ($left && $left < $waiting);
}
if ($options['cleanup']) {
    (new \local_rewind\task\cleanup())->execute();
}
if ($options['status']) {
    foreach (\local_rewind\local\statistics::totals() as $name => $value) {
        cli_writeln(str_pad($name, 16) . (is_array($value) ? json_encode($value) : (string)$value));
    }
}
