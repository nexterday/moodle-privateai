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

/**
 * Report that shows the same answers together, so the teacher marks each only once.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_attempt;
use quiz_privateai\local\answer_group;
use quiz_privateai\local\answer_set;
use quiz_privateai\local\marker;

/**
 * Marks the same answers together. No AI takes part.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_privateai_report extends \mod_quiz\local\reports\report_base {
    /** @var int Groups on a page. */
    private const PER_PAGE = 20;

    /** @var int Most answers to read one by one that are linked. */
    private const MOST_LINKS = 100;

    /** @var context_module Context. */
    private context_module $context;

    /** @var stdClass Quiz. */
    private stdClass $quiz;

    /** @var stdClass|cm_info Course module. */
    private stdClass|cm_info $cm;

    /** @var stdClass Course. */
    private stdClass $course;

    /** @var int Group of learners, 0 for all, or NO_GROUPS_ALLOWED. */
    private int $group;

    #[\Override]
    public function display($quiz, $cm, $course) {
        [$this->quiz, $this->cm, $this->course] = [$quiz, $cm, $course];
        $this->context = context_module::instance($cm->id);
        require_capability('mod/quiz:grade', $this->context);
        $this->group = (int)$this->get_current_group($cm, $course, $this->context);
        $slot = optional_param('slot', 0, PARAM_INT);
        $questionid = optional_param('qid', 0, PARAM_INT);
        $showall = optional_param('all', false, PARAM_BOOL);
        $page = max(0, optional_param('page', 0, PARAM_INT));

        $question = $slot && $this->group !== self::NO_GROUPS_ALLOWED ? $this->find_question($slot, $questionid) : null;
        if (!$question) {
            $this->show_questions();
            return true;
        }
        $set = new answer_set($this->get_attempts(), $slot, $question);
        if (optional_param('save', false, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
            $params = ['slot' => $slot, 'qid' => $questionid, 'all' => (int)$showall, 'page' => $page];
            $this->save($set, $slot, $this->get_url($params));
        }
        $this->show_groups($set, $slot, $question, $showall, $page);
        return true;
    }

    /**
     * Address of the report.
     *
     * @param array $params More parameters.
     * @return moodle_url
     */
    private function get_url(array $params = []): moodle_url {
        return new moodle_url('/mod/quiz/report.php', ['id' => $this->cm->id, 'mode' => 'privateai'] + $params);
    }

    /**
     * Finished attempts of the learners the teacher may see, as in the manual grading of the quiz.
     *
     * @return qubaid_join
     */
    private function get_attempts(): qubaid_join {
        $join = '';
        $params = ['lpaiquiz' => $this->quiz->id, 'lpaistate' => quiz_attempt::FINISHED];
        if ($this->group) {
            [$users, $userparams] = get_enrolled_sql(
                $this->context,
                ['mod/quiz:reviewmyattempts', 'mod/quiz:attempt'],
                $this->group
            );
            $join = "JOIN ($users) enr ON enr.id = quiza.userid";
            $params += $userparams;
        }
        return new qubaid_join(
            "{quiz_attempts} quiza $join",
            'quiza.uniqueid',
            'quiza.quiz = :lpaiquiz AND quiza.preview = 0 AND quiza.state = :lpaistate',
            $params
        );
    }

    /**
     * Questions with answers that can be compared, and how many answers each has.
     *
     * @return stdClass[]
     */
    private function get_questions(): array {
        global $DB;
        $slots = array_filter(
            quiz_report_get_significant_questions($this->quiz),
            static fn(stdClass $question): bool => in_array($question->qtype, [...answer_set::TYPES, 'random'], true)
        );
        if (!$slots) {
            return [];
        }
        $counts = (new question_engine_data_mapper())->load_questions_usages_question_state_summary(
            $this->get_attempts(),
            array_keys($slots)
        );
        if (!$counts) {
            return [];
        }
        // A random question has its own type for each question it drew.
        $types = $DB->get_records_list('question', 'id', array_unique(array_column($counts, 'questionid')), '', 'id, qtype');
        $found = [];
        foreach ($counts as $count) {
            if ($count->all && in_array($types[$count->questionid]->qtype ?? '', answer_set::TYPES, true)) {
                $count->number = $slots[$count->slot]->displaynumber ?? $slots[$count->slot]->number;
                $count->qtype = $types[$count->questionid]->qtype;
                $found[] = $count;
            }
        }
        return $found;
    }

    /**
     * Question of a place in the quiz, when somebody answered it.
     *
     * @param int $slot Place.
     * @param int $questionid Question.
     * @return question_definition|null
     */
    private function find_question(int $slot, int $questionid): ?question_definition {
        foreach ($this->get_questions() as $count) {
            if ((int)$count->slot === $slot && (int)$count->questionid === $questionid) {
                return question_bank::load_question($questionid);
            }
        }
        return null;
    }

    /**
     * Start of the page.
     */
    private function print_top(): void {
        $this->print_header_and_tabs($this->cm, $this->course, $this->quiz, 'privateai');
        if (method_exists($this, 'print_action_bar')) {
            // Newer versions of Moodle leave the choice of report and group to the report itself.
            $this->print_action_bar('privateai', null, $this->cm, $this->get_url());
        } else {
            groups_print_activity_menu($this->cm, $this->get_url());
        }
    }

    /**
     * Show the questions of the quiz.
     */
    private function show_questions(): void {
        global $OUTPUT;
        $this->print_top();
        if ($this->group === self::NO_GROUPS_ALLOWED) {
            echo $OUTPUT->notification(get_string('notingroup'));
            return;
        }
        $rows = [];
        foreach ($this->get_questions() as $count) {
            $rows[] = [
                'number' => $count->number,
                'name' => format_string($count->name),
                'type' => get_string('pluginname', 'qtype_' . $count->qtype),
                'open' => (int)$count->needsgrading,
                'auto' => (int)$count->autograded,
                'done' => (int)$count->manuallygraded,
                'url' => $this->get_url(['slot' => $count->slot, 'qid' => $count->questionid,
                    'all' => (int)($count->qtype === 'shortanswer')])->out(false),
            ];
        }
        echo $OUTPUT->render_from_template('quiz_privateai/questions', ['questions' => $rows, 'hasquestions' => (bool)$rows]);
    }

    /**
     * Give points to a group.
     *
     * @param answer_set $set Answers.
     * @param int $slot Place in the quiz.
     * @param moodle_url $url Page to go back to.
     */
    private function save(answer_set $set, int $slot, moodle_url $url): void {
        $token = required_param('token', PARAM_ALPHANUM);
        $spellings = optional_param_array('spellings', [], PARAM_ALPHANUM);
        $changemarked = optional_param('changemarked', false, PARAM_BOOL);
        $mark = unformat_float(required_param('mark', PARAM_RAW_TRIMMED), true);
        $comment = trim(fix_utf8(optional_param('comment', '', PARAM_RAW)));
        $groups = array_filter($set->groups, static fn(answer_group $group): bool => $group->get_token() === $token);
        $group = reset($groups);
        $error = match (true) {
            !$group => get_string('error:changed', 'quiz_privateai'),
            !is_float($mark) || $mark < $group->minmark || $mark > $group->maxmark => get_string('error:mark', 'quiz_privateai', [
                'min' => format_float($group->minmark, -1), 'max' => format_float($group->maxmark, -1)]),
            !$spellings => get_string('error:nothing', 'quiz_privateai'),
            default => '',
        };
        if ($error !== '') {
            redirect($url, $error, null, \core\output\notification::NOTIFY_ERROR);
        }
        $answers = array_filter(
            $group->get_answers($spellings),
            static fn(\quiz_privateai\local\answer $answer): bool => $changemarked || !$answer->is_marked()
        );
        $done = (new marker($this->quiz, $this->cm, $this->course, $slot))->mark($answers, $mark, $comment);
        redirect($url, get_string('saved', 'quiz_privateai', ['count' => $done, 'mark' => format_float($mark, -1)]), null, $done
            ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING);
    }

    /**
     * Show the groups of a question.
     *
     * @param answer_set $set Answers.
     * @param int $slot Place in the quiz.
     * @param question_definition $question Question.
     * @param bool $showall Whether to show groups that are marked already.
     * @param int $page Page.
     */
    private function show_groups(answer_set $set, int $slot, question_definition $question, bool $showall, int $page): void {
        global $OUTPUT;
        $params = ['slot' => $slot, 'qid' => $question->id];
        $needs = static fn(answer_group $group): bool => (bool)array_filter(
            $group->get_answers(),
            static fn(\quiz_privateai\local\answer $answer): bool => $answer->state->get_summary_state(true) === 'needsgrading'
        );
        $groups = $showall ? $set->groups : array_filter($set->groups, $needs);
        $page = min($page, (int)floor(max(0, count($groups) - 1) / self::PER_PAGE));
        $url = $this->get_url($params + ['all' => (int)$showall]);
        $shown = array_slice(array_values($groups), $page * self::PER_PAGE, self::PER_PAGE);
        $data = $this->describe_question($question, $slot) + [
            'groups' => array_map($this->describe_group(...), $shown, array_keys($shown)),
            'hasgroups' => (bool)$groups,
            'action' => $url->out(false, ['page' => $page]),
            'sesskey' => sesskey(),
            'empty' => $set->empty,
            'apart' => $this->describe_apart($set, $slot),
            'hasapart' => (bool)$set->apart,
            'countapart' => count($set->apart),
            'moreapart' => count($set->apart) > self::MOST_LINKS,
            'backurl' => $this->get_url()->out(false),
            'switchurl' => $this->get_url($params + ['all' => (int)!$showall])->out(false),
            'showall' => $showall,
            'gradingurl' => (new moodle_url('/mod/quiz/report.php', ['id' => $this->cm->id, 'mode' => 'grading', 'slot' => $slot,
                'qid' => $question->id, 'grade' => 'needsgrading']))->out(false),
        ];
        $this->print_top();
        $paging = $OUTPUT->paging_bar(count($groups), $page, self::PER_PAGE, $url);
        echo $OUTPUT->render_from_template('quiz_privateai/groups', $data + ['paging' => $paging]);
    }

    /**
     * Text of a question and what a right answer looks like.
     *
     * @param question_definition $question Question.
     * @param int $slot Place in the quiz.
     * @return array
     */
    private function describe_question(question_definition $question, int $slot): array {
        global $DB;
        $attempts = $this->get_attempts();
        $usageids = $DB->get_fieldset_sql("SELECT qa.questionusageid
              FROM {$attempts->from_question_attempts('qa')}
             WHERE {$attempts->where()} AND qa.slot = :lpaislot AND qa.questionid = :lpaiquestion
          ORDER BY qa.id", $attempts->from_where_params() + ['lpaislot' => $slot, 'lpaiquestion' => $question->id]);
        $attempt = question_engine::load_questions_usage_by_activity(reset($usageids))->get_question_attempt($slot);
        $used = $attempt->get_question();
        $right = [];
        foreach ($used->get_type_name() === 'shortanswer' ? $used->answers : [] as $answer) {
            if ($answer->fraction > 0) {
                $right[] = ['text' => $answer->answer, 'percent' => format_float($answer->fraction * 100, 0)];
            }
        }
        $notes = (string)($used->graderinfo ?? '');
        return [
            'name' => format_string($question->name),
            'questiontext' => $used->format_questiontext($attempt),
            'right' => $right,
            'hasright' => (bool)$right,
            'usecase' => !empty($used->usecase),
            'notes' => $notes === '' ? '' : $used->format_text(
                $notes,
                $used->graderinfoformat,
                $attempt,
                'qtype_essay',
                'graderinfo',
                $used->id
            ),
        ];
    }

    /**
     * A group for the page.
     *
     * @param answer_group $group Group.
     * @param int $number Its place on the page.
     * @return array
     */
    private function describe_group(answer_group $group, int $number): array {
        $spellings = $group->get_spellings();
        $count = count($group->get_answers());
        $marked = $count - $group->count_open();
        $marks = array_map(static fn(array $mark): string => get_string(
            match (true) {
                $mark['mark'] === null => 'state:open',
                $mark['ismanual'] => 'state:manual',
                default => 'state:auto',
            },
            'quiz_privateai',
            ['count' => $mark['count'], 'mark' => $mark['mark'] === null ? '' : format_float($mark['mark'], 2, true, true)]
        ), $group->get_marks());
        return [
            'id' => 'lpai-group-' . $number,
            'text' => $spellings[0]['text'],
            'issingle' => $count === 1,
            'count' => $count,
            'spellings' => $spellings,
            'differs' => count($spellings) > 1,
            'marks' => $marks,
            'marked' => $marked,
            'allmarked' => $marked === $count,
            'token' => $group->get_token(),
            'maxmark' => format_float($group->maxmark, 2, true, true),
        ];
    }

    /**
     * Answers to read one by one, as links to the page of the quiz that marks one answer.
     *
     * @param answer_set $set Answers.
     * @param int $slot Place in the quiz.
     * @return array[]
     */
    private function describe_apart(answer_set $set, int $slot): array {
        global $DB;
        $apart = array_slice($set->apart, 0, self::MOST_LINKS);
        if (!$apart) {
            return [];
        }
        $ids = $DB->get_records_list('quiz_attempts', 'uniqueid', array_column($apart, 'usageid'), '', 'uniqueid, id');
        return array_map(static fn(array $answer, int $i): array => [
            'number' => $i + 1,
            'reason' => get_string('apart:' . $answer['reason'], 'quiz_privateai'),
            'url' => (new moodle_url('/mod/quiz/comment.php', [
                'attempt' => $ids[$answer['usageid']]->id,
                'slot' => $slot,
            ]))->out(false),
        ], $apart, array_keys($apart));
    }
}
