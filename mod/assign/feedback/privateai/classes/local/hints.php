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

namespace assignfeedback_privateai\local;

use assignfeedback_privateai\event\hints_requested;
use assignfeedback_privateai\task\give_hints;
use local_privateai\api;

/**
 * Hints for learners on a draft, before they hand it in.
 *
 * They see gaps, never points, levels or a text to copy. A try that fails does not count.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hints {
    /** @var string Table, one row for each time a learner asks. */
    public const TABLE = 'assignfeedback_privateai_hints';

    /** @var string Task of the engine. */
    public const TASK = 'give_hints';

    /** @var string Status: waiting or being worked on. */
    public const QUEUED = 'queued';

    /** @var string Status: the learner can read it. */
    public const READY = 'ready';

    /** @var string Status: given up. */
    public const FAILED = 'failed';

    /** @var int Most tries a teacher can allow. */
    public const MOST_TRIES = 10;

    /** @var int Tries when the teacher changes nothing. */
    public const TRIES = 2;

    /** @var int[] Days before the due date after which nobody can ask any more. 0 is the end of submissions. */
    public const DAYS = [0, 1, 2, 3, 7, 14];

    /** @var string Mark of a learner on a hint: on their list. */
    public const TAKE = 'take';

    /** @var string Mark: on their list and ticked off. */
    public const DONE = 'done';

    /** @var string Mark: set aside. */
    public const SKIP = 'skip';

    /** @var int Most criteria of one request. */
    private const MOST_CRITERIA = 12;

    /** @var int How long hints are kept. */
    private const KEEP = 180 * DAYSECS;

    /**
     * Whether administrators allow hints on this site.
     *
     * @return bool
     */
    public static function is_allowed(): bool {
        return get_config(gate::COMPONENT, 'allowhints') !== '0';
    }

    /**
     * Whether a teacher switched hints on in an assignment.
     *
     * @param \assign $assign Assignment.
     * @return bool
     */
    public static function is_on(\assign $assign): bool {
        return self::is_allowed() && (bool)gate::plugin($assign)?->get_config('hints');
    }

    /**
     * What hints are about: the criteria of the rubric or marking guide, without the work as a whole.
     *
     * @param \assign $assign Assignment.
     * @return criterion[] By id. Empty when there is no rubric or marking guide that is ready for use.
     */
    public static function criteria(\assign $assign): array {
        return array_slice(array_diff_key(criterion::all($assign), [0 => true]), 0, self::MOST_CRITERIA, true);
    }

    /**
     * Whether teachers can read the hints.
     *
     * @param \assign $assign Assignment.
     * @return bool
     */
    public static function is_shared(\assign $assign): bool {
        return (bool)gate::plugin($assign)?->get_config('hintsshared');
    }

    /**
     * When hints end for a learner.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @return int 0 when they end with the submissions.
     */
    public static function closes(\assign $assign, int $userid): int {
        $days = (int)gate::plugin($assign)?->get_config('hintsdays');
        $flags = $assign->get_user_flags($userid, false);
        $due = max((int)$assign->get_instance($userid)->duedate, (int)($flags->extensionduedate ?? 0));
        return $days && $due ? $due - $days * DAYSECS : 0;
    }

    /**
     * What a learner can do right now.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @return array Keys left (tries), waiting (bool), closes (timestamp or 0) and reason (why they cannot ask, or empty).
     */
    public static function state(\assign $assign, int $userid): array {
        $rows = self::of_learner($assign, $userid);
        $tries = array_filter($rows, static fn(\stdClass $row): bool => $row->status !== self::FAILED);
        $allowed = (int)gate::plugin($assign)?->get_config('hintstries') ?: self::TRIES;
        $state = [
            'left' => max(0, $allowed - count($tries)),
            'waiting' => in_array(self::QUEUED, array_column($rows, 'status'), true),
            'closes' => self::closes($assign, $userid),
        ];
        return $state + ['reason' => self::reason($assign, $userid, $state)];
    }

    /**
     * Why a learner cannot ask for hints.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @param array $state Keys left, waiting and closes.
     * @return string Empty when they can.
     */
    private static function reason(\assign $assign, int $userid, array $state): string {
        $text = static fn(string $key): string => get_string($key, gate::COMPONENT);
        if (
            !$assign->submissions_open($userid) || ($state['closes'] && time() > $state['closes'])
                || !has_capability('mod/assign:submit', $assign->get_context(), $userid, false)
        ) {
            return $text('hints:closed');
        }
        if ($state['waiting'] || !$state['left']) {
            return $text($state['waiting'] ? 'hints:waiting' : 'hints:nonleft');
        }
        $submission = gate::submission($assign, $userid);
        if (!$submission || $submission->status === ASSIGN_SUBMISSION_STATUS_NEW || $assign->submission_empty($submission)) {
            return $text('hints:nodraft');
        }
        if (api::has_open_quiz_attempt($assign->get_context(), $userid)) {
            return $text('hints:quiz');
        }
        return gate::obstacle($assign->get_context(), $userid, self::TASK)['message'];
    }

    /**
     * Ask for hints on the draft that is saved in the assignment.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @return int Id of the request.
     */
    public static function ask(\assign $assign, int $userid): int {
        global $DB;
        // Two clicks at once are one try.
        $lock = \core\lock\lock_config::get_lock_factory(gate::COMPONENT)
            ->get_lock('hints' . $assign->get_instance()->id . '-' . $userid, 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $reason = self::is_on($assign) && self::criteria($assign) ? self::state($assign, $userid)['reason']
                : get_string('error:hintsoff', gate::COMPONENT);
            if ($reason !== '') {
                throw new \moodle_exception('error:resting', gate::COMPONENT, '', $reason);
            }
            $row = (object)['assignment' => $assign->get_instance()->id, 'userid' => $userid,
                'submission' => gate::submission($assign, $userid)->id, 'status' => self::QUEUED,
                // What the learner was told when they asked. A later change of the setting does not open old hints.
                'shared' => (int)self::is_shared($assign), 'timecreated' => time(), 'timemodified' => time()];
            $row->id = (int)$DB->insert_record(self::TABLE, $row);
            give_hints::queue($row->id);
        } finally {
            $lock->release();
        }
        hints_requested::create_from_request($assign, $row)->trigger();
        return $row->id;
    }

    /**
     * Look for gaps, one criterion after the other.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $row Request.
     */
    public static function work(\assign $assign, \stdClass $row): void {
        $userid = (int)$row->userid;
        $submission = gate::submission($assign, $userid);
        $criteria = self::criteria($assign);
        $context = $assign->get_context();
        $learns = is_enrolled($context, $userid, 'mod/assign:submit', true);
        if (!$submission || !$criteria || !$learns || !self::is_on($assign)) {
            throw new \moodle_exception('error:hintsoff', gate::COMPONENT);
        }
        // Taken before reading: when the learner changes the draft meanwhile, the hints count as older.
        $start = time();
        $work = work::read($assign, $submission, $userid);
        $instance = $assign->get_instance();
        $found = [];
        foreach ($criteria as $criterion) {
            // The notes of the teacher and the texts for markers can hold the solution. They are never sent.
            $result = api::run_task(self::TASK, [
                'title' => $instance->name,
                'task' => html_to_text($instance->intro . "\n" . ($instance->activity ?? ''), 0, false),
                'draft' => $work->text,
                'criterion' => $criterion->title,
                'description' => $criterion->open,
                'goal' => (string)(array_slice($criterion->levels, -1)[0]['text'] ?? ''),
            ], ['component' => gate::COMPONENT, 'userid' => $userid, 'context' => $context]);
            $found[] = [
                'title' => $criterion->title,
                'gaps' => !empty($result['gaps']),
                'hints' => self::clean($result['hints'] ?? null),
            ];
        }
        self::update($row, ['status' => self::READY, 'incomplete' => (int)$work->incomplete, 'timemodified' => $start,
            'content' => json_encode($found, JSON_INVALID_UTF8_SUBSTITUTE), 'error' => null]);
    }

    /**
     * Hints as the engine returned them, with nothing else.
     *
     * @param mixed $hints Hints.
     * @return array[] Keys hint and quote.
     */
    private static function clean(mixed $hints): array {
        $text = static fn(mixed $value): string => is_string($value) ? \core_text::substr(trim($value), 0, 1000) : '';
        $list = array_map(static fn(array $hint): array => ['hint' => $text($hint['hint'] ?? null),
            'quote' => $text($hint['quote'] ?? null)], array_filter((array)$hints, 'is_array'));
        return array_values(array_filter($list, static fn(array $hint): bool => $hint['hint'] !== '' || $hint['quote'] !== ''));
    }

    /**
     * Change a request.
     *
     * @param \stdClass $row Request.
     * @param array $changes Changed fields.
     */
    public static function update(\stdClass $row, array $changes): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)(['id' => $row->id] + $changes));
    }

    /**
     * A request that waits.
     *
     * @param int $id Request.
     * @return \stdClass|null
     */
    public static function get_waiting(int $id): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'status' => self::QUEUED]) ?: null;
    }

    /**
     * All requests of a learner in an assignment.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @return \stdClass[] The newest first.
     */
    public static function of_learner(\assign $assign, int $userid): array {
        global $DB;
        $key = ['assignment' => $assign->get_instance()->id, 'userid' => $userid];
        return $DB->get_records(self::TABLE, $key, 'timecreated DESC, id DESC');
    }

    /**
     * Finished requests of a learner for a template.
     *
     * The marks of the learner are not part of it: teachers read the same hints when they are shared.
     *
     * @param \stdClass[] $rows Requests.
     * @param \stdClass|null $submission Submission, to see whether the draft changed afterwards.
     * @return array[]
     */
    public static function export(array $rows, ?\stdClass $submission): array {
        $ready = array_filter($rows, static fn(\stdClass $row): bool => $row->status === self::READY);
        return array_values(array_map(static fn(\stdClass $row): array => [
            'time' => userdate((int)$row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'incomplete' => (bool)$row->incomplete,
            'outdated' => $submission && (int)$submission->timemodified > (int)$row->timemodified,
            'criteria' => array_map(static fn(array $entry): array => [
                'title' => $entry['title'],
                'fine' => !$entry['gaps'],
                'unsaid' => $entry['gaps'] && !$entry['hints'],
                'hints' => $entry['hints'],
            ], self::content($row)),
        ], $ready));
    }

    /**
     * Finished requests with the marks of the learner and the list they make of them. Only for the learner.
     *
     * @param \stdClass[] $rows Requests.
     * @param \stdClass|null $submission Submission, to see whether the draft changed afterwards.
     * @return array[] As from export(), with row, list, haslist and, for each hint, own (key, istaken, isdone, isskipped).
     */
    public static function export_own(array $rows, ?\stdClass $submission): array {
        $ready = array_values(array_filter($rows, static fn(\stdClass $row): bool => $row->status === self::READY));
        $results = self::export($ready, $submission);
        foreach ($results as $i => &$result) {
            $marks = self::marks($ready[$i]);
            $list = [];
            foreach ($result['criteria'] as $c => &$criterion) {
                foreach ($criterion['hints'] as $h => &$hint) {
                    $key = "$c-$h";
                    $mark = $marks[$key] ?? '';
                    $hint['own'] = ['row' => (int)$ready[$i]->id, 'key' => $key,
                        'istaken' => in_array($mark, [self::TAKE, self::DONE], true),
                        'isdone' => $mark === self::DONE, 'isskipped' => $mark === self::SKIP];
                    if ($hint['own']['istaken']) {
                        $list[] = ['title' => $criterion['title']] + $hint;
                    }
                }
                unset($hint);
            }
            unset($criterion);
            $result += ['row' => (int)$ready[$i]->id, 'list' => $list, 'haslist' => (bool)$list];
        }
        return $results;
    }

    /**
     * Mark a hint, or take a mark away. The mark is given as it shall be, so that a click sent twice changes nothing.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner. Nobody marks the hints of others.
     * @param int $rowid Request the hint belongs to.
     * @param string $key Place of the hint: number of the criterion, hyphen, number of the hint.
     * @param string $mark One of TAKE, DONE and SKIP, or empty.
     */
    public static function mark(\assign $assign, int $userid, int $rowid, string $key, string $mark): void {
        global $DB;
        if (!in_array($mark, ['', self::TAKE, self::DONE, self::SKIP], true)) {
            throw new \invalid_parameter_exception('Unknown mark');
        }
        // Two windows at once would otherwise lose one of two marks.
        $lock = \core\lock\lock_config::get_lock_factory(gate::COMPONENT)->get_lock('marks' . $rowid, 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $row = $DB->get_record(self::TABLE, ['id' => $rowid, 'userid' => $userid, 'status' => self::READY,
                'assignment' => $assign->get_instance()->id], '*', MUST_EXIST);
            [$c, $h] = array_map('intval', explode('-', $key . '-'));
            if ($key !== "$c-$h" || !isset(self::content($row)[$c]['hints'][$h])) {
                throw new \invalid_parameter_exception('Unknown hint');
            }
            $marks = array_filter([$key => $mark] + self::marks($row));
            self::update($row, ['marks' => $marks ? json_encode($marks) : null]);
        } finally {
            $lock->release();
        }
    }

    /**
     * The marks of a learner as sentences, for the export of their data.
     *
     * @param \stdClass $row Request.
     * @return string[] Hint and mark.
     */
    public static function marks_in_words(\stdClass $row): array {
        $content = self::content($row);
        $words = [];
        foreach (self::marks($row) as $key => $mark) {
            [$c, $h] = explode('-', $key);
            $hint = $content[$c]['hints'][$h] ?? ['hint' => '', 'quote' => ''];
            $words[] = ($hint['hint'] !== '' ? $hint['hint'] : $hint['quote']) . ': '
                . get_string('hints:' . $mark, gate::COMPONENT);
        }
        return $words;
    }

    /**
     * Criteria and hints of a request.
     *
     * @param \stdClass $row Request.
     * @return array[]
     */
    private static function content(\stdClass $row): array {
        return (array)json_decode((string)$row->content, true);
    }

    /**
     * Marks of a request.
     *
     * @param \stdClass $row Request.
     * @return string[] By place of the hint.
     */
    private static function marks(\stdClass $row): array {
        return (array)json_decode((string)$row->marks, true);
    }

    /**
     * Delete old hints, and those of submissions that are gone.
     */
    public static function clean_up(): void {
        global $DB;
        $DB->delete_records_select(
            self::TABLE,
            'timecreated < :before OR NOT EXISTS (SELECT 1 FROM {assign_submission} s WHERE s.id = submission)',
            ['before' => time() - self::KEEP]
        );
    }

    /**
     * Tell a learner that their hints are there, or that it did not work.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $row Request.
     * @param bool $ready Whether there are hints.
     */
    public static function notify(\assign $assign, \stdClass $row, bool $ready): void {
        $user = \core_user::get_user($row->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $name = format_string($assign->get_instance()->name, true, ['context' => $assign->get_context(), 'escape' => false]);
        $strings = get_string_manager();
        $text = static fn(string $key): string => $strings->get_string($key, gate::COMPONENT, $name, $user->lang ?: null);
        $message = new \core\message\message();
        $message->component = gate::COMPONENT;
        $message->name = 'hintsready';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text($ready ? 'message:hints' : 'message:nohints');
        $message->fullmessage = $text($ready ? 'message:hints_body' : 'message:nohints_body');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $assign->get_course()->id;
        $message->contexturl = self::url($assign)->out(false);
        $message->contexturlname = $text('hints');
        message_send($message);
    }

    /**
     * Page of a learner.
     *
     * @param \assign $assign Assignment.
     * @return \moodle_url
     */
    public static function url(\assign $assign): \moodle_url {
        return new \moodle_url('/mod/assign/feedback/privateai/hints.php', ['id' => $assign->get_course_module()->id]);
    }
}
