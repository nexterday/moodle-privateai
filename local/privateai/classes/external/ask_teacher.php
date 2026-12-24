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
use local_privateai\local\teacher_questions;

/**
 * Send a question to the teachers of a course (local_privateai_ask_teacher).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_teacher extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'question' => new external_value(PARAM_RAW, 'Question, as the learner confirmed it'),
        ]);
    }

    /**
     * Send.
     *
     * @param int $courseid Course.
     * @param string $question Question.
     * @return array
     */
    public static function execute(int $courseid, string $question): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'question'));
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        require_capability('local/privateai:use', $context);
        $id = teacher_questions::ask($context, (int)$USER->id, clean_param($params['question'], PARAM_TEXT));
        return ['id' => $id, 'url' => teacher_questions::url($context)->out(false)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Id of the question'),
            'url' => new external_value(PARAM_URL, 'Page where the answer will be'),
        ]);
    }
}
