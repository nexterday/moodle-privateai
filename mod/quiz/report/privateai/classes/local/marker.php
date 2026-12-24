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

namespace quiz_privateai\local;

use mod_quiz\quiz_attempt;

/**
 * Gives points to answers through the marking of the quiz itself, so grades, history and events are the same as by hand.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class marker {
    /** @var int Empty file area for the comments. */
    private int $draftid = 0;

    /**
     * Constructor.
     *
     * @param \stdClass $quiz Quiz.
     * @param \stdClass|\cm_info $cm Course module.
     * @param \stdClass $course Course.
     * @param int $slot Place in the quiz.
     */
    public function __construct(
        /** @var \stdClass Quiz. */
        private readonly \stdClass $quiz,
        /** @var \stdClass|\cm_info Course module. */
        private readonly \stdClass|\cm_info $cm,
        /** @var \stdClass Course. */
        private readonly \stdClass $course,
        /** @var int Place in the quiz. */
        private readonly int $slot,
    ) {
    }

    /**
     * Give the same points and comment to answers.
     *
     * @param answer[] $answers Answers.
     * @param float $mark Points.
     * @param string $comment Comment, plain text.
     * @return int How many got them. An answer that somebody else marked in the meantime keeps its points.
     */
    public function mark(array $answers, float $mark, string $comment): int {
        global $DB;
        if (!$answers) {
            return 0;
        }
        \core_php_time_limit::raise(600);
        $this->draftid = file_get_unused_draft_itemid();
        [$sql, $params] = $DB->get_in_or_equal(array_column($answers, 'usageid'), SQL_PARAMS_NAMED);
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            "uniqueid $sql AND quiz = :quiz AND preview = 0 AND state = :state",
            $params + ['quiz' => $this->quiz->id, 'state' => quiz_attempt::FINISHED],
            '',
            'uniqueid, id'
        );
        $done = 0;
        foreach ($answers as $answer) {
            if (isset($attempts[$answer->usageid])) {
                $attempt = $DB->get_record('quiz_attempts', ['uniqueid' => $answer->usageid], '*', MUST_EXIST);
                $done += (int)$this->mark_one($attempt, $answer, $mark, $comment);
            }
        }
        return $done;
    }

    /**
     * Mark one answer.
     *
     * @param \stdClass $attempt Row of the attempt.
     * @param answer $answer Answer.
     * @param float $mark Points.
     * @param string $comment Comment.
     * @return bool Whether it was marked.
     */
    private function mark_one(\stdClass $attempt, answer $answer, float $mark, string $comment): bool {
        $object = new quiz_attempt($attempt, $this->quiz, $this->cm, $this->course);
        $question = $object->get_question_attempt($this->slot);
        $steps = $question->get_sequence_check_count();
        if ($steps !== $answer->steps + 1) {
            return false;
        }
        $prefix = $question->get_field_prefix();
        $object->process_submitted_actions(time(), false, [
            'slots' => (string)$this->slot,
            $prefix . ':sequencecheck' => (string)$steps,
            $prefix . '-mark' => format_float($mark, -1),
            $prefix . '-maxmark' => (string)$question->get_max_mark(),
            $prefix . '-comment' => $comment,
            // Without a file area, even an empty one, the quiz drops the comment and the points.
            $prefix . '-comment:itemid' => (string)$this->draftid,
            $prefix . '-commentformat' => (string)FORMAT_PLAIN,
        ]);
        if ($object->get_question_attempt($this->slot)->get_num_steps() === $steps) {
            return false;
        }
        \mod_quiz\event\question_manually_graded::create([
            'objectid' => $question->get_question_id(),
            'courseid' => $object->get_courseid(),
            'context' => $object->get_context(),
            'other' => ['quizid' => $object->get_quizid(), 'attemptid' => $object->get_attemptid(), 'slot' => $this->slot],
        ])->trigger();
        return true;
    }
}
