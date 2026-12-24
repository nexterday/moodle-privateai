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

/**
 * Checks the questions of a quiz: how demanding they are, whether they are clear and fair, and whether one gives away the answer
 * to another. The Private AI Engine says what to ask the model and checks the answers.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checker {
    /** @var string Finding: can be misunderstood. */
    public const WORDING = 'wording';

    /** @var string Finding: unfair to some learners. */
    public const BIAS = 'bias';

    /** @var string Finding: gives away the answer to another question. */
    public const LEAK = 'leak';

    /** @var string Task of the engine. */
    public const TASK = 'check_questions';

    /**
     * Do the work of a job.
     *
     * @param \stdClass $job Job. Its result has the keys hash, levels, findings, next, parts and incomplete afterwards.
     */
    public static function run(\stdClass $job): void {
        $context = \context::instance_by_id($job->contextid);
        $quiz = quiz_questions::load($context);
        if (!$quiz->questions) {
            throw new \moodle_exception('error:noquestions', gate::COMPONENT);
        }
        if (($job->result['hash'] ?? '') !== $quiz->hash()) {
            // The first try, or the quiz changed since the last one.
            $job->result = ['hash' => $quiz->hash(), 'levels' => [], 'findings' => [], 'next' => 0, 'incomplete' => false];
        }
        $questions = array_values($quiz->questions);
        $input = array_map(static fn(\stdClass $question): array => ['kind' => $question->type, 'text' => $question->text,
            'options' => $question->options, 'right' => $question->right, 'media' => $question->hasmedia], $questions);
        do {
            $answer = api::run_task(self::TASK, ['questions' => $input, 'part' => $job->result['next'] + 1], [
                'component' => gate::COMPONENT, 'userid' => $job->userid, 'context' => $context]);
            self::add($job, $questions, $answer);
        } while (jobs::save_result($job) && $job->result['next'] < $job->result['parts']);
    }

    /**
     * Take over what was found in one part of the check.
     *
     * @param \stdClass $job Job. Levels and findings are added.
     * @param \stdClass[] $questions Questions, in the order the engine got them.
     * @param array $answer Answer of the engine, which numbers the questions from 1.
     */
    private static function add(\stdClass $job, array $questions, array $answer): void {
        $find = static fn(mixed $number): ?\stdClass => is_int($number) ? $questions[$number - 1] ?? null : null;
        foreach (text::rows($answer['levels'] ?? null) as $raw) {
            $question = $find($raw['question'] ?? null);
            if ($question && in_array($raw['level'] ?? null, levels::ALL, true)) {
                $job->result['levels'][$question->id] = $raw['level'];
            }
        }
        foreach (text::rows($answer['findings'] ?? null) as $raw) {
            $finding = self::read_finding($raw, $find($raw['question'] ?? null), $find($raw['other'] ?? null));
            if ($finding) {
                $job->result['findings'][] = $finding;
            }
        }
        $job->result['incomplete'] = $job->result['incomplete'] || empty($answer['complete']);
        $job->result['next']++;
        $job->result['parts'] = (int)($answer['parts'] ?? 0);
    }

    /**
     * Take over a finding, when it has the form that was agreed.
     *
     * @param array $raw Finding from the engine.
     * @param \stdClass|null $question Question it is about.
     * @param \stdClass|null $other Question whose answer is given away.
     * @return array|null
     */
    private static function read_finding(array $raw, ?\stdClass $question, ?\stdClass $other): ?array {
        $kind = $raw['kind'] ?? null;
        if (!$question || !in_array($kind, [self::WORDING, self::BIAS, self::LEAK], true) || ($kind === self::LEAK && !$other)) {
            return null;
        }
        return ['question' => $question->id, 'kind' => $kind] + ($kind === self::LEAK ? ['other' => $other->id] : []) + [
            'quote' => text::clean($raw['quote'] ?? null),
            'why' => text::clean($raw['why'] ?? null),
            'suggestion' => text::clean($raw['suggestion'] ?? null),
        ];
    }
}
