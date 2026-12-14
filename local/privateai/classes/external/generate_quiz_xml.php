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
 * Generate Moodle XML questions (local_privateai_generate_quiz_xml).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_quiz_xml extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'cmid' => new external_value(PARAM_INT, 'Activity to focus on, 0 for the whole course', VALUE_DEFAULT, 0),
            'topic' => new external_value(PARAM_TEXT, 'Topic', VALUE_DEFAULT, ''),
            'count' => new external_value(PARAM_INT, 'Number of questions, 1 to 30', VALUE_DEFAULT, 10),
            'types' => new external_multiple_structure(
                new external_value(PARAM_ALPHA, 'multichoice, truefalse or shortanswer'),
                'Question types',
                VALUE_DEFAULT,
                ['multichoice']
            ),
            'difficulty' => new external_value(PARAM_ALPHA, 'easy, medium or hard', VALUE_DEFAULT, 'medium'),
            'category' => new external_value(PARAM_TEXT, 'Question bank category path', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Generate.
     *
     * @param int $courseid Course.
     * @param int $cmid Activity.
     * @param string $topic Topic.
     * @param int $count Count.
     * @param array $types Types.
     * @param string $difficulty Difficulty.
     * @param string $category Category.
     * @return array
     */
    public static function execute(
        int $courseid,
        int $cmid = 0,
        string $topic = '',
        int $count = 10,
        array $types = ['multichoice'],
        string $difficulty = 'medium',
        string $category = ''
    ): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('courseid', 'cmid', 'topic', 'count', 'types', 'difficulty', 'category')
        );
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        require_capability('local/privateai:generatequiz', $context);
        $difficulty = in_array($params['difficulty'], ['easy', 'medium', 'hard'], true) ? $params['difficulty'] : 'medium';
        $questions = \local_privateai\quiz_tools::generate(
            (int)$USER->id,
            (int)$params['courseid'],
            (int)$params['cmid'],
            $params['topic'],
            (int)$params['count'],
            $params['types'],
            $difficulty
        );
        $xml = \local_privateai\quiz_tools::to_xml($questions, $params['category']);
        \local_privateai\event\quiz_xml_generated::create([
            'context' => $context,
            'userid' => (int)$USER->id,
            'other' => ['questions' => count($questions), 'cmid' => (int)$params['cmid']],
        ])->trigger();
        return ['xml' => $xml, 'count' => count($questions)];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'xml' => new external_value(PARAM_RAW, 'Moodle XML document'),
            'count' => new external_value(PARAM_INT, 'Number of questions'),
        ]);
    }
}
