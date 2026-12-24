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
 * Explain missed quiz questions (local_privateai_explain_attempt).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class explain_attempt extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
        ]);
    }

    /**
     * Explain.
     *
     * @param int $attemptid Attempt.
     * @return array
     */
    public static function execute(int $attemptid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['attemptid' => $attemptid]);
        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid']], 'id, quiz', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance((int)$cm->id);
        self::validate_context($context);
        require_capability('local/privateai:use', $context);
        // The answer can take long. Other pages of the user do not have to wait for it.
        \core\session\manager::write_close();
        $result = \local_privateai\quiz_tools::explain_attempt((int)$params['attemptid'], (int)$USER->id);
        return ask::format_result($result, $context);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return ask::result_structure();
    }
}
