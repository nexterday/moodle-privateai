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

namespace local_privateai\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\system_report;
use lang_string;
use local_privateai\reportbuilder\local\entities\job;

/**
 * System report listing background AI jobs, their state and errors.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs extends system_report {
    /**
     * Main table, entities, columns and filters.
     */
    protected function initialise(): void {
        $entity = new job();
        $alias = $entity->get_table_alias('local_privateai_jobs');
        $this->set_main_table('local_privateai_jobs', $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id");

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->add_entity($userentity->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_columns_from_entities(['job:component', 'job:jobtype', 'user:fullname', 'job:status', 'job:attempts',
            'job:error', 'job:timecreated', 'job:timemodified']);
        $this->get_column('user:fullname')->set_title(new lang_string('jobs:requestedby', 'local_privateai'));
        $this->set_initial_sort_column('job:timecreated', SORT_DESC);
        $this->add_filters_from_entities(['job:component', 'job:jobtype', 'job:status', 'job:attempts', 'job:timecreated']);
        $this->set_downloadable(true, get_string('jobs:title', 'local_privateai'));
    }

    /**
     * Only plugin managers see the job list.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('local/privateai:manage', \context_system::instance());
    }

    /**
     * Report name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('jobs:title', 'local_privateai');
    }
}
