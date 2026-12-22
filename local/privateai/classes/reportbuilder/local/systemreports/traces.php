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
use core_reportbuilder\local\report\action;
use core_reportbuilder\system_report;
use lang_string;
use local_privateai\reportbuilder\local\entities\trace;

/**
 * System report listing recent AI requests with their outcome and duration.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class traces extends system_report {
    /**
     * Main table, entities, columns and filters.
     */
    protected function initialise(): void {
        $entity = new trace();
        $alias = $entity->get_table_alias('local_privateai_traces');
        $this->set_main_table('local_privateai_traces', $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id, {$alias}.traceid");

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->add_entity($userentity->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_columns_from_entities(['trace:timecreated', 'user:fullname', 'trace:component', 'trace:purpose', 'trace:status',
            'trace:errorcode', 'trace:totalms']);
        $this->get_column('user:fullname')->set_title(new lang_string('jobs:requestedby', 'local_privateai'));
        $this->set_initial_sort_column('trace:timecreated', SORT_DESC);
        $this->add_filters_from_entities(['trace:status', 'trace:component', 'user:fullname', 'trace:errorcode', 'trace:totalms',
            'trace:timecreated']);
        $this->add_action(new action(
            new \moodle_url('/local/privateai/xray.php', ['traceid' => ':traceid']),
            new \pix_icon('i/search', ''),
            [],
            false,
            new lang_string('xray:open', 'local_privateai')
        ));
        $this->set_downloadable(true, get_string('xray:title', 'local_privateai'));
    }

    /**
     * Only people who may open Mission Control see who made a request.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('local/privateai:missioncontrol', \context_system::instance());
    }

    /**
     * Report name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('xray:title', 'local_privateai');
    }
}
