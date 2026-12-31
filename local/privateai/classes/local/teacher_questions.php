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

namespace local_privateai\local;

use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\event;
use local_privateai\task\group_questions;
use local_privateai\task\reindex_item;

/**
 * Questions learners send to their teacher when the assistant could not help, and the answers.
 *
 * An answer goes to the learners who asked. A teacher can also share it: then it is stored without the name of a learner and
 * indexed like other course material, so that the assistant finds it for similar questions. Teachers in separate groups see
 * and answer only the questions of their own groups.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_questions {
    /** @var string Questions. */
    public const TABLE = 'local_privateai_asked';

    /** @var string Answers. */
    public const ANSWERS = 'local_privateai_answers';

    /** @var string Source type of shared answers in the index. */
    public const SOURCE = 'teacheranswer';

    /** @var string Feature that teachers and administrators can switch off. */
    public const FEATURE = 'askteacher';

    /** @var string Capability to read and answer. */
    public const CAPABILITY = 'local/privateai:answerquestions';

    /** @var int Open questions one learner can have in a course. */
    public const MAX_OPEN = 5;

    /** @var int Questions shown and grouped at once. */
    public const MAX_LISTED = 200;

    /** @var int Longest answer in characters. */
    public const MAX_ANSWER = 10000;

    /** @var int Audience: only the learners who asked. Any number above 0 is a group. */
    public const ASKERS = 0;

    /** @var int Audience: everybody in the course. */
    public const COURSE = -1;

    /**
     * Whether a user can send questions to the teachers of a course.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    public static function can_ask(\context_course $context, int $userid): bool {
        return (int)$context->instanceid !== (int)SITEID && context_settings::is_available($context, self::FEATURE)
            && !isguestuser($userid) && has_capability('local/privateai:use', $context, $userid)
            && !has_capability(self::CAPABILITY, $context, $userid);
    }

    /**
     * Send a question to the teachers.
     *
     * @param \context_course $context Course.
     * @param int $userid Learner.
     * @param string $question Question, as the learner confirmed it.
     * @return int Id of the question.
     */
    public static function ask(\context_course $context, int $userid, string $question): int {
        global $DB;
        $question = trim($question);
        if (!self::can_ask($context, $userid)) {
            throw new \moodle_exception('error:featureoff', 'local_privateai');
        }
        if ($question === '') {
            throw new \invalid_parameter_exception('Empty question.');
        }
        if (\core_text::strlen($question) > config::max_question_length()) {
            throw new \moodle_exception('error:toolong', 'local_privateai', '', config::max_question_length());
        }
        $courseid = (int)$context->instanceid;
        $open = $DB->get_records(self::TABLE, ['courseid' => $courseid, 'userid' => $userid, 'status' => 'open']);
        foreach ($open as $row) {
            // Sent twice, for example by a double click.
            if ($row->question === $question) {
                return (int)$row->id;
            }
        }
        if (count($open) >= self::MAX_OPEN) {
            throw new \moodle_exception('error:toomanyasked', 'local_privateai', '', self::MAX_OPEN);
        }
        $teachers = self::teachers($context, $userid);
        if (!$teachers) {
            throw new \moodle_exception('error:noteacher', 'local_privateai');
        }
        $now = time();
        $id = (int)$DB->insert_record(self::TABLE, (object)['courseid' => $courseid, 'userid' => $userid, 'question' => $question,
            'status' => 'open', 'answerid' => 0, 'firstid' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        event\teacher_asked::create(['objectid' => $id, 'context' => $context, 'userid' => $userid])->trigger();
        group_questions::queue($courseid);
        self::tell_teachers($context, $teachers, $id);
        return $id;
    }

    /**
     * Teachers who can answer a learner.
     *
     * @param \context_course $context Course.
     * @param int $learnerid Learner.
     * @return \stdClass[] Users.
     */
    private static function teachers(\context_course $context, int $learnerid): array {
        $teachers = get_enrolled_users($context, self::CAPABILITY, 0, 'u.*', null, 0, 0, true);
        return array_filter($teachers, fn(\stdClass $teacher): bool => self::sees($context, (int)$teacher->id, $learnerid));
    }

    /**
     * Whether a teacher works with a learner. In separate groups, only when they share one.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param int $learnerid Learner.
     * @return bool
     */
    private static function sees(\context_course $context, int $teacherid, int $learnerid): bool {
        $groups = self::groups_of_teacher($context, $teacherid);
        return $groups === null || array_intersect($groups, self::groups_of($context, $learnerid));
    }

    /**
     * Groups of a user in a course.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return int[]
     */
    private static function groups_of(\context_course $context, int $userid): array {
        return array_map('intval', groups_get_user_groups((int)$context->instanceid, $userid)[0] ?? []);
    }

    /**
     * Groups a teacher is limited to.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @return int[]|null Null when the teacher sees everybody.
     */
    private static function groups_of_teacher(\context_course $context, int $userid): ?array {
        $separate = groups_get_course_groupmode(get_course((int)$context->instanceid)) == SEPARATEGROUPS;
        if (!$separate || has_capability('moodle/site:accessallgroups', $context, $userid)) {
            return null;
        }
        // Groups that are only for messages or lists do not count, as in Moodle itself.
        return array_map('intval', array_keys(groups_get_all_groups(
            (int)$context->instanceid,
            $userid,
            0,
            'g.id',
            false,
            true
        )));
    }

    /**
     * Tell teachers that a question waits. Once, and again only after the list was empty, so nobody gets a message for each one.
     *
     * @param \context_course $context Course.
     * @param \stdClass[] $teachers Teachers.
     * @param int $id The new question.
     */
    private static function tell_teachers(\context_course $context, array $teachers, int $id): void {
        foreach ($teachers as $teacher) {
            if (array_diff(array_keys(self::open($context, (int)$teacher->id)), [$id])) {
                continue;
            }
            self::notify($context, $teacher, 'teacherasked', 'notify:teacherasked', '');
        }
    }

    /**
     * Send a message.
     *
     * @param \context_course $context Course.
     * @param \stdClass $user Recipient.
     * @param string $name Message provider.
     * @param string $key String of the subject.
     * @param string $text More text.
     */
    private static function notify(\context_course $context, \stdClass $user, string $name, string $key, string $text): void {
        $manager = get_string_manager();
        $course = \local_privateai\helper::name(get_course((int)$context->instanceid)->fullname, $context);
        $message = new \core\message\message();
        $message->component = 'local_privateai';
        $message->name = $name;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = (int)$context->instanceid;
        $message->subject = $manager->get_string($key, 'local_privateai', $course, $user->lang ?: null);
        $message->fullmessage = trim($message->subject . "\n\n" . $text);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = self::url($context)->out(false);
        $message->contexturlname = $manager->get_string('asked:title', 'local_privateai', null, $user->lang ?: null);
        message_send($message);
    }

    /**
     * Address of the page with questions and answers.
     *
     * @param \context_course $context Course.
     * @param array $params More parameters.
     * @return \moodle_url
     */
    public static function url(\context_course $context, array $params = []): \moodle_url {
        return new \moodle_url('/local/privateai/questions.php', ['courseid' => (int)$context->instanceid] + $params);
    }

    /**
     * Open questions a teacher can answer, similar ones next to each other.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @return \stdClass[] Questions by id.
     */
    public static function open(\context_course $context, int $teacherid): array {
        global $DB;
        $questions = $DB->get_records(
            self::TABLE,
            ['courseid' => (int)$context->instanceid, 'status' => 'open'],
            'timecreated, id',
            '*',
            0,
            self::MAX_LISTED
        );
        $groups = self::groups_of_teacher($context, $teacherid);
        if ($groups === null) {
            return $questions;
        }
        return array_filter($questions, fn(\stdClass $question): bool
            => (bool)array_intersect($groups, self::groups_of($context, (int)$question->userid)));
    }

    /**
     * Put open questions together that were found to be alike.
     *
     * @param \stdClass[] $questions Questions.
     * @return \stdClass[][] Lists of questions, the oldest first.
     */
    public static function together(array $questions): array {
        $lists = [];
        foreach ($questions as $question) {
            $lists[$question->firstid ?: $question->id][] = $question;
        }
        return array_values($lists);
    }

    /**
     * Who a teacher can share an answer with.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @return string[] Names by audience.
     */
    public static function audiences(\context_course $context, int $teacherid): array {
        $own = self::groups_of_teacher($context, $teacherid);
        $options = [self::ASKERS => get_string('asked:askers', 'local_privateai')];
        if ($own === null) {
            $options[self::COURSE] = get_string('asked:course', 'local_privateai');
        }
        foreach (groups_get_all_groups((int)$context->instanceid) as $group) {
            if ($own === null || in_array((int)$group->id, $own, true)) {
                $options[(int)$group->id] = get_string(
                    'asked:group',
                    'local_privateai',
                    format_string($group->name, true, ['context' => $context])
                );
            }
        }
        return $options;
    }

    /**
     * Save a new or changed answer.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param \stdClass $data Fields: answer and audience, and for a shared answer question and timeend.
     * @param int[] $questionids Open questions it answers. Empty for an answer nobody asked for, which needs its own question.
     * @param int $id Answer to change, 0 for a new one.
     * @return int Id of the answer.
     */
    public static function answer(
        \context_course $context,
        int $teacherid,
        \stdClass $data,
        array $questionids,
        int $id = 0
    ): int {
        global $DB;
        require_capability(self::CAPABILITY, $context, $teacherid);
        $audience = (int)$data->audience;
        if (!isset(self::audiences($context, $teacherid)[$audience])) {
            throw new \invalid_parameter_exception('This audience cannot be chosen.');
        }
        $questions = array_intersect_key(self::open($context, $teacherid), array_flip($questionids));
        $old = $id ? self::get_answer($context, $teacherid, $id) : null;
        if (!$old && !$questions && ($questionids || trim((string)($data->question ?? '')) === '')) {
            // Somebody else was faster.
            throw new \moodle_exception('error:alreadyanswered', 'local_privateai');
        }
        $now = time();
        $record = (object)[
            'courseid' => (int)$context->instanceid,
            'groupid' => max(0, $audience),
            // The form leaves it out when the answer is not shared.
            'question' => trim((string)($data->question ?? '')) ?: ($old ?? reset($questions))->question,
            'answer' => trim($data->answer),
            'shared' => $audience === self::ASKERS ? 0 : 1,
            'timeend' => $audience === self::ASKERS ? 0 : (int)($data->timeend ?? 0),
            'usermodified' => $teacherid,
            'timemodified' => $now,
        ];
        $transaction = $DB->start_delegated_transaction();
        if ($old) {
            $record->id = (int)$old->id;
            $DB->update_record(self::ANSWERS, $record);
        } else {
            $record->id = (int)$DB->insert_record(self::ANSWERS, (object)((array)$record + ['timecreated' => $now]));
        }
        foreach ($questions as $question) {
            $DB->update_record(self::TABLE, (object)['id' => $question->id, 'status' => 'answered', 'answerid' => $record->id,
                'timemodified' => $now]);
        }
        $transaction->allow_commit();
        event\teacher_answered::create(['objectid' => $record->id, 'context' => $context, 'userid' => $teacherid,
            'other' => ['questions' => count($questions), 'shared' => $record->shared]])->trigger();
        self::update_index($record);
        foreach ($questions as $question) {
            $learner = \core_user::get_user((int)$question->userid);
            if ($learner && is_enrolled($context, $learner, '', true)) {
                self::notify($context, $learner, 'teacheranswered', 'notify:teacheranswered', html_to_text(
                    answer_html::render($record->answer, $context),
                    0,
                    false
                ));
            }
        }
        return $record->id;
    }

    /**
     * An answer a teacher can change.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param int $id Answer.
     * @return \stdClass
     */
    public static function get_answer(\context_course $context, int $teacherid, int $id): \stdClass {
        global $DB;
        $answer = $DB->get_record(self::ANSWERS, ['id' => $id, 'courseid' => (int)$context->instanceid], '*', MUST_EXIST);
        $audience = $answer->shared ? ((int)$answer->groupid ?: self::COURSE) : self::ASKERS;
        $own = self::groups_of_teacher($context, $teacherid);
        if ($own !== null && (int)$answer->usermodified !== $teacherid && !in_array($audience, $own, true)) {
            throw new \moodle_exception('error:notyouranswer', 'local_privateai');
        }
        $answer->audience = $audience;
        return $answer;
    }

    /**
     * Shared answers a teacher can change, the newest first.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @return \stdClass[]
     */
    public static function shared(\context_course $context, int $teacherid): array {
        global $DB;
        $own = self::groups_of_teacher($context, $teacherid);
        $answers = $DB->get_records(
            self::ANSWERS,
            ['courseid' => (int)$context->instanceid, 'shared' => 1],
            'timemodified DESC, id DESC',
            '*',
            0,
            self::MAX_LISTED
        );
        return $own === null ? $answers : array_filter($answers, static fn(\stdClass $answer): bool
            => (int)$answer->usermodified === $teacherid || in_array((int)$answer->groupid, $own, true));
    }

    /**
     * Withdraw a shared answer. The learners who asked keep it, but nobody else finds it any more.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param int $id Answer.
     */
    public static function withdraw(\context_course $context, int $teacherid, int $id): void {
        global $DB;
        require_capability(self::CAPABILITY, $context, $teacherid);
        $answer = self::get_answer($context, $teacherid, $id);
        if ($DB->record_exists(self::TABLE, ['answerid' => $id])) {
            $DB->update_record(self::ANSWERS, (object)['id' => $id, 'shared' => 0, 'groupid' => 0, 'timeend' => 0,
                'usermodified' => $teacherid, 'timemodified' => time()]);
        } else {
            $DB->delete_records(self::ANSWERS, ['id' => $id]);
        }
        $answer->shared = 0;
        self::update_index($answer);
        event\teacher_answer_withdrawn::create(['objectid' => $id, 'context' => $context, 'userid' => $teacherid])->trigger();
    }

    /**
     * Close open questions without an answer.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param int[] $questionids Questions.
     * @return int How many were closed.
     */
    public static function close(\context_course $context, int $teacherid, array $questionids): int {
        global $DB;
        require_capability(self::CAPABILITY, $context, $teacherid);
        $questions = array_intersect_key(self::open($context, $teacherid), array_flip($questionids));
        foreach ($questions as $question) {
            $DB->update_record(self::TABLE, (object)['id' => $question->id, 'status' => 'closed', 'timemodified' => time()]);
        }
        return count($questions);
    }

    /**
     * Questions of a learner with their answers, the newest first.
     *
     * @param \context_course $context Course.
     * @param int $userid Learner.
     * @return \stdClass[]
     */
    public static function of_learner(\context_course $context, int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            'SELECT q.id, q.question, q.status, q.timecreated, a.answer, a.timemodified AS timeanswered
               FROM {' . self::TABLE . '} q
          LEFT JOIN {' . self::ANSWERS . '} a ON a.id = q.answerid
              WHERE q.courseid = :courseid AND q.userid = :userid
           ORDER BY q.timecreated DESC, q.id DESC',
            ['courseid' => (int)$context->instanceid, 'userid' => $userid],
            0,
            self::MAX_LISTED
        );
    }

    /**
     * Shared answers that count now.
     *
     * @param int $courseid Course.
     * @return \stdClass[] Answers by id.
     */
    public static function current(int $courseid): array {
        global $DB;
        return $DB->get_records_select(
            self::ANSWERS,
            'courseid = :courseid AND shared = 1 AND (timeend = 0 OR timeend > :now)',
            ['courseid' => $courseid, 'now' => time()],
            'timemodified DESC, id DESC'
        );
    }

    /**
     * Shared answers a user may see. Asked at the time of a search, so a withdrawn or outdated answer is gone at once.
     *
     * @param int $courseid Course.
     * @param int $userid User.
     * @return \stdClass[] Answers by id.
     */
    public static function visible(int $courseid, int $userid): array {
        $context = \context_course::instance($courseid);
        $answers = context_settings::is_available($context, self::FEATURE) ? self::current($courseid) : [];
        if (!$answers || has_capability('moodle/site:accessallgroups', $context, $userid)) {
            return $answers;
        }
        $groups = self::groups_of($context, $userid);
        return array_filter($answers, static fn(\stdClass $answer): bool
            => !$answer->groupid || in_array((int)$answer->groupid, $groups, true));
    }

    /**
     * Bring an answer into the index, or take it out.
     *
     * @param \stdClass $answer Answer.
     */
    private static function update_index(\stdClass $answer): void {
        if (!$answer->shared) {
            try {
                db_manager::get_store()->delete_where(['sourcetype' => self::SOURCE, 'sourceid' => (int)$answer->id]);
            } catch (\Throwable $e) {
                debugging('local_privateai: index cleanup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        reindex_item::queue((int)$answer->courseid);
    }

    /**
     * Names of learners that a text mentions.
     *
     * @param string $text Text of the teacher.
     * @param int[] $userids Learners.
     * @return string[] Names as they are in the profile.
     */
    public static function names_in(string $text, array $userids): array {
        global $DB;
        $found = [];
        foreach ($DB->get_records_list('user', 'id', $userids, '', 'id, firstname, lastname') as $user) {
            foreach ([$user->firstname, $user->lastname] as $name) {
                $name = trim((string)$name);
                // Very short names are words in many languages.
                if (
                    \core_text::strlen($name) > 2
                        && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/iu', $text)
                ) {
                    $found[$name] = $name;
                }
            }
        }
        return array_values($found);
    }

    /**
     * Delete questions, and answers nobody needs any more.
     *
     * @param string $select Condition for the questions.
     * @param array $params Its values.
     */
    public static function delete_questions(string $select, array $params): void {
        global $DB;
        $answers = array_filter($DB->get_fieldset_select(self::TABLE, 'DISTINCT answerid', $select, $params));
        $DB->delete_records_select(self::TABLE, $select, $params);
        foreach ($answers as $id) {
            if (!$DB->record_exists(self::TABLE, ['answerid' => $id])) {
                $DB->delete_records(self::ANSWERS, ['id' => $id, 'shared' => 0]);
            }
        }
    }

    /**
     * Take answers whose time has ended out of the index.
     *
     * @return int How many.
     */
    public static function remove_ended(): int {
        global $DB;
        $ended = $DB->get_records_select(self::ANSWERS, 'shared = 1 AND timeend > 0 AND timeend <= ?', [time()], '', 'id');
        $store = db_manager::get_store();
        $gone = 0;
        foreach (array_chunk(array_keys($ended), 500) as $ids) {
            foreach ($store->indexed_sources(self::SOURCE, $ids) as $id) {
                $store->delete_where(['sourcetype' => self::SOURCE, 'sourceid' => (int)$id]);
                $gone++;
            }
        }
        return $gone;
    }
}
