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
 * Settings of the administrator.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_rewind', new lang_string('pluginname', 'local_rewind'));
    $ADMIN->add('localplugins', $settings);
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configcheckbox(
            'local_rewind/enabled',
            new lang_string('enabled', 'local_rewind'),
            new lang_string('enabled_desc', 'local_rewind'),
            1
        ));
        $settings->add(new admin_setting_configmultiselect(
            'local_rewind/excluded',
            new lang_string('excluded', 'local_rewind'),
            new lang_string('excluded_desc', 'local_rewind'),
            [],
            core_component::get_plugin_list('mod') ? array_map(
                fn(string $name): string => get_string('pluginname', "mod_$name"),
                array_combine(
                    array_keys(core_component::get_plugin_list('mod')),
                    array_keys(core_component::get_plugin_list('mod'))
                )
            ) : []
        ));
        foreach (\local_rewind\local\config::DEFAULTS as $name => $default) {
            $settings->add(new admin_setting_configtext(
                "local_rewind/$name",
                new lang_string($name, 'local_rewind'),
                new lang_string("{$name}_desc", 'local_rewind'),
                $default,
                PARAM_INT
            ));
        }
    }
}

// Managers have the overview without the right to change settings.
$ADMIN->add('reports', new admin_externalpage(
    'local_rewind_report',
    new lang_string('pluginname', 'local_rewind'),
    new moodle_url('/local/rewind/report.php'),
    'local/rewind:viewreport'
));
