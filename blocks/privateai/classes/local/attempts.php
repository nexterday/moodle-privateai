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
 * Reads which questions of a quiz went wrong. Only the last finished attempt of each learner counts.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempts {
    /** @var string[] Question types without a right answer to compare with. */
    private const LEFT_OUT = ['description', 'essay'];

    /**
     * Marked questions of the last finished attempts.
     *
     * @param int $quizid Quiz.
     * @param string $people SQL for the ids of the learners.
     * @param array $params Its parameters.
     * @return \Generator Records: attemptid, userid, questionid, questionsummary, rightanswer, responsesummary, slot, qtype,
     *                    iswrong.
     */
    public static function read(int $quizid, string $people, array $params): \Generator {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/lib.php');
        [$sql, $types] = $DB->get_in_or_equal(self::LEFT_OUT, SQL_PARAMS_NAMED, 'type', false);
        $records = $DB->get_recordset_sql(
            "SELECT qa.id, a.id AS attemptid, a.userid, qa.questionid, qa.questionsummary, qa.rightanswer, qa.responsesummary,
                    qa.slot, q.qtype, s.state
               FROM {quiz_attempts} a
               JOIN {question_attempts} qa ON qa.questionusageid = a.uniqueid
               JOIN {question} q ON q.id = qa.questionid AND q.qtype $sql
               JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
              WHERE a.quiz = :quiz AND a.preview = 0 AND a.state = :finished AND qa.maxmark > 0 AND a.userid IN ($people)
                    AND a.attempt = (SELECT MAX(b.attempt) FROM {quiz_attempts} b
                                      WHERE b.quiz = a.quiz AND b.userid = a.userid AND b.preview = 0 AND b.state = :alsofinished)
                    AND s.sequencenumber = (SELECT MAX(t.sequencenumber) FROM {question_attempt_steps} t
                                             WHERE t.questionattemptid = qa.id)
           ORDER BY a.id, qa.slot",
            $types + $params + ['quiz' => $quizid, 'finished' => 'finished', 'alsofinished' => 'finished']
        );
        foreach ($records as $record) {
            $state = \question_state::get($record->state);
            // Moodle does not count a question without an answer as marked, but the learner did not know it either.
            if ($state->is_graded() || $state->is_gave_up()) {
                $record->iswrong = !$state->is_correct();
                yield $record;
            }
        }
        $records->close();
    }

    /**
     * The question and its options. Moodle writes the options of a multiple choice question behind the question.
     *
     * @param \stdClass $row See read().
     * @return string[] The question, and its options with a semicolon between them, which can be empty.
     */
    public static function split(\stdClass $row): array {
        $text = trim((string)$row->questionsummary);
        $right = explode('; ', trim((string)$row->rightanswer))[0];
        // Behind a paragraph there is a space before the colon that Moodle adds, which no other colon has.
        $isafterparagraph = (bool)preg_match('/\s: /', $text);
        $parts = preg_split($isafterparagraph ? '/\s: /' : '/: /', $text);
        $glue = $isafterparagraph ? ' : ' : ': ';
        // The question or an option can hold a colon too.
        for ($i = count($parts) - 1; $row->qtype === 'multichoice' && $i > 0; $i--) {
            $options = implode($glue, array_slice($parts, $i));
            if (in_array($right, explode('; ', $options), true)) {
                return [trim(implode($glue, array_slice($parts, 0, $i))), $options];
            }
        }
        return [$text, ''];
    }
}
