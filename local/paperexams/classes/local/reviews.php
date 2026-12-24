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

namespace local_paperexams\local;

/**
 * Requests of learners for a second look at a part of their exam.
 *
 * Who looks again does not see the first points on the page. A person decides at the end, never a model.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reviews {
    /** @var string Table. */
    public const TABLE = 'local_paperexams_review';

    /** @var int Nobody has looked again. */
    public const OPEN = 0;

    /** @var int Somebody has looked again, and it has to be decided. */
    public const LOOKED = 1;

    /** @var int The learner has the answer. */
    public const FINISHED = 2;

    /** @var int Most requests of a learner for an exam. */
    private const MOST = 10;

    /** @var int Longest text. */
    public const LONGEST = 2000;

    /**
     * Whether a learner may see the scans of the own exam.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return bool
     */
    public static function is_visible(exam $exam, int $userid): bool {
        return booklets::number_of($exam, $userid) > 0 && marking::released($exam, $userid) !== '';
    }

    /**
     * Why a learner cannot ask for a second look now.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return string Empty when it is possible.
     */
    public static function obstacle(exam $exam, int $userid): string {
        global $DB;
        if (!self::is_visible($exam, $userid) || !has_capability(exam::ASK, $exam->context, $userid)) {
            return get_string('reviews:notyet', exam::COMPONENT);
        }
        if (time() > (int)$exam->record->reviewuntil) {
            return get_string($exam->record->reviewuntil ? 'reviews:over' : 'reviews:never', exam::COMPONENT);
        }
        return $DB->count_records(self::TABLE, ['cmid' => $exam->cm->id, 'userid' => $userid]) >= self::MOST
            ? get_string('reviews:toomany', exam::COMPONENT, self::MOST) : '';
    }

    /**
     * Ask for a second look.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @param string $part Part of the exam.
     * @param string $reason Reason.
     * @return int
     */
    public static function ask(exam $exam, int $userid, string $part, string $reason): int {
        global $DB;
        $problem = self::obstacle($exam, $userid);
        $part = \core_text::substr(trim($part), 0, 255);
        $reason = \core_text::substr(trim($reason), 0, self::LONGEST);
        if ($problem !== '' || $part === '' || $reason === '') {
            throw new \moodle_exception('reviews:refused', exam::COMPONENT, '', $problem);
        }
        $id = (int)$DB->insert_record(self::TABLE, (object)['cmid' => $exam->cm->id, 'userid' => $userid, 'part' => $part,
            'reason' => $reason, 'timecreated' => time()]);
        \local_paperexams\event\review_requested::create(['objectid' => $id, 'context' => $exam->context, 'userid' => $userid])
            ->trigger();
        return $id;
    }

    /**
     * Requests a teacher may see, open ones first.
     *
     * @param exam $exam Exam.
     * @param int $userid Teacher.
     * @return \stdClass[]
     */
    public static function all(exam $exam, int $userid): array {
        global $DB;
        if (!$exam->may_mark($userid)) {
            return [];
        }
        $learners = $exam->learners($userid);
        return array_filter(
            $DB->get_records(self::TABLE, ['cmid' => $exam->cm->id], 'state, timecreated'),
            static fn(\stdClass $review): bool => isset($learners[$review->userid])
        );
    }

    /**
     * Whether somebody gave the first points and so should not look again.
     *
     * @param exam $exam Exam.
     * @param \stdClass $review Request.
     * @param int $userid Teacher.
     * @return bool
     */
    public static function is_same_person(exam $exam, \stdClass $review, int $userid): bool {
        return (int)(marking::current($exam, (int)$review->userid)->grader ?? 0) === $userid;
    }

    /**
     * Keep the points of the second look.
     *
     * @param exam $exam Exam.
     * @param \stdClass $review Request.
     * @param int $userid Teacher.
     * @param float $points Points.
     * @param float $max Most points for this part.
     */
    public static function look(exam $exam, \stdClass $review, int $userid, float $points, float $max): void {
        global $DB;
        if ((int)$review->state !== self::OPEN || $points < 0 || $max <= 0 || $points > $max || $max > 9999) {
            throw new \moodle_exception('review:points', exam::COMPONENT);
        }
        $DB->update_record(self::TABLE, (object)['id' => $review->id, 'reviewerid' => $userid, 'points' => $points,
            'maxpoints' => $max, 'state' => self::LOOKED]);
    }

    /**
     * Answer the learner. Points are changed on the page for marking before.
     *
     * @param exam $exam Exam.
     * @param \stdClass $review Request.
     * @param int $userid Teacher.
     * @param string $answer Answer.
     */
    public static function finish(exam $exam, \stdClass $review, int $userid, string $answer): void {
        global $DB;
        $answer = \core_text::substr(trim($answer), 0, self::LONGEST);
        if ((int)$review->state !== self::LOOKED || $answer === '') {
            throw new \moodle_exception('review:noanswer', exam::COMPONENT);
        }
        $DB->update_record(self::TABLE, (object)['id' => $review->id, 'answer' => $answer, 'state' => self::FINISHED,
            'timefinished' => time()]);
        \local_paperexams\event\review_finished::create(['objectid' => $review->id, 'context' => $exam->context,
            'userid' => $userid, 'relateduserid' => $review->userid])->trigger();
        self::tell($exam, (int)$review->userid);
    }

    /**
     * Tell a learner that there is an answer.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     */
    private static function tell(exam $exam, int $userid): void {
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $a = format_string($exam->cm->name, true, ['context' => $exam->context, 'escape' => false]);
        $text = static fn(string $name): string
            => get_string_manager()->get_string($name, exam::COMPONENT, $a, $user->lang ?: null);
        $message = new \core\message\message();
        $message->component = exam::COMPONENT;
        $message->name = 'reviewdone';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text('message:reviewdone');
        $message->fullmessage = $text('message:reviewdone_body');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $exam->course->id;
        $message->contexturl = (new \moodle_url('/local/paperexams/reviews.php', ['id' => $exam->cm->id]))->out(false);
        $message->contexturlname = $text('reviews:mine');
        message_send($message);
    }
}
