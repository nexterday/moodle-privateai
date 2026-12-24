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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Pages of the workflow recipes for Behat.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_privateai_workflows extends behat_base {
    /**
     * Pages of a course for "I am on the "C1" "tool_privateai_workflows > ..." page".
     *
     * | Page     | Identifier        | Description                |
     * | Recipes  | Course short name | The recipes of the course  |
     *
     * @param string $type Page name.
     * @param string $identifier Course short name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        if (strtolower($type) !== 'recipes') {
            throw new Exception('Unknown page "' . $type . '"');
        }
        return new moodle_url('/admin/tool/privateai_workflows/index.php', ['courseid' => $this->get_course_id($identifier)]);
    }

    /**
     * Let recipes look at the last week, as if they had been switched on earlier.
     *
     * @Given the workflow recipes of :shortname have been on for a week
     * @param string $shortname Course short name.
     */
    public function recipes_on_for_a_week(string $shortname): void {
        global $DB;
        $rules = $DB->get_records('tool_privateai_workflows_rule', ['courseid' => $this->get_course_id($shortname)]);
        foreach ($rules as $rule) {
            $DB->update_record('tool_privateai_workflows_rule', (object)['id' => $rule->id, 'timeactive' => time() - WEEKSECS,
                'timechecked' => time() - WEEKSECS]);
        }
    }
}
