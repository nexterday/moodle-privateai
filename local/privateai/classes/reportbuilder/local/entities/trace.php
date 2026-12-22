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
use local_privateai\local\trace_view;

/**
 * Report builder entity for the traces of AI requests.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trace extends base {
    /**
     * Tables used by the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_privateai_traces'];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('xray:entity', 'local_privateai');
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
     * One column.
     *
     * @param string $name Field, also the end of the title string.
     * @param int $type Column type.
     * @return column
     */
    private function make_column(string $name, int $type): column {
        $alias = $this->get_table_alias('local_privateai_traces');
        return (new column($name, new lang_string('xray:' . $name, 'local_privateai'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type($type)
            ->add_field("{$alias}.{$name}")
            ->set_is_sortable(true);
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        return [
            $this->make_column('timecreated', column::TYPE_TIMESTAMP)->add_callback([format::class, 'userdate']),
            $this->make_column('component', column::TYPE_TEXT),
            $this->make_column('purpose', column::TYPE_TEXT)
                ->add_callback(static fn($value): string => $value === null ? '' : s(trace_view::purpose_name((string)$value))),
            $this->make_column('status', column::TYPE_TEXT)->add_callback(static function ($value): string {
                if ($value === null) {
                    return '';
                }
                $classes = ['ok' => 'text-bg-success', 'refused' => 'text-bg-warning', 'failed' => 'text-bg-danger'];
                return \html_writer::span(
                    s(trace_view::status_options()[$value] ?? $value),
                    'badge ' . ($classes[$value] ?? 'text-bg-secondary')
                );
            }),
            $this->make_column('errorcode', column::TYPE_TEXT),
            $this->make_column('totalms', column::TYPE_INTEGER),
        ];
    }

    /**
     * One filter.
     *
     * @param string $class Filter class.
     * @param string $name Field, also the end of the title string.
     * @return filter
     */
    private function make_filter(string $class, string $name): filter {
        $alias = $this->get_table_alias('local_privateai_traces');
        return (new filter(
            $class,
            $name,
            new lang_string('xray:' . $name, 'local_privateai'),
            $this->get_entity_name(),
            "{$alias}.{$name}"
        ))->add_joins($this->get_joins());
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        return [
            $this->make_filter(select::class, 'status')->set_options_callback([trace_view::class, 'status_options']),
            $this->make_filter(text::class, 'component'),
            $this->make_filter(text::class, 'errorcode'),
            $this->make_filter(number::class, 'totalms'),
            $this->make_filter(date::class, 'timecreated'),
        ];
    }
}
