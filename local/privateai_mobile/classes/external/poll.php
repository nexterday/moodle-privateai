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

namespace local_privateai_mobile\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\external\ask;
use local_privateai\local\partial_answer;
use local_privateai_mobile\local\items;

/**
 * Read the user's own result while it is being written, or stop it (local_privateai_mobile_poll).
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class poll extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'requestid' => new external_value(PARAM_ALPHANUM, 'Id sent with the request'),
            'stop' => new external_value(PARAM_BOOL, 'Whether to stop the answer', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Read the result so far.
     *
     * @param string $requestid Id.
     * @param bool $stop Whether to stop the answer.
     * @return array
     */
    public static function execute(string $requestid, bool $stop = false): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('requestid', 'stop'));
        self::validate_context(\context_system::instance());
        if (!partial_answer::is_valid_id($params['requestid'])) {
            throw new \invalid_parameter_exception('Invalid id.');
        }
        $userid = (int)$USER->id;
        if ($params['stop']) {
            partial_answer::stop($userid, $params['requestid']);
        }
        $data = partial_answer::read($userid, $params['requestid'], true);
        return $data + ['items' => $data['state'] === partial_answer::DONE ? items::get($userid, $params['requestid']) : []];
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
            'message' => new external_value(PARAM_RAW, 'Reason when the request failed, plain text'),
            'sources' => ask::sources_structure(),
            'nosource' => new external_value(PARAM_BOOL, 'Whether the complete answer names no source'),
            'cards' => ask::cards_structure(),
            'items' => new external_multiple_structure(new external_single_structure([
                'front' => new external_value(PARAM_RAW, 'Flashcard front, plain text'),
                'back' => new external_value(PARAM_RAW, 'Flashcard back, plain text'),
                'question' => new external_value(PARAM_RAW, 'Practice question, plain text'),
                'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Option, plain text')),
                'correct' => new external_value(PARAM_INT, 'Index of the correct option'),
                'explanation' => new external_value(PARAM_RAW, 'Explanation, plain text'),
            ])),
        ]);
    }
}
