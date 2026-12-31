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
use local_privateai\local\calculation;
use local_privateai\local\passages;

/**
 * Ask the assistant (local_privateai_ask).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'question' => new external_value(PARAM_RAW, 'Question text'),
            'courseid' => new external_value(PARAM_INT, 'Course scope, 0 for all my courses', VALUE_DEFAULT, 0),
            'cmid' => new external_value(PARAM_INT, 'Activity the user is viewing, 0 for none', VALUE_DEFAULT, 0),
            'mode' => new external_value(
                PARAM_ALPHA,
                'tutor, socratic or checkpoint; empty for the course default',
                VALUE_DEFAULT,
                ''
            ),
            'prompt' => new external_value(PARAM_RAW, 'Checkpoint question set by the teacher', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Answer a question.
     *
     * @param string $question Question.
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param string $mode Mode.
     * @param string $prompt Checkpoint prompt.
     * @return array
     */
    public static function execute(
        string $question,
        int $courseid = 0,
        int $cmid = 0,
        string $mode = '',
        string $prompt = ''
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('question', 'courseid', 'cmid', 'mode', 'prompt'));
        $context = self::scope_context((int)$params['courseid'], (int)$params['cmid']);
        self::validate_context($context);
        // The answer can take long. Other pages of the user do not have to wait for it.
        \core\session\manager::write_close();
        $result = \local_privateai\api::query($params['question'], [
            'userid' => (int)$USER->id,
            'courseid' => (int)$params['courseid'],
            'cmid' => (int)$params['cmid'],
            'mode' => $params['mode'],
            'prompt' => \core_text::substr($params['prompt'], 0, 2000),
        ]);
        return self::format_result($result, $context);
    }

    /**
     * Context for a request scope, with the access checks Moodle applies on the matching page.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @return \context
     */
    public static function scope_context(int $courseid, int $cmid): \context {
        if ($cmid) {
            $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
            if ($courseid && (int)$cm->course !== $courseid) {
                throw new \invalid_parameter_exception('Activity is not in the course.');
            }
            return \context_module::instance($cmid);
        }
        if ($courseid && $courseid !== (int)SITEID) {
            return \context_course::instance($courseid);
        }
        return \context_system::instance();
    }

    /**
     * Add formatted HTML to a result.
     *
     * @param array $result Result from the assistant.
     * @param \context $context Context for formatting.
     * @return array
     */
    public static function format_result(array $result, \context $context): array {
        return [
            'answer' => $result['answer'],
            'answerhtml' => \local_privateai\local\answer_html::render($result['answer'], $context),
            'mode' => $result['mode'],
            'messageid' => (int)$result['messageid'],
            'sources' => passages::clean($result['sources']),
            'nosource' => $result['nosource'],
            'cards' => calculation::clean_cards($result['cards'] ?? []),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::result_structure();
    }

    /**
     * Shared result structure.
     *
     * @return external_single_structure
     */
    public static function result_structure(): external_single_structure {
        return new external_single_structure([
            'answer' => new external_value(PARAM_RAW, 'Answer in Markdown'),
            'answerhtml' => new external_value(PARAM_RAW, 'Answer as cleaned HTML'),
            'mode' => new external_value(PARAM_ALPHA, 'Mode used'),
            'messageid' => new external_value(PARAM_INT, 'Stored message id, 0 when history is off'),
            'sources' => self::sources_structure(),
            'nosource' => new external_value(PARAM_BOOL, 'Whether the answer names no source', VALUE_DEFAULT, false),
            'cards' => self::cards_structure(),
        ]);
    }

    /**
     * Structure of the sources of an answer.
     *
     * @return external_multiple_structure
     */
    public static function sources_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'index' => new external_value(PARAM_INT, 'Number in the text of the answer, 0 for live data of the user'),
            'label' => new external_value(PARAM_RAW, 'Source title, plain text'),
            'url' => new external_value(PARAM_URL, 'Link to the source'),
            'type' => new external_value(PARAM_ALPHANUMEXT, 'For get_passage, empty in old answers', VALUE_DEFAULT, ''),
            'id' => new external_value(PARAM_INT, 'For local_privateai_get_passage', VALUE_DEFAULT, 0),
            'hash' => new external_value(PARAM_ALPHANUM, 'For local_privateai_get_passage', VALUE_DEFAULT, ''),
        ]));
    }

    /**
     * Structure of the calculations in an answer.
     *
     * @return external_multiple_structure
     */
    public static function cards_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'title' => new external_value(PARAM_RAW, 'What was calculated'),
            'result' => new external_value(PARAM_RAW, 'Result, or the reason why there is none'),
            'possible' => new external_value(PARAM_BOOL, 'Whether there is a result'),
            'rows' => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_RAW, 'Input or step'),
                'value' => new external_value(PARAM_RAW, 'Value'),
            ])),
            'wording' => new external_value(PARAM_RAW, 'Rule, word for word, plain text'),
            'source' => new external_value(PARAM_RAW, 'Where the figures come from'),
            'url' => new external_value(PARAM_URL, 'Link to that place'),
        ]), 'Calculations made by code, not by the model', VALUE_DEFAULT, []);
    }
}
