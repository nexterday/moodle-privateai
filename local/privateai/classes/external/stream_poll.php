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
use local_privateai\local\partial_answer;

/**
 * Read the user's own answer while it is being written (local_privateai_stream_poll).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stream_poll extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['pollid' => new external_value(PARAM_ALPHANUM, 'Id sent with the question')]);
    }

    /**
     * Read the answer so far.
     *
     * @param string $pollid Id.
     * @return array
     */
    public static function execute(string $pollid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['pollid' => $pollid]);
        self::validate_context(\context_system::instance());
        if (!partial_answer::is_valid_id($params['pollid'])) {
            throw new \invalid_parameter_exception('Invalid id.');
        }
        return partial_answer::read((int)$USER->id, $params['pollid']);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'waiting, writing, done or failed'),
            'text' => new external_value(PARAM_RAW, 'Plain text so far'),
            'html' => new external_value(PARAM_RAW, 'Cleaned HTML of the complete answer'),
            'message' => new external_value(PARAM_TEXT, 'Reason when the request failed'),
            'sources' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Citation number'),
                'label' => new external_value(PARAM_TEXT, 'Source title'),
                'url' => new external_value(PARAM_URL, 'Link to the source'),
            ])),
        ]);
    }
}
