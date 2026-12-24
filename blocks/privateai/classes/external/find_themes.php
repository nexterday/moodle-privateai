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
use block_privateai\local\opinions;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Find the themes in what people answered to a question of a feedback activity.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_themes extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course.'),
            'itemid' => new external_value(PARAM_INT, 'Question of the feedback activity.'),
        ]);
    }

    /**
     * Find the themes.
     *
     * @param int $courseid Course.
     * @param int $itemid Question of the feedback activity.
     * @return array
     */
    public static function execute(int $courseid, int $itemid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'itemid' => $itemid]);
        [$course, $context] = gate::enter($params['courseid']);
        $opinions = opinions::read($params['itemid'], $course, (int)$USER->id);
        return helper::find_themes($context, (int)$USER->id, $opinions) + ['read' => count($opinions['answers']),
            'total' => $opinions['total']];
    }

    /**
     * Result. All texts are plain and can hold signs such as "<": escape them on output.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $answers = static fn(string $about): external_multiple_structure => new external_multiple_structure(
            new external_value(PARAM_RAW, 'Answer.'),
            $about
        );
        $side = static fn(string $about): external_multiple_structure => new external_multiple_structure(
            new external_single_structure([
                'topic' => new external_value(PARAM_RAW, 'What it is about.'),
                'text' => new external_value(PARAM_RAW, 'What people say, can be empty.'),
                'figures' => new external_value(PARAM_RAW, 'Figures that are not in the answers, can be empty.'),
                'count' => new external_value(PARAM_INT, 'Number of answers.'),
                'answers' => $answers('Answers the model put here.'),
            ]),
            $about
        );
        return new external_single_structure([
            'good' => $side('What people are happy with.'),
            'improve' => $side('What people want changed.'),
            'rest' => $answers('Answers without a theme.'),
            'read' => new external_value(PARAM_INT, 'Answers that were read.'),
            'total' => new external_value(PARAM_INT, 'Answers with text.'),
        ]);
    }
}
