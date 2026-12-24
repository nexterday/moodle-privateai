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

use block_privateai\event\ticket_answered;
use block_privateai\event\ticket_closed;
use block_privateai\event\ticket_deleted;
use block_privateai\event\ticket_opened;

/**
 * Exit tickets: a few questions at the end of a lesson.
 *
 * Teachers see how many learners chose each answer, and never who.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tickets {
    /** @var string Table of the tickets. */
    public const TABLE = 'block_privateai_ticket';

    /** @var string Table of the answers. */
    public const ANSWERS = 'block_privateai_answer';

    /** @var int Questions on a ticket. */
    public const QUESTIONS = 3;

    /** @var int Answers to choose from. */
    public const OPTIONS = 4;

    /** @var int Learners that must have answered before a teacher sees numbers. With fewer, everybody could guess who it was. */
    public const LEAST = 3;

    /**
     * Open a ticket.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @param string $title Title.
     * @param array[] $questions Questions with text, options and right (number of the right option, from 0).
     * @param int $seconds How long it stays open.
     * @param int $groupid Group, 0 for everybody.
     * @return int Ticket.
     */
    public static function open(
        \stdClass $course,
        int $userid,
        string $title,
        array $questions,
        int $seconds,
        int $groupid
    ): int {
        global $DB;
        $groups = self::choices($course, $userid);
        if (!isset($groups[$groupid])) {
            throw new \moodle_exception('nopermissions', 'error', '', get_string('ticket:group', gate::COMPONENT));
        }
        $id = $DB->insert_record(self::TABLE, (object)[
            'courseid' => $course->id,
            'groupid' => $groupid,
            'userid' => $userid,
            'title' => $title,
            'questions' => json_encode($questions),
            'timecreated' => time(),
            'timeclose' => time() + $seconds,
        ]);
        self::tell(ticket_opened::class, (int)$course->id, $id);
        return $id;
    }

    /**
     * For whom a teacher can open a ticket.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return string[] Names of groups by id, 0 for everybody.
     */
    public static function choices(\stdClass $course, int $userid): array {
        $own = gate::groups($course, $userid);
        $choices = $own === null ? [0 => get_string('allparticipants')] : [];
        $context = \context_course::instance($course->id);
        foreach (groups_get_all_groups($course->id, 0, $course->defaultgroupingid, 'g.*', false, true) as $group) {
            if ($own === null || in_array((int)$group->id, $own, true)) {
                $choices[(int)$group->id] = format_string($group->name, true, ['context' => $context, 'escape' => false]);
            }
        }
        return $choices;
    }

    /**
     * A ticket of a course.
     *
     * @param int $id Ticket.
     * @param int $courseid Course.
     * @return \stdClass Record with decoded questions, and isopen.
     */
    public static function get(int $id, int $courseid): \stdClass {
        global $DB;
        return self::decode($DB->get_record(self::TABLE, ['id' => $id, 'courseid' => $courseid], '*', MUST_EXIST));
    }

    /**
     * Whether a teacher may see the results of a ticket.
     *
     * @param \stdClass $ticket Ticket.
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return bool
     */
    public static function may_teach(\stdClass $ticket, \stdClass $course, int $userid): bool {
        $groups = gate::groups($course, $userid);
        return $groups === null || !$ticket->groupid || in_array((int)$ticket->groupid, $groups, true);
    }

    /**
     * Whether a teacher may close or delete a ticket. A ticket for the whole course belongs to more groups than one, so with
     * separate groups that is for the teacher who opened it and for those who see all groups.
     *
     * @param \stdClass $ticket Ticket.
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return bool
     */
    public static function may_change(\stdClass $ticket, \stdClass $course, int $userid): bool {
        return self::may_teach($ticket, $course, $userid)
            && ($ticket->groupid || (int)$ticket->userid === $userid || gate::groups($course, $userid) === null);
    }

    /**
     * Whether a ticket is for a learner.
     *
     * @param \stdClass $ticket Ticket.
     * @param int $userid Learner.
     * @return bool
     */
    public static function is_for(\stdClass $ticket, int $userid): bool {
        return !$ticket->groupid || groups_is_member($ticket->groupid, $userid);
    }

    /**
     * Tickets a teacher may see, the newest first.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return \stdClass[]
     */
    public static function of_teacher(\stdClass $course, int $userid): array {
        global $DB;
        $tickets = array_map(self::decode(...), $DB->get_records(self::TABLE, ['courseid' => $course->id], 'id DESC'));
        return array_filter($tickets, static fn(\stdClass $ticket): bool => self::may_teach($ticket, $course, $userid));
    }

    /**
     * Open tickets a learner has not answered.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return \stdClass[]
     */
    public static function waiting(int $courseid, int $userid): array {
        global $DB;
        $tickets = $DB->get_records_sql('SELECT t.* FROM {' . self::TABLE . '} t
              WHERE t.courseid = :courseid AND t.timeclose > :now AND NOT EXISTS (
                    SELECT 1 FROM {' . self::ANSWERS . '} a WHERE a.ticketid = t.id AND a.userid = :userid)
           ORDER BY t.timeclose', ['courseid' => $courseid, 'now' => time(), 'userid' => $userid]);
        return array_filter(array_map(self::decode(...), $tickets), static fn(\stdClass $ticket): bool
            => self::is_for($ticket, $userid));
    }

    /**
     * What a learner answered.
     *
     * @param int $id Ticket.
     * @param int $userid Learner.
     * @return int[]|null Number of the chosen option by question. Null when there is no answer yet.
     */
    public static function answer_of(int $id, int $userid): ?array {
        global $DB;
        $choices = $DB->get_field(self::ANSWERS, 'choices', ['ticketid' => $id, 'userid' => $userid]);
        return $choices === false ? null : json_decode($choices, true);
    }

    /**
     * Answer a ticket. This works once.
     *
     * @param \stdClass $ticket Ticket.
     * @param int $userid Learner.
     * @param int[] $choices Number of the chosen option by question.
     * @return bool Whether the answer counts.
     */
    public static function answer(\stdClass $ticket, int $userid, array $choices): bool {
        global $DB;
        if (!$ticket->isopen || !self::is_for($ticket, $userid) || self::answer_of((int)$ticket->id, $userid) !== null) {
            return false;
        }
        $clean = [];
        foreach ($ticket->questions as $i => $question) {
            // Without a choice, -1 says that the learner left it out.
            $clean[] = isset($choices[$i], $question['options'][$choices[$i]]) ? $choices[$i] : -1;
        }
        try {
            $DB->insert_record(self::ANSWERS, (object)['ticketid' => $ticket->id, 'userid' => $userid,
                'choices' => json_encode($clean), 'timecreated' => time()]);
        } catch (\dml_write_exception $e) {
            // Sent twice at the same moment.
            return false;
        }
        self::tell(ticket_answered::class, (int)$ticket->courseid, (int)$ticket->id);
        return true;
    }

    /**
     * How many learners chose what.
     *
     * @param \stdClass $ticket Ticket.
     * @param \stdClass $course Course.
     * @param int $userid Teacher, who sees only learners of the own groups when groups are separate.
     * @return array Keys: answers (how many learners) and counts (by question and option, empty when too few answered).
     */
    public static function results(\stdClass $ticket, \stdClass $course, int $userid): array {
        global $DB;
        [$sql, $params] = gate::learners(\context_course::instance($course->id), gate::PRACTISE, gate::groups($course, $userid));
        $rows = $DB->get_fieldset_select(
            self::ANSWERS,
            'choices',
            "ticketid = :ticketid AND userid IN ($sql)",
            $params + ['ticketid' => $ticket->id]
        );
        if (count($rows) < self::LEAST) {
            return ['answers' => count($rows), 'counts' => []];
        }
        $counts = array_map(static fn(array $question): array => array_fill(0, count($question['options']), 0), $ticket->questions);
        foreach ($rows as $row) {
            foreach (json_decode($row, true) as $i => $choice) {
                if ($choice >= 0) {
                    $counts[$i][$choice]++;
                }
            }
        }
        return ['answers' => count($rows), 'counts' => $counts];
    }

    /**
     * What was difficult on a ticket, in the form of lesson::read().
     *
     * @param \stdClass $ticket Ticket.
     * @param array $results See results().
     * @return array[]
     */
    public static function difficult(\stdClass $ticket, array $results): array {
        $questions = [];
        foreach ($results['counts'] as $i => $counts) {
            $question = $ticket->questions[$i];
            $wrong = array_diff_key($counts, [$question['right'] => 0]);
            $questions[] = [
                'text' => $question['text'],
                'of' => $results['answers'],
                'count' => $results['answers'] - $counts[$question['right']],
                'right' => $question['options'][$question['right']],
                'answers' => array_combine(array_intersect_key($question['options'], $wrong), $wrong),
            ];
        }
        return lesson::difficult($questions);
    }

    /**
     * Close a ticket now.
     *
     * @param \stdClass $ticket Ticket.
     */
    public static function close(\stdClass $ticket): void {
        global $DB;
        if ($ticket->isopen) {
            $DB->set_field(self::TABLE, 'timeclose', time(), ['id' => $ticket->id]);
            self::tell(ticket_closed::class, (int)$ticket->courseid, (int)$ticket->id);
        }
    }

    /**
     * Delete a ticket and its answers.
     *
     * @param \stdClass $ticket Ticket.
     */
    public static function delete(\stdClass $ticket): void {
        global $DB;
        $DB->delete_records(self::ANSWERS, ['ticketid' => $ticket->id]);
        $DB->delete_records(self::TABLE, ['id' => $ticket->id]);
        self::tell(ticket_deleted::class, (int)$ticket->courseid, (int)$ticket->id);
    }

    /**
     * Forget all tickets of a course.
     *
     * @param int $courseid Course.
     */
    public static function forget(int $courseid): void {
        global $DB;
        self::forget_answers($courseid);
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Forget what learners answered in a course.
     *
     * @param int $courseid Course.
     */
    public static function forget_answers(int $courseid): void {
        global $DB;
        $DB->delete_records_select(
            self::ANSWERS,
            'ticketid IN (SELECT id FROM {' . self::TABLE . '} WHERE courseid = :courseid)',
            ['courseid' => $courseid]
        );
    }

    /**
     * Make a record usable.
     *
     * @param \stdClass $ticket Record.
     * @return \stdClass
     */
    private static function decode(\stdClass $ticket): \stdClass {
        $ticket->questions = json_decode($ticket->questions, true);
        $ticket->isopen = $ticket->timeclose > time();
        return $ticket;
    }

    /**
     * Write an event.
     *
     * @param string $event Class of the event.
     * @param int $courseid Course.
     * @param int $id Ticket.
     */
    private static function tell(string $event, int $courseid, int $id): void {
        $event::create(['context' => \context_course::instance($courseid), 'objectid' => $id])->trigger();
    }
}
