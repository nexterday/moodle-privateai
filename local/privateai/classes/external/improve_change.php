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
use local_privateai\local\improve;

/**
 * Make a change that improves an answer, or undo one (local_privateai_improve_change).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class improve_change extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'undo' => new external_value(PARAM_INT, 'Change to undo, 0 to make one', VALUE_DEFAULT, 0),
            'question' => new external_value(PARAM_TEXT, 'Question', VALUE_DEFAULT, ''),
            'kind' => new external_value(PARAM_ALPHA, 'answer or instructions', VALUE_DEFAULT, ''),
            'value' => new external_value(PARAM_RAW, 'New text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run.
     *
     * @param int $courseid Course.
     * @param int $undo Change to undo, 0 to make one.
     * @param string $question Question.
     * @param string $kind Change.
     * @param string $value New text.
     * @return array
     */
    public static function execute(
        int $courseid,
        int $undo = 0,
        string $question = '',
        string $kind = '',
        string $value = ''
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'undo', 'question', 'kind', 'value'));
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        require_capability(improve::CAPABILITY, $context);
        if ($params['undo']) {
            improve::undo($context, (int)$USER->id, $params['undo']);
        } else {
            improve::apply($context, (int)$USER->id, $params['question'], $params['kind'], $params['value']);
        }
        $changes = improve::export_changes($context, (int)$USER->id);
        return ['changes' => json_encode($changes)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'changes' => new external_value(PARAM_RAW, 'Context of the template local_privateai/improve_changes as JSON'),
        ]);
    }
}
