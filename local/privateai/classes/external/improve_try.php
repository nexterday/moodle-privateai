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
use local_privateai\local\answer_html;
use local_privateai\local\improve;

/**
 * Try a question of a course, as it is now or with a change (local_privateai_improve_try).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class improve_try extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'question' => new external_value(PARAM_RAW, 'Question'),
            'cmid' => new external_value(PARAM_INT, 'Activity a good answer cites, 0 for any', VALUE_DEFAULT, 0),
            'kind' => new external_value(PARAM_ALPHA, 'Change: answer, instructions, model, or empty for none', VALUE_DEFAULT, ''),
            'value' => new external_value(PARAM_RAW, 'New text or model', VALUE_DEFAULT, ''),
            'explain' => new external_value(PARAM_BOOL, 'Whether to look for the reason', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Run.
     *
     * @param int $courseid Course.
     * @param string $question Question.
     * @param int $cmid Activity a good answer cites, 0 for any.
     * @param string $kind Change.
     * @param string $value New text or model.
     * @param bool $explain Whether to look for the reason.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $question,
        int $cmid = 0,
        string $kind = '',
        string $value = '',
        bool $explain = false
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'courseid',
            'question',
            'cmid',
            'kind',
            'value',
            'explain'
        ));
        $context = \context_course::instance((int)$params['courseid']);
        self::validate_context($context);
        require_capability(improve::CAPABILITY, $context);
        $userid = (int)$USER->id;
        // The model can take a while. Other pages of the teacher must not wait for it.
        \core\session\manager::write_close();
        $result = improve::try_out($context, $userid, $params['question'], $params['cmid'], $params['kind'], $params['value']);
        $reason = $params['explain'] ? improve::explain($context, $userid, trim($params['question']), $result)
            : ['cause' => '', 'evidence' => []];
        return [
            'answerhtml' => answer_html::render($result['answer'], $context),
            'sources' => json_decode($result['sources'], true) ?: [],
            'grounded' => $result['grounded'],
            'citations' => $result['citations'],
            'seconds' => format_float($result['durationms'] / 1000, 1),
        ] + $reason;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'answerhtml' => new external_value(PARAM_RAW, 'Answer as cleaned HTML'),
            'sources' => new external_multiple_structure(new external_value(PARAM_RAW, 'Source, plain text')),
            'grounded' => new external_value(PARAM_INT, 'Percentage of sentences the sources support'),
            'citations' => new external_value(PARAM_INT, 'Percentage of citations that are right'),
            'seconds' => new external_value(PARAM_TEXT, 'Time in seconds'),
            'cause' => new external_value(PARAM_ALPHA, 'missing, overlooked, none, or empty when it is not known'),
            'evidence' => new external_multiple_structure(new external_value(PARAM_RAW, 'Sentence of the material, plain text')),
        ]);
    }
}
