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

namespace local_privateai\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\course_plan;

/**
 * Store the changes of a teacher to a course plan (local_privateai_save_course_plan).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_course_plan extends external_api {
    /**
     * Parameters. All texts are plain text and cleaned when they are stored.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'planid' => new external_value(PARAM_INT, 'Plan id'),
            'version' => new external_value(PARAM_INT, 'Version the changes are based on'),
            'name' => new external_value(PARAM_RAW, 'Name of the plan'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'title' => new external_value(PARAM_RAW, 'Title'),
                'summary' => new external_value(PARAM_RAW, 'What learners will learn'),
                'cards' => new external_multiple_structure(new external_single_structure([
                    'type' => new external_value(PARAM_PLUGIN, 'Activity type'),
                    'title' => new external_value(PARAM_RAW, 'Name of the activity'),
                    'description' => new external_value(PARAM_RAW, 'Description'),
                    'points' => new external_multiple_structure(new external_value(PARAM_RAW, 'Point of the outline')),
                ]), 'Activities in their order'),
            ]), 'All sections in their order'),
        ]);
    }

    /**
     * Store a plan.
     *
     * @param int $planid Plan id.
     * @param int $version Version the changes are based on.
     * @param string $name Name.
     * @param array[] $sections Sections.
     * @return array
     */
    public static function execute(int $planid, int $version, string $name, array $sections): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('planid', 'version', 'name', 'sections'));
        $plan = course_plan::require_own($params['planid']);
        $context = \context_course::instance($plan->courseid);
        self::validate_context($context);
        require_capability('local/privateai:buildcourse', $context);
        if (!course_plan::is_available($context)) {
            throw new \moodle_exception('error:featureoff', 'local_privateai');
        }
        return ['version' => course_plan::save($plan->id, $params['version'], $params['name'], $params['sections'])];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['version' => new external_value(PARAM_INT, 'New version')]);
    }
}
