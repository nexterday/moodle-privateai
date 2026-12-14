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

declare(strict_types=1);

namespace local_privateai\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Report builder entity for background AI jobs queued by any plugin.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job extends base {
    /**
     * Tables used by the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_privateai_jobs'];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('jobs:entity', 'local_privateai');
    }

    /**
     * Add columns, filters and conditions.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Status labels.
     *
     * @return array
     */
    public static function status_options(): array {
        $c = 'local_privateai';
        return [
            0 => get_string('jobs:status0', $c),
            1 => get_string('jobs:status1', $c),
            2 => get_string('jobs:status2', $c),
            3 => get_string('jobs:status3', $c),
        ];
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('local_privateai_jobs');
        $c = 'local_privateai';
        $columns = [];
        $columns[] = (new column('component', new lang_string('jobs:component', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.component")
            ->set_is_sortable(true);
        $columns[] = (new column('jobtype', new lang_string('jobs:jobtype', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.jobtype")
            ->set_is_sortable(true);
        $columns[] = (new column('status', new lang_string('jobs:status', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.status")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                if ($value === null) {
                    return '';
                }
                $labels = self::status_options();
                $classes = [0 => 'text-bg-secondary', 1 => 'text-bg-info', 2 => 'text-bg-success', 3 => 'text-bg-danger'];
                return \html_writer::span(
                    $labels[(int)$value] ?? (string)$value,
                    'badge ' . ($classes[(int)$value] ?? 'text-bg-secondary')
                );
            });
        $columns[] = (new column('attempts', new lang_string('jobs:attempts', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.attempts")
            ->set_is_sortable(true);
        $columns[] = (new column('error', new lang_string('jobs:error', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$alias}.error")
            ->add_callback(static function ($value): string {
                return $value === null ? '' : s(shorten_text((string)$value, 200));
            });
        foreach (['timecreated', 'timemodified'] as $field) {
            $columns[] = (new column($field, new lang_string('jobs:' . $field, $c), $this->get_entity_name()))
                ->add_joins($this->get_joins())
                ->set_type(column::TYPE_TIMESTAMP)
                ->add_field("{$alias}.{$field}")
                ->set_is_sortable(true)
                ->add_callback([format::class, 'userdate']);
        }
        return $columns;
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('local_privateai_jobs');
        $c = 'local_privateai';
        $filters = [];
        $filters[] = (new filter(
            text::class,
            'component',
            new lang_string('jobs:component', $c),
            $this->get_entity_name(),
            "{$alias}.component"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            text::class,
            'jobtype',
            new lang_string('jobs:jobtype', $c),
            $this->get_entity_name(),
            "{$alias}.jobtype"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            select::class,
            'status',
            new lang_string('jobs:status', $c),
            $this->get_entity_name(),
            "{$alias}.status"
        ))->add_joins($this->get_joins())->set_options_callback([self::class, 'status_options']);
        $filters[] = (new filter(
            number::class,
            'attempts',
            new lang_string('jobs:attempts', $c),
            $this->get_entity_name(),
            "{$alias}.attempts"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('jobs:timecreated', $c),
            $this->get_entity_name(),
            "{$alias}.timecreated"
        ))->add_joins($this->get_joins());
        return $filters;
    }
}
