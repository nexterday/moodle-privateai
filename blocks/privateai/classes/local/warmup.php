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

use mod_quiz\quiz_attempt;

/**
 * Questions a learner got wrong in quizzes and sees again after some days.
 *
 * A question appears only while Moodle would show its right answer to this learner anyway. No model is involved.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class warmup {
    /** @var string Table of the cards. */
    public const TABLE = 'block_privateai_card';

    /** @var int[] Days until a question comes back, by how often in a row the learner knew it. */
    private const DAYS = [1, 3, 7, 14, 30];

    /** @var int Questions a day. */
    public const DAILY = 5;

    /**
     * What a learner can look at now.
     *
     * @param \stdClass $course Course.
     * @param int $userid Learner, who must be the current user.
     * @return array Keys: isbusy (an attempt is open in this course), items (question, right, answer, quizid, questionid, quiz,
     *               url and step) and done (how many were looked at today).
     */
    public static function read(\stdClass $course, int $userid): array {
        global $DB;
        $today = usergetmidnight(time());
        $done = $DB->count_records_select(
            self::TABLE,
            'userid = :userid AND courseid = :courseid AND timemodified >= :today',
            ['userid' => $userid, 'courseid' => $course->id, 'today' => $today]
        );
        $quizzes = [];
        foreach (get_fast_modinfo($course, $userid)->get_instances_of('quiz') as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress) {
                $quizzes[(int)$cm->instance] = $cm;
            }
        }
        $result = ['isbusy' => self::is_busy((int)$course->id, $userid), 'items' => [], 'done' => $done];
        if ($result['isbusy'] || !$quizzes) {
            return $result;
        }
        $cards = [];
        foreach ($DB->get_records(self::TABLE, ['userid' => $userid, 'courseid' => $course->id]) as $card) {
            $cards[$card->quizid . '-' . $card->questionid] = $card;
        }
        foreach ($quizzes as $quizid => $cm) {
            foreach (self::mistakes($quizid, $cm, $userid) as $item) {
                $card = $cards[$quizid . '-' . $item['questionid']] ?? null;
                // What comes back today comes before what is new.
                if (!$card || ($card->timedue > 0 && $card->timedue <= time())) {
                    $result['items'][] = $item + ['step' => (int)($card->step ?? 0), 'due' => (int)($card->timedue ?? PHP_INT_MAX)];
                }
            }
        }
        usort($result['items'], static fn(array $a, array $b): int => $a['due'] <=> $b['due']);
        $result['items'] = array_slice($result['items'], 0, max(0, self::DAILY - $done));
        return $result;
    }

    /**
     * How many questions wait, for the course page.
     *
     * @param \stdClass $course Course.
     * @param int $userid Learner, who must be the current user.
     * @return int
     */
    public static function count_waiting(\stdClass $course, int $userid): int {
        $cache = \cache::make(gate::COMPONENT, 'waiting');
        $count = $cache->get($userid . '_' . $course->id);
        if ($count === false) {
            $count = count(self::read($course, $userid)['items']);
            $cache->set($userid . '_' . $course->id, $count);
        }
        return $count;
    }

    /**
     * Note whether the learner knew the answer.
     *
     * @param \stdClass $course Course.
     * @param int $userid Learner, who must be the current user.
     * @param int $quizid Quiz.
     * @param int $questionid Question.
     * @param bool $knew Whether the learner knew it.
     */
    public static function rate(\stdClass $course, int $userid, int $quizid, int $questionid, bool $knew): void {
        global $DB;
        // Only what waits right now can be rated, so nobody can write down anything about other questions.
        $item = array_filter(self::read($course, $userid)['items'], static fn(array $item): bool
            => $item['quizid'] === $quizid && $item['questionid'] === $questionid);
        if (!$item) {
            return;
        }
        $step = $knew ? reset($item)['step'] + 1 : 0;
        $days = $knew ? self::DAYS[$step - 1] ?? 0 : 1;
        $card = [
            'step' => $step,
            // In the morning, whenever the learner opens the course.
            'timedue' => $days ? usergetmidnight(time() + $days * DAYSECS) : 0,
            'timemodified' => time(),
        ];
        $key = ['userid' => $userid, 'quizid' => $quizid, 'questionid' => $questionid];
        $id = $DB->get_field(self::TABLE, 'id', $key);
        if ($id) {
            $DB->update_record(self::TABLE, (object)($card + ['id' => $id]));
        } else {
            $DB->insert_record(self::TABLE, (object)($card + $key + ['courseid' => $course->id]));
        }
        \cache::make(gate::COMPONENT, 'waiting')->delete($userid . '_' . $course->id);
    }

    /**
     * Forget everything about a course.
     *
     * @param int $courseid Course.
     */
    public static function forget(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Whether the learner is in the middle of a quiz of the course. The same question can be in it.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return bool
     */
    private static function is_busy(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1 FROM {quiz_attempts} a JOIN {quiz} q ON q.id = a.quiz
              WHERE q.course = :courseid AND a.userid = :userid AND a.preview = 0 AND a.state IN ('inprogress', 'overdue')",
            ['courseid' => $courseid, 'userid' => $userid]
        );
    }

    /**
     * What the learner got wrong in the last attempt at a quiz, if it can be shown now.
     *
     * @param int $quizid Quiz.
     * @param \cm_info $cm Its course module.
     * @param int $userid Learner.
     * @return array[]
     */
    private static function mistakes(int $quizid, \cm_info $cm, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attempts = quiz_get_user_attempts($quizid, $userid);
        $attempts = array_filter($attempts, static fn(\stdClass $attempt): bool => $attempt->state === quiz_attempt::FINISHED);
        $last = end($attempts);
        if (!$last) {
            return [];
        }
        $quiz = quiz_update_effective_access($DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST), $userid);
        if (!self::may_show($quiz, $last, $cm)) {
            return [];
        }
        $items = [];
        foreach (attempts::read($quizid, ':learner', ['learner' => $userid]) as $row) {
            [$question, $options] = attempts::split($row);
            $right = trim((string)$row->rightanswer);
            if ($row->iswrong && $question !== '' && $right !== '') {
                $items[] = [
                    'quizid' => $quizid,
                    'questionid' => (int)$row->questionid,
                    'question' => $question,
                    'options' => $options,
                    'right' => $right,
                    'answer' => trim((string)$row->responsesummary),
                    'quiz' => $cm->get_formatted_name(),
                    'url' => (new \moodle_url('/mod/quiz/review.php', ['attempt' => $row->attemptid]))->out(false)
                        . '#question-' . $last->uniqueid . '-' . $row->slot,
                ];
            }
        }
        return $items;
    }

    /**
     * Whether the learner may see questions, marks and right answers of an attempt at this moment.
     *
     * @param \stdClass $quiz Quiz with the dates of this learner.
     * @param \stdClass $attempt Attempt.
     * @param \cm_info $cm Course module.
     * @return bool
     */
    private static function may_show(\stdClass $quiz, \stdClass $attempt, \cm_info $cm): bool {
        global $DB;
        // A quiz for a locked browser is not to be read outside of it.
        $islocked = $DB->get_field('quizaccess_seb_quizsettings', 'requiresafeexambrowser', ['quizid' => $quiz->id]);
        if ($islocked || !in_array($quiz->browsersecurity, ['-', ''], true)) {
            return false;
        }
        $options = quiz_get_review_options($quiz, $attempt, $cm->context);
        $visible = \question_display_options::VISIBLE;
        return (bool)$options->attempt && (int)$options->correctness === $visible && (int)$options->rightanswer === $visible;
    }
}
