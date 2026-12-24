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

namespace block_privateai\external;

use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\lesson;
use block_privateai\local\tickets;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Suggest what to do about the questions a class found difficult.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brief extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course.'),
            'cmid' => new external_value(PARAM_INT, 'Quiz, or 0.', VALUE_DEFAULT, 0),
            'ticketid' => new external_value(PARAM_INT, 'Exit ticket, or 0.', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Suggest what to do about the questions a class found difficult.
     *
     * @param int $courseid Course.
     * @param int $cmid Quiz, or 0.
     * @param int $ticketid Exit ticket, or 0.
     * @return array
     */
    public static function execute(int $courseid, int $cmid = 0, int $ticketid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'ticketid' => $ticketid,
        ]);
        [$course, $context] = gate::enter($params['courseid']);
        $userid = (int)$USER->id;
        if ($params['ticketid']) {
            $ticket = tickets::get($params['ticketid'], (int)$course->id);
            if (!tickets::may_teach($ticket, $course, $userid)) {
                throw new \moodle_exception('nopermissiontoshow');
            }
            $questions = tickets::difficult($ticket, tickets::results($ticket, $course, $userid));
        } else {
            $cm = lesson::quizzes($course, $userid)[$params['cmid']] ?? throw new \moodle_exception('nopermissiontoshow');
            $questions = lesson::read($cm, $userid)['questions'];
        }
        return ['ideas' => helper::brief($context, $userid, $questions)];
    }

    /**
     * Result. All texts are plain and can hold signs such as "<": escape them on output.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['ideas' => new external_multiple_structure(new external_single_structure([
            'question' => new external_value(PARAM_RAW, 'Question.'),
            'reason' => new external_value(PARAM_RAW, 'What may be behind it, can be empty.'),
            'idea' => new external_value(PARAM_RAW, 'What to do in the lesson.'),
            'figures' => new external_value(PARAM_RAW, 'Figures of the idea that are not in the question, can be empty.'),
        ]))]);
    }
}
