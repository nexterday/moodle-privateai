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
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\context_settings;
use local_privateai\local\insights;

/**
 * Tell the teachers of a course that an answer was wrong, without a name (local_privateai_report_answer).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_answer extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'question' => new external_value(PARAM_RAW, 'Question of the learner'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $courseid Course.
     * @param string $question Question.
     * @return array
     */
    public static function execute(int $courseid, string $question): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'question'));
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        require_capability('local/privateai:use', $context);
        $takes = insights::takes_reports(context_settings::resolve($context));
        return ['reported' => $takes && insights::report((int)$context->instanceid, (int)$USER->id, $params['question'])];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'reported' => new external_value(PARAM_BOOL, 'False when the question is not stored any more'),
        ]);
    }
}
