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

namespace local_aivideo\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use local_aivideo\local\jobs;

/**
 * Report builder entity for audio and video jobs.
 *
 * @package    local_aivideo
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
        return [jobs::TABLE];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('jobs:entity', 'local_aivideo');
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
     * Names of the statuses.
     *
     * @return string[]
     */
    public static function status_options(): array {
        $labels = array_map(fn(string $status): string => get_string('status:' . $status, 'local_aivideo'), jobs::STATUSES);
        return array_combine(jobs::STATUSES, $labels);
    }

    /**
     * Names of the kinds of jobs.
     *
     * @return string[]
     */
    public static function kind_options(): array {
        $kinds = array_keys(jobs::KINDS);
        return array_combine($kinds, array_map(fn(string $kind): string => get_string('kind:' . $kind, 'local_aivideo'), $kinds));
    }

    /**
     * Status as a badge, with the progress of a running job or the reason of a failed one.
     *
     * @param string|null $status Status.
     * @param \stdClass $row Row with status, progress and errormessage.
     * @return string HTML.
     */
    public static function format_status(?string $status, \stdClass $row): string {
        if ($status === null) {
            return '';
        }
        $classes = [jobs::READY => 'text-bg-success', jobs::REVIEW => 'text-bg-warning', jobs::FAILED => 'text-bg-danger',
            jobs::QUEUED => 'text-bg-secondary', jobs::CANCELLED => 'text-bg-secondary'];
        $label = self::status_options()[$status] ?? $status;
        if (in_array($status, jobs::WORKING, true)) {
            $label = get_string('jobs:progress', 'local_aivideo', (object)['status' => $label, 'percent' => (int)$row->progress]);
        }
        $html = \html_writer::span(s($label), 'badge ' . ($classes[$status] ?? 'text-bg-info'));
        if ($status === jobs::FAILED && (string)$row->errormessage !== '') {
            $html .= \html_writer::div(s($row->errormessage), 'small text-body-secondary mt-1');
        }
        return $html;
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias(jobs::TABLE);
        $c = 'local_aivideo';
        $columns = [];
        $columns[] = (new column('title', new lang_string('jobs:name', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.title, {$alias}.contextid")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $value, \stdClass $row): string {
                $context = \context::instance_by_id((int)$row->contextid, IGNORE_MISSING) ?: \context_system::instance();
                return format_string((string)$value, true, ['context' => $context]);
            });
        $columns[] = (new column('jobkind', new lang_string('jobs:kind', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.jobkind")
            ->set_is_sortable(true)
            ->add_callback(static fn(?string $value): string => self::kind_options()[$value] ?? (string)$value);
        $columns[] = (new column('status', new lang_string('jobs:status', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$alias}.status, {$alias}.progress, {$alias}.errormessage")
            ->set_is_sortable(true, ["{$alias}.status"])
            ->add_callback([self::class, 'format_status']);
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
        $alias = $this->get_table_alias(jobs::TABLE);
        $filters = [];
        $definitions = ['title' => [text::class, 'jobs:name', null], 'jobkind' => [select::class, 'jobs:kind', 'kind_options'],
            'status' => [select::class, 'jobs:status', 'status_options'], 'timecreated' => [date::class, 'jobs:timecreated', null]];
        foreach ($definitions as $field => [$class, $label, $options]) {
            $filter = (new filter(
                $class,
                $field,
                new lang_string($label, 'local_aivideo'),
                $this->get_entity_name(),
                "{$alias}.{$field}"
            ))->add_joins($this->get_joins());
            $filters[] = $options ? $filter->set_options_callback([self::class, $options]) : $filter;
        }
        return $filters;
    }
}
