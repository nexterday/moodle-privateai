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

/**
 * Job status (local_privateai_get_job).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_job extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['jobid' => new external_value(PARAM_INT, 'Job id')]);
    }

    /**
     * Get a job the user owns (or any job for managers).
     *
     * @param int $jobid Job id.
     * @return array
     */
    public static function execute(int $jobid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['jobid' => $jobid]);
        $context = \context_system::instance();
        self::validate_context($context);
        $job = \local_privateai\api::get_job((int)$params['jobid']);
        if (!$job || ($job->userid !== (int)$USER->id && !has_capability('local/privateai:manage', $context))) {
            throw new \moodle_exception('error:jobnotfound', 'local_privateai');
        }
        return [
            'id' => $job->id,
            'component' => $job->component,
            'jobtype' => $job->jobtype,
            'status' => $job->status,
            'result' => $job->result !== null ? json_encode($job->result) : '',
            'error' => (string)$job->error,
            'timemodified' => $job->timemodified,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Job id'),
            'component' => new external_value(PARAM_COMPONENT, 'Component'),
            'jobtype' => new external_value(PARAM_ALPHANUMEXT, 'Job type'),
            'status' => new external_value(PARAM_INT, '0 queued, 1 running, 2 done, 3 failed'),
            'result' => new external_value(PARAM_RAW, 'Result as JSON, empty until done'),
            'error' => new external_value(PARAM_TEXT, 'Last error'),
            'timemodified' => new external_value(PARAM_INT, 'Last change'),
        ]);
    }
}
