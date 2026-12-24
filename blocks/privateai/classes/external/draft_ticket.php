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
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Draft the questions of an exit ticket from an activity.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_ticket extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course.'),
            'cmid' => new external_value(PARAM_INT, 'Activity with the material.'),
            'topic' => new external_value(PARAM_TEXT, 'What to ask about, can be empty.', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Draft the questions of an exit ticket from an activity.
     *
     * @param int $courseid Course.
     * @param int $cmid Activity with the material.
     * @param string $topic What to ask about, can be empty.
     * @return array
     */
    public static function execute(int $courseid, int $cmid, string $topic = ''): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'topic' => $topic,
        ]);
        [, $context] = gate::enter($params['courseid']);
        $topic = \core_text::substr(trim($params['topic']), 0, 200);
        return ['questions' => helper::draft($context, (int)$USER->id, $params['cmid'], $topic)];
    }

    /**
     * Result. All texts are plain and can hold signs such as "<": escape them on output.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['questions' => new external_multiple_structure(new external_single_structure([
            'text' => new external_value(PARAM_RAW, 'Question.'),
            'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Answer.'), 'Answers to choose from.'),
            'right' => new external_value(PARAM_INT, 'Number of the right answer, from 0.'),
        ]))]);
    }
}
