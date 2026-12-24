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

namespace local_privateai_mobile\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\api;
use local_privateai\local\answer_html;
use local_privateai\local\calculation;
use local_privateai\local\partial_answer;
use local_privateai\local\passages;
use local_privateai\server_exception;
use local_privateai_mobile\local\items;
use local_privateai_mobile\local\scope;

/**
 * Ask the assistant or prepare study material from the app (local_privateai_mobile_start).
 *
 * The app gives up on a request after about half a minute, and a model can take longer. So this request writes down what
 * is there so far, and goes on when nobody listens any more. The app collects the result with local_privateai_mobile_poll.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start extends external_api {
    /** @var string[] Study tools the app can show. */
    public const TOOLS = ['summary', 'explain', 'flashcards', 'practice'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'requestid' => new external_value(PARAM_ALPHANUM, 'Random id with 16 to 64 letters and digits'),
            'kind' => new external_value(PARAM_ALPHA, 'ask, summary, explain, flashcards or practice'),
            'courseid' => new external_value(PARAM_INT, 'Course, 0 for all my courses', VALUE_DEFAULT, 0),
            'text' => new external_value(PARAM_RAW, 'Question, or an optional topic of a study tool', VALUE_DEFAULT, ''),
            'socratic' => new external_value(PARAM_BOOL, 'Hints instead of answers', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Write a result.
     *
     * @param string $requestid Id chosen by the app.
     * @param string $kind What to do.
     * @param int $courseid Course.
     * @param string $text Question or topic.
     * @param bool $socratic Hints instead of answers.
     * @return array
     */
    public static function execute(
        string $requestid,
        string $kind,
        int $courseid = 0,
        string $text = '',
        bool $socratic = false
    ): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('requestid', 'kind', 'courseid', 'text', 'socratic')
        );
        if (!partial_answer::is_valid_id($params['requestid'])) {
            throw new \invalid_parameter_exception('Invalid id.');
        }
        $isquestion = $params['kind'] === 'ask';
        if (!$isquestion && !in_array($params['kind'], self::TOOLS, true)) {
            throw new \invalid_parameter_exception('Unknown kind.');
        }
        $context = scope::require($params['courseid'], $isquestion ? 'chat' : 'studytools');
        \core\session\manager::write_close();
        \core_php_time_limit::raise(\local_privateai\config::timeout() * 4);
        ignore_user_abort(true);

        $userid = (int)$USER->id;
        $partial = new partial_answer($userid, $params['requestid']);
        // The app learns from this that its request has arrived.
        $partial->event('start', null);
        try {
            if ($isquestion) {
                self::ask($partial, $params, $context);
            } else {
                $result = api::study($params['kind'], $context, ['userid' => $userid, 'topic' => trim($params['text'])]);
                items::keep($userid, $params['requestid'], $result['items']);
                $html = $result['text'] === '' ? '' : answer_html::render($result['text'], $context);
                $partial->finish($html, passages::clean($result['sources']));
            }
        } catch (\Throwable $e) {
            if (!$e instanceof \moodle_exception) {
                debugging('local_privateai_mobile: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
            $partial->fail(server_exception::message_for_user($e));
        }
        return ['started' => true];
    }

    /**
     * Answer a question.
     *
     * @param partial_answer $partial Where the answer is written.
     * @param array $params Parameters of the request.
     * @param \context $context Context.
     */
    private static function ask(partial_answer $partial, array $params, \context $context): void {
        global $USER;
        $result = api::stream($params['text'], static function (string $type, mixed $data) use ($partial): void {
            if ($type !== 'done') {
                $partial->event($type, match ($type) {
                    'cards' => calculation::clean_cards($data),
                    'sources' => passages::clean($data),
                    default => $data,
                });
            }
        }, [
            'userid' => (int)$USER->id,
            'courseid' => $context instanceof \context_course ? (int)$context->instanceid : 0,
            'mode' => $params['socratic'] ? 'socratic' : 'tutor',
        ]);
        $partial->finish(
            answer_html::render($result['answer'], $context),
            passages::clean($result['sources']),
            $result['nosource']
        );
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['started' => new external_value(PARAM_BOOL, 'Always true')]);
    }
}
