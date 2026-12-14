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
 * Delete the current user's conversation (local_privateai_clear_conversation).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clear_conversation extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course, 0 for the all-courses conversation', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Clear.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function execute(int $courseid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $courseid = (int)$params['courseid'];
        $context = ask::scope_context($courseid, 0);
        self::validate_context($context);
        $deleted = \local_privateai\assistant::clear((int)$USER->id, $courseid);
        \local_privateai\event\conversation_cleared::create([
            'context' => $courseid && $courseid !== (int)SITEID ? $context : \context_user::instance((int)$USER->id),
            'userid' => (int)$USER->id,
            'other' => ['messages' => $deleted],
        ])->trigger();
        return ['deleted' => $deleted];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['deleted' => new external_value(PARAM_INT, 'Messages deleted')]);
    }
}
