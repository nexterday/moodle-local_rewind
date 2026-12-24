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

namespace local_rewind\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Versions and restores of activities for custom reports. The content of a version is not offered.
 *
 * @package    local_rewind
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['local_rewind_snapshot', 'course_modules', 'modules'];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('numberversions', 'local_rewind');
    }

    #[\Override]
    public function initialise(): base {
        $version = $this->get_table_alias('local_rewind_snapshot');
        $module = $this->get_table_alias('modules');
        $joins = $this->module_joins();
        $name = $this->get_entity_name();

        $this->add_column((new column('timecreated', new lang_string('time'), $name))
            ->add_joins($this->get_joins())->set_type(column::TYPE_TIMESTAMP)->add_field("$version.timecreated")
            ->set_is_sortable(true)->add_callback([format::class, 'userdate']));
        $this->add_column((new column('source', new lang_string('whathappened', 'local_rewind'), $name))
            ->add_joins($this->get_joins())->set_type(column::TYPE_TEXT)->add_field("$version.source")
            ->set_is_sortable(true)
            ->add_callback(fn(?string $source): string => $source ? get_string("source_$source", 'local_rewind') : ''));
        $this->add_column((new column('changes', new lang_string('changes', 'local_rewind'), $name))
            ->add_joins($this->get_joins())->set_type(column::TYPE_INTEGER)->add_field("$version.changes")->set_is_sortable(true));
        $this->add_column((new column('type', new lang_string('activity'), $name))
            ->add_joins($this->get_joins())->add_joins($joins)->set_type(column::TYPE_TEXT)->add_field("$module.name", 'modname')
            ->set_is_sortable(true)
            ->add_callback(fn(?string $modname): string => $modname ? get_string('modulename', "mod_$modname") : ''));

        $filters = [
            new filter(date::class, 'timecreated', new lang_string('time'), $name, "$version.timecreated"),
            new filter(number::class, 'changes', new lang_string('changes', 'local_rewind'), $name, "$version.changes"),
            (new filter(select::class, 'source', new lang_string('whathappened', 'local_rewind'), $name, "$version.source"))
                ->set_options_callback(fn(): array => array_combine(
                    ['baseline', 'edit', 'structure', 'restore'],
                    array_map(
                        fn(string $source): string => get_string("source_$source", 'local_rewind'),
                        ['baseline', 'edit', 'structure', 'restore']
                    )
                )),
        ];
        foreach ($filters as $filter) {
            $filter->add_joins($this->get_joins());
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Joins to the type of the activity.
     *
     * @return string[]
     */
    private function module_joins(): array {
        [$version, $cm, $module] = [
            $this->get_table_alias('local_rewind_snapshot'), $this->get_table_alias('course_modules'),
            $this->get_table_alias('modules'),
        ];
        return [
            "LEFT JOIN {course_modules} $cm ON $cm.id = $version.cmid",
            "LEFT JOIN {modules} $module ON $module.id = $cm.module",
        ];
    }
}
