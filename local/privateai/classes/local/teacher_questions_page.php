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

use local_privateai\form\teacher_answer_form;

/**
 * What the page with questions to the teacher shows.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_questions_page {
    /**
     * Data for a learner: own questions, and answers shared with everybody.
     *
     * @param \context_course $context Course.
     * @param int $userid Learner.
     * @return array
     */
    public static function learner(\context_course $context, int $userid): array {
        $questions = [];
        foreach (teacher_questions::of_learner($context, $userid) as $row) {
            $questions[] = [
                'question' => $row->question,
                'time' => userdate((int)$row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
                'answer' => $row->answer === null ? '' : answer_html::render($row->answer, $context),
                'closed' => $row->status === 'closed',
            ];
        }
        $answers = self::answers($context, teacher_questions::visible((int)$context->instanceid, $userid));
        return ['hasquestions' => (bool)$questions, 'questions' => $questions, 'hasanswers' => (bool)$answers,
            'answers' => $answers];
    }

    /**
     * Data for a teacher: open questions, similar ones together, and shared answers.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @return array
     */
    public static function teacher(\context_course $context, int $teacherid): array {
        $open = teacher_questions::open($context, $teacherid);
        $names = self::names($open);
        $lists = [];
        foreach (teacher_questions::together($open) as $rows) {
            $ids = implode(',', array_column($rows, 'id'));
            $lists[] = [
                'ids' => $ids,
                'similar' => count($rows) > 1 ? count($rows) : 0,
                'first' => \local_privateai\helper::shorten($rows[0]->question, 80),
                'questions' => array_map(static fn(\stdClass $row): array => [
                    'name' => $names[(int)$row->userid] ?? '',
                    'question' => $row->question,
                    'time' => userdate((int)$row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
                ], $rows),
                'answerurl' => teacher_questions::url($context, ['questions' => $ids])->out(false),
            ];
        }
        $answers = self::answers($context, teacher_questions::shared($context, $teacherid));
        return [
            'hasopen' => (bool)$lists,
            'open' => $lists,
            'full' => count($open) >= teacher_questions::MAX_LISTED ? teacher_questions::MAX_LISTED : 0,
            'hasanswers' => (bool)$answers,
            'answers' => $answers,
            'actionurl' => teacher_questions::url($context)->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Form to answer questions or to change an answer.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @param int[] $ids Questions.
     * @param int $id Answer to change, 0 for a new one.
     * @return teacher_answer_form|null Null when none of the questions is open any more.
     */
    public static function form(\context_course $context, int $teacherid, array $ids, int $id): ?teacher_answer_form {
        global $DB;
        $data = ['courseid' => (int)$context->instanceid, 'id' => $id, 'questions' => implode(',', $ids)];
        $rows = [];
        if ($id) {
            $answer = teacher_questions::get_answer($context, $teacherid, $id);
            $names = $DB->get_fieldset_select(teacher_questions::TABLE, 'userid', 'answerid = ?', [$id]);
            $data += ['question' => $answer->question, 'answer' => $answer->answer, 'audience' => $answer->audience,
                'timeend' => (int)$answer->timeend];
        } else {
            $rows = array_values(array_intersect_key(teacher_questions::open($context, $teacherid), array_flip($ids)));
            if (!$rows) {
                return null;
            }
            $users = self::names($rows);
            $names = array_keys($users);
            foreach ($rows as $row) {
                $row->name = $users[(int)$row->userid] ?? '';
            }
            $data['question'] = $rows[0]->question;
        }
        $form = new teacher_answer_form(teacher_questions::url($context), [
            'questions' => $rows,
            'audiences' => teacher_questions::audiences($context, $teacherid),
            'names' => array_map('intval', $names),
        ]);
        $form->set_data($data);
        return $form;
    }

    /**
     * Names of the learners who asked.
     *
     * @param \stdClass[] $questions Questions.
     * @return string[] By user id.
     */
    private static function names(array $questions): array {
        global $DB;
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_list('user', 'id', array_unique(array_column($questions, 'userid')), '', 'id, ' . $fields);
        return array_map('fullname', $users);
    }

    /**
     * Shared answers for a template.
     *
     * @param \context_course $context Course.
     * @param \stdClass[] $answers Answers.
     * @return array[]
     */
    private static function answers(\context_course $context, array $answers): array {
        $groups = groups_get_all_groups((int)$context->instanceid);
        $day = get_string('strftimedate', 'core_langconfig');
        return array_values(array_map(static fn(\stdClass $answer): array => [
            'id' => (int)$answer->id,
            'question' => $answer->question,
            'answer' => answer_html::render($answer->answer, $context),
            'group' => isset($groups[$answer->groupid])
                ? format_string($groups[$answer->groupid]->name, true, ['context' => $context]) : '',
            'until' => $answer->timeend ? userdate((int)$answer->timeend, $day) : '',
            'ended' => $answer->timeend && $answer->timeend <= time(),
            'editurl' => teacher_questions::url($context, ['id' => $answer->id])->out(false),
        ], $answers));
    }
}
