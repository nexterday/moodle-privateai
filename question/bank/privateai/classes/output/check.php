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

namespace qbank_privateai\output;

use qbank_privateai\local\blueprint;
use qbank_privateai\local\checker;
use qbank_privateai\local\gate;
use qbank_privateai\local\jobs;
use qbank_privateai\local\levels;
use qbank_privateai\local\quiz_questions;

/**
 * Data for the page about the questions of a quiz.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class check {
    /**
     * The page.
     *
     * @param \context_module $context Quiz.
     * @param quiz_questions $quiz Questions.
     * @param \stdClass|null $job Last check.
     * @param array $obstacle Why no check can be started, see gate::obstacle().
     * @return array Template data.
     */
    public static function export(\context_module $context, quiz_questions $quiz, ?\stdClass $job, array $obstacle): array {
        $isdone = $job && $job->status === jobs::DONE;
        $iswaiting = $job && $job->status === jobs::QUEUED;
        $blueprint = new blueprint($quiz, $isdone ? $job->result['levels'] : []);
        $hint = $blueprint->hint();
        $questions = self::export_questions($context, $quiz, $blueprint, $isdone ? $job->result['findings'] : []);
        return gate::export($obstacle) + [
            'actionurl' => (new \moodle_url('/question/bank/privateai/check.php'))->out(false),
            'cmid' => $context->instanceid,
            'sesskey' => sesskey(),
            'hasquestions' => (bool)$quiz->questions,
            'random' => $quiz->random,
            'canstart' => $quiz->questions && !$iswaiting && $obstacle['message'] === '',
            'iswaiting' => $iswaiting,
            'isdone' => $isdone,
            'checked' => $isdone ? userdate($job->timemodified) : '',
            'ischanged' => $isdone && $job->result['hash'] !== $quiz->hash(),
            'incomplete' => $isdone && $job->result['incomplete'],
            'error' => $job && $job->status === jobs::FAILED ? (string)$job->error : '',
            'hint' => $hint === '' ? '' : get_string('hint:' . $hint, 'qbank_privateai'),
            'rows' => self::export_rows($blueprint, count($quiz->questions)),
            'questions' => $questions,
            'nofindings' => $isdone && !array_filter(array_column($questions, 'findings')),
        ];
    }

    /**
     * The spread over the levels.
     *
     * @param blueprint $blueprint Blueprint.
     * @param int $total Number of questions.
     * @return array[] Template data.
     */
    private static function export_rows(blueprint $blueprint, int $total): array {
        $names = levels::names() + ['none' => get_string('level:none', 'qbank_privateai')];
        $rows = [];
        foreach ($blueprint->rows as $level => $row) {
            if ($level === 'none' && !$row['questions']) {
                continue;
            }
            $rows[] = [
                'name' => $names[$level],
                'questions' => $row['questions'],
                'marks' => format_float($row['marks'], 2, true, true),
                'percent' => $total ? (int)round(100 * $row['questions'] / $total) : 0,
            ];
        }
        return $rows;
    }

    /**
     * Questions with what was found.
     *
     * @param \context_module $context Quiz.
     * @param quiz_questions $quiz Questions.
     * @param blueprint $blueprint Blueprint.
     * @param array[] $findings Findings of the last check.
     * @return array[] Template data.
     */
    private static function export_questions(
        \context_module $context,
        quiz_questions $quiz,
        blueprint $blueprint,
        array $findings
    ): array {
        $names = levels::names();
        $back = new \moodle_url('/question/bank/privateai/check.php', ['cmid' => $context->instanceid]);
        $list = [];
        foreach ($quiz->questions as $id => $question) {
            $level = $blueprint->levels[$id];
            $list[] = [
                'number' => $question->number,
                'name' => $question->name,
                'text' => shorten_text($question->text, 200),
                'level' => $names[$level] ?? '',
                'isestimate' => $question->level === '' && $level !== '',
                'editurl' => question_has_capability_on($id, 'edit') ? (new \moodle_url(
                    '/question/bank/editquestion/question.php',
                    ['id' => $id, 'cmid' => $context->instanceid, 'returnurl' => $back->out_as_local_url(false)]
                ))->out(false) : '',
                'findings' => self::export_findings($id, $quiz, $findings),
            ];
        }
        return $list;
    }

    /**
     * What was found in one question.
     *
     * @param int $id Question.
     * @param quiz_questions $quiz Questions.
     * @param array[] $findings All findings.
     * @return array[] Template data.
     */
    private static function export_findings(int $id, quiz_questions $quiz, array $findings): array {
        $list = [];
        foreach ($findings as $finding) {
            $other = $quiz->questions[$finding['other'] ?? 0] ?? null;
            // The quiz may have changed since the check.
            if ($finding['question'] !== $id || ($finding['kind'] === checker::LEAK && !$other)) {
                continue;
            }
            $list[] = [
                'kind' => get_string('finding:' . $finding['kind'], 'qbank_privateai'),
                'words' => $finding['quote'],
                'why' => $finding['why'] !== '' || !$other ? $finding['why']
                    : get_string('finding:leak_text', 'qbank_privateai'),
                'other' => $other ? get_string('finding:leak_to', 'qbank_privateai', $other->number) : '',
                'suggestion' => $finding['suggestion'],
            ];
        }
        return $list;
    }
}
