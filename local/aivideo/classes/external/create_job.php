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
use local_aivideo\local\jobs;
use local_aivideo\local\recordings;

/**
 * Start a transcript (local_aivideo_create_job).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_job extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'kind' => new external_value(PARAM_ALPHA, 'Kind of job: transcribe'),
            'fileid' => new external_value(PARAM_INT, 'Id of the audio or video file'),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Language that is spoken, empty to detect it', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Start a job, or find the one that exists for the same recording.
     *
     * @param string $kind Kind of job.
     * @param int $fileid File id.
     * @param string $language Language code.
     * @return array
     */
    public static function execute(string $kind, int $fileid, string $language = ''): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('kind', 'fileid', 'language'));
        if ($params['kind'] !== 'transcribe') {
            throw new \moodle_exception('error:nopipeline', 'local_aivideo');
        }
        $file = get_file_storage()->get_file_by_id($params['fileid']);
        $context = $file ? \context::instance_by_id((int)$file->get_contextid(), IGNORE_MISSING) : false;
        if (!$context || !$context->get_course_context(false)) {
            throw new \moodle_exception('error:norecording', 'local_aivideo');
        }
        self::validate_context($context);
        require_capability('local/aivideo:transcribe', $context);
        $jobid = recordings::transcribe($params['fileid'], $params['language'], (int)$USER->id);
        return ['jobid' => $jobid, 'status' => jobs::get($jobid)->status];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'jobid' => new external_value(PARAM_INT, 'Job id'),
            'status' => new external_value(PARAM_ALPHA, 'Status of the job'),
        ]);
    }
}
