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
use local_privateai\local\replay as sandbox;
use local_privateai\local\trace_view;
use local_privateai\local\tracer;

/**
 * Ask a question as a test user without storing anything for them (local_privateai_replay).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'question' => new external_value(PARAM_RAW, 'Question text'),
            'userid' => new external_value(PARAM_INT, 'User to test as'),
            'courseid' => new external_value(PARAM_INT, 'Course scope, 0 for all courses of the user', VALUE_DEFAULT, 0),
            'cmid' => new external_value(PARAM_INT, 'Activity, 0 for none', VALUE_DEFAULT, 0),
            'mode' => new external_value(PARAM_ALPHA, 'tutor or socratic; empty for the course default', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run a replay.
     *
     * @param string $question Question.
     * @param int $userid User to test as.
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param string $mode Mode.
     * @return array
     */
    public static function execute(string $question, int $userid, int $courseid = 0, int $cmid = 0, string $mode = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('question', 'userid', 'courseid', 'cmid', 'mode'));
        $context = \context_system::instance();
        self::validate_context($context);
        sandbox::require_allowed((int)$params['userid']);
        // A slow answer must not block the other tabs of the administrator.
        \core\session\manager::write_close();
        $result = sandbox::run(
            $params['question'],
            (int)$params['userid'],
            (int)$params['courseid'],
            (int)$params['cmid'],
            $params['mode']
        );
        $response = [
            'ok' => $result['ok'],
            'answerhtml' => $result['ok'] ? \local_privateai\local\answer_html::render($result['answer'], $context) : '',
            'message' => $result['message'],
            'sources' => array_map(fn(array $s) => ['index' => (int)$s['index'],
                'label' => \local_privateai\helper::source_label($s['label']),
                'url' => clean_param($s['url'], PARAM_URL)], $result['sources']),
        ];
        $trace = $result['traceid'] === '' ? null : tracer::get($result['traceid']);
        return $trace ? $response + ['trace' => trace_view::export($trace)] : $response;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether there is an answer'),
            'answerhtml' => new external_value(PARAM_RAW, 'Answer as cleaned HTML'),
            'message' => new external_value(PARAM_RAW, 'What the user would read instead of an answer'),
            'sources' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Citation number'),
                'label' => new external_value(PARAM_RAW, 'Source title, plain text'),
                'url' => new external_value(PARAM_URL, 'Link to the source'),
            ])),
            'trace' => trace_get::trace_structure(VALUE_OPTIONAL),
        ]);
    }
}
