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

namespace block_privateai\local;

/**
 * What a class found difficult in a quiz, counted by Moodle and without names.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lesson {
    /** @var int Learners that must have finished, because fewer say little about a class. */
    public const LEAST = 5;

    /** @var int Questions that are shown. */
    private const MOST = 3;

    /** @var float Share of wrong answers from which on a question is difficult. */
    private const DIFFICULT = 0.3;

    /** @var int Learners that must have given a wrong answer before it is shown. */
    private const SAME = 2;

    /**
     * Quizzes whose results a teacher may see.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return \cm_info[] By id, in the order of the course page.
     */
    public static function quizzes(\stdClass $course, int $userid): array {
        $quizzes = [];
        foreach (get_fast_modinfo($course, $userid)->get_instances_of('quiz') as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress && has_capability('mod/quiz:viewreports', $cm->context, $userid)) {
                $quizzes[(int)$cm->id] = $cm;
            }
        }
        $order = array_flip(array_keys(get_fast_modinfo($course, $userid)->get_cms()));
        uksort($quizzes, static fn(int $a, int $b): int => $order[$a] <=> $order[$b]);
        return $quizzes;
    }

    /**
     * Quiz that somebody finished last, which is most likely the one the teacher wants to talk about.
     *
     * @param \cm_info[] $quizzes Quizzes by course module id.
     * @return int Course module, 0 when nobody has finished one.
     */
    public static function latest(array $quizzes): int {
        global $DB;
        if (!$quizzes) {
            return 0;
        }
        $ids = array_map(static fn(\cm_info $cm): int => (int)$cm->instance, $quizzes);
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $times = $DB->get_records_sql_menu("SELECT quiz, MAX(timefinish) FROM {quiz_attempts}
            WHERE preview = 0 AND state = :finished AND quiz $sql GROUP BY quiz", $params + ['finished' => 'finished']);
        arsort($times);
        return $times ? (int)array_search((int)array_key_first($times), $ids, true) : 0;
    }

    /**
     * The questions most learners got wrong.
     *
     * @param \cm_info $cm Quiz.
     * @param int $userid Teacher.
     * @return array Keys: learners (how many finished) and questions (see difficult()). No questions when too few finished.
     */
    public static function read(\cm_info $cm, int $userid): array {
        [$sql, $params] = gate::learners($cm->context, 'mod/quiz:attempt', gate::groups($cm->get_course(), $userid, $cm));
        $learners = $questions = [];
        foreach (attempts::read((int)$cm->instance, $sql, $params) as $row) {
            $learners[$row->userid] = true;
            $id = (int)$row->questionid;
            $questions[$id] ??= ['text' => attempts::split($row)[0], 'of' => 0, 'count' => 0,
                'right' => trim((string)$row->rightanswer), 'answers' => []];
            $questions[$id]['of']++;
            if ($questions[$id]['right'] !== trim((string)$row->rightanswer)) {
                // Every learner got other numbers.
                $questions[$id]['right'] = '';
            }
            if ($row->iswrong) {
                $questions[$id]['count']++;
                $answer = trim((string)$row->responsesummary);
                if ($answer !== '') {
                    $questions[$id]['answers'][$answer] = ($questions[$id]['answers'][$answer] ?? 0) + 1;
                }
            }
        }
        $count = count($learners);
        return ['learners' => $count, 'questions' => $count < self::LEAST ? [] : self::difficult($questions)];
    }

    /**
     * Choose the questions to talk about.
     *
     * @param array[] $questions Questions with text, count (wrong), of (all), right and answers (wrong ones and how often).
     * @return array[] Questions with text, count, of, right, wrong (most frequent wrong answer) and wrongcount.
     */
    public static function difficult(array $questions): array {
        $questions = array_filter($questions, static fn(array $question): bool => $question['text'] !== ''
            && $question['of'] >= self::LEAST && $question['count'] >= $question['of'] * self::DIFFICULT);
        uasort($questions, static fn(array $a, array $b): int => [$b['count'] / $b['of'], $b['count']] <=> [
            $a['count'] / $a['of'], $a['count']]);
        return array_map(static function (array $question): array {
            arsort($question['answers']);
            $wrong = (string)array_key_first($question['answers']);
            $times = $question['answers'][$wrong] ?? 0;
            unset($question['answers']);
            // What only one learner wrote stays with this learner.
            return $question + ($times >= self::SAME && $question['right'] !== '' ? ['wrong' => $wrong, 'wrongcount' => $times]
                : ['wrong' => '', 'wrongcount' => 0]);
        }, array_slice(array_values($questions), 0, self::MOST));
    }
}
