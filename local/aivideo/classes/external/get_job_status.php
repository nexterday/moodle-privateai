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

namespace local_aivideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\output\job_status;

/**
 * How far a job is (local_aivideo_get_job_status).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_job_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['jobid' => new external_value(PARAM_INT, 'Job id')]);
    }

    /**
     * Status of a job for people who may see the jobs of its course, or who started it.
     *
     * @param int $jobid Job id.
     * @return array
     */
    public static function execute(int $jobid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['jobid' => $jobid]);
        $job = jobs::get($params['jobid']);
        $context = $job ? \context::instance_by_id($job->contextid, IGNORE_MISSING) : false;
        if (!$context) {
            throw new \moodle_exception('error:nojob', 'local_aivideo');
        }
        self::validate_context($context);
        if (!files::can_see_job($job, (int)$USER->id)) {
            throw new \moodle_exception('error:nojob', 'local_aivideo');
        }
        return job_status::export($job);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'jobid' => new external_value(PARAM_INT, 'Job id'),
            'status' => new external_value(PARAM_ALPHA, 'Status'),
            'label' => new external_value(PARAM_TEXT, 'Status in words'),
            'active' => new external_value(PARAM_BOOL, 'Whether the work goes on'),
            'ready' => new external_value(PARAM_BOOL, 'Whether the result is ready, or a plan waits for a person'),
            'failed' => new external_value(PARAM_BOOL, 'Whether the job was given up'),
            'progress' => new external_value(PARAM_INT, 'Percent'),
            'error' => new external_value(PARAM_TEXT, 'What went wrong, empty when nothing did'),
            'transcripturl' => new external_value(PARAM_URL, 'Page with the result, empty when there is none'),
            'readylabel' => new external_value(PARAM_TEXT, 'What to say when the result is ready'),
            'linklabel' => new external_value(PARAM_TEXT, 'Text of the link to the result'),
        ]);
    }
}
