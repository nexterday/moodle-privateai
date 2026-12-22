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
use local_privateai\local\trace_view;
use local_privateai\local\tracer;

/**
 * Stages and timings of one AI request (local_privateai_trace_get).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trace_get extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'traceid' => new external_value(PARAM_ALPHANUM, 'Trace id'),
        ]);
    }

    /**
     * Load a trace.
     *
     * @param string $traceid Trace id.
     * @return array
     */
    public static function execute(string $traceid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['traceid' => $traceid]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:missioncontrol', $context);
        $trace = tracer::get($params['traceid']);
        if (!$trace) {
            throw new \moodle_exception('error:tracenotfound', 'local_privateai');
        }
        return trace_view::export($trace);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::trace_structure();
    }

    /**
     * Structure of a trace.
     *
     * @param int $required VALUE_REQUIRED or VALUE_OPTIONAL.
     * @return external_single_structure
     */
    public static function trace_structure(int $required = VALUE_REQUIRED): external_single_structure {
        return new external_single_structure([
            'traceid' => new external_value(PARAM_ALPHANUM, 'Trace id'),
            'component' => new external_value(PARAM_TEXT, 'Calling plugin'),
            'purpose' => new external_value(PARAM_TEXT, 'Name of the purpose'),
            'status' => new external_value(PARAM_ALPHA, 'ok, refused or failed'),
            'statusname' => new external_value(PARAM_TEXT, 'Name of the status'),
            'errorcode' => new external_value(PARAM_RAW, 'Error code, empty when it worked'),
            'explanation' => new external_value(PARAM_RAW, 'Plain-language explanation of the problem'),
            'totalms' => new external_value(PARAM_INT, 'Duration in milliseconds'),
            'timecreated' => new external_value(PARAM_INT, 'Time of the request'),
            'spans' => new external_multiple_structure(new external_single_structure([
                'stage' => new external_value(PARAM_ALPHA, 'Stage'),
                'name' => new external_value(PARAM_TEXT, 'Name of the stage'),
                'about' => new external_value(PARAM_TEXT, 'What happens in the stage'),
                'outcome' => new external_value(PARAM_ALPHA, 'ok, empty, refused or failed'),
                'outcomename' => new external_value(PARAM_TEXT, 'Name of the outcome'),
                'start' => new external_value(PARAM_INT, 'Start in milliseconds after the request'),
                'ms' => new external_value(PARAM_INT, 'Duration in milliseconds'),
                'left' => new external_value(PARAM_FLOAT, 'Start in percent of the whole request'),
                'width' => new external_value(PARAM_FLOAT, 'Duration in percent of the whole request'),
                'details' => new external_value(PARAM_TEXT, 'Counts'),
            ])),
        ], 'Trace', $required);
    }
}
