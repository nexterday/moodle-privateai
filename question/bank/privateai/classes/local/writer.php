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

namespace qbank_privateai\local;

use local_privateai\api;
use qbank_privateai\local\kind\base as kind;

/**
 * Has questions written, a few at a time. The Private AI Engine says what to ask the model and checks the answers.
 *
 * What is finished is kept after every step, so a server that fails in the middle does not start again from the beginning.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class writer {
    /** @var int Most questions of one job. */
    public const MAX_QUESTIONS = 30;

    /** @var string Task of the engine. */
    public const TASK = 'write_questions';

    /**
     * Do the work of a job.
     *
     * @param \stdClass $job Job. Its result has the keys questions, next, parts, incomplete and empty afterwards.
     */
    public static function run(\stdClass $job): void {
        $material = material::read($job);
        $job->result += ['questions' => [], 'next' => 0];
        $job->result['incomplete'] = $material->incomplete;
        $job->result['empty'] = $material->empty;
        do {
            self::write($job, $material);
            if (!jobs::save_result($job)) {
                return;
            }
        } while ($job->result['next'] < $job->result['parts']);
        if (!$job->result['questions']) {
            // Another try starts from the beginning.
            $job->result['next'] = 0;
            jobs::save_result($job);
            throw new \moodle_exception('error:noanswer', gate::COMPONENT);
        }
    }

    /**
     * Have the next questions written.
     *
     * @param \stdClass $job Job. The questions are added.
     * @param material $material Material.
     */
    private static function write(\stdClass $job, material $material): void {
        $context = \context::instance_by_id($job->contextid);
        $questions = $before = [];
        foreach ($job->params['counts'] as $type => $count) {
            $questions[] = ['kind' => $type, 'count' => $count];
        }
        foreach ($job->result['questions'] as $question) {
            $before[] = ['kind' => $question['type'], 'question' => $question['question']];
        }
        $answer = api::run_task(self::TASK, [
            'questions' => $questions,
            'levels' => $job->params['levels'],
            'sources' => $material->sources,
            'topic' => $job->params['topic'],
            'language' => (string)(api::get_settings($context)['language'] ?? ''),
            'portion' => $job->result['next'] + 1,
            'before' => $before,
        ], ['component' => gate::COMPONENT, 'userid' => $job->userid, 'context' => $context]);
        foreach (text::rows($answer['questions'] ?? null) as $raw) {
            $question = self::read($raw, $job, $material);
            if ($question) {
                $job->result['questions'][] = $question;
            }
        }
        $job->result['next']++;
        $job->result['parts'] = (int)($answer['portions'] ?? 0);
    }

    /**
     * Take over a question, when it has the form that was agreed.
     *
     * @param array $raw Question from the engine.
     * @param \stdClass $job Job.
     * @param material $material Material.
     * @return array|null
     */
    private static function read(array $raw, \stdClass $job, material $material): ?array {
        $type = text::clean($raw['kind'] ?? null);
        $level = text::clean($raw['level'] ?? null);
        $source = $raw['source'] ?? null;
        if (!isset($job->params['counts'][$type]) || !in_array($level, levels::ALL, true)) {
            return null;
        }
        $question = kind::get($type)->read($raw);
        return $question ? $question + ['type' => $type, 'level' => $level,
            'source' => is_int($source) ? $material->sources[$source - 1]['label'] ?? '' : ''] : null;
    }
}
