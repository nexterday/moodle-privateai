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

/**
 * All finished answers to one question of a quiz, sorted into groups.
 *
 * This reads the answers with two queries, however many attempts there are.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_set {
    /** @var string[] Question types with an answer that can be compared. */
    public const TYPES = ['shortanswer', 'essay'];

    /** @var answer_group[] Groups by key, the largest first. */
    public readonly array $groups;

    /** @var int Attempts without an answer. */
    public readonly int $empty;

    /** @var array[] Answers to read one by one. Keys: usageid and reason. */
    public readonly array $apart;

    /**
     * Constructor.
     *
     * @param \qubaid_condition $attempts Attempts to read.
     * @param int $slot Place in the quiz.
     * @param \question_definition $question Question.
     */
    public function __construct(\qubaid_condition $attempts, int $slot, \question_definition $question) {
        $matchcase = !empty($question->usecase);
        $iswritten = $question->get_type_name() === 'essay';
        $data = self::load_data($attempts, $slot, (int)$question->id);
        [$groups, $apart, $empty] = [[], [], 0];
        $rows = (new \question_engine_data_mapper())->load_questions_usages_latest_steps($attempts, [$slot]);
        // The query has no order of its own.
        usort($rows, static fn(\stdClass $a, \stdClass $b): int => (int)$a->questionattemptid <=> (int)$b->questionattemptid);
        foreach ($rows as $row) {
            if ((int)$row->questionid !== (int)$question->id) {
                continue;
            }
            $values = $data[(int)$row->questionattemptid] ?? [];
            $raw = trim((string)($values['answer'] ?? ''));
            $text = $iswritten ? answer_text::plain($raw, (int)($values['answerformat'] ?? FORMAT_HTML)) : $raw;
            $reason = match (true) {
                $text === null => 'formatted',
                ($values['attachments'] ?? '') !== '' => 'files',
                \core_text::strlen($text) > answer_text::MOST_CHARACTERS => 'long',
                default => '',
            };
            if ($reason !== '') {
                $apart[] = ['usageid' => (int)$row->questionusageid, 'reason' => $reason];
                continue;
            }
            if ($text === '') {
                $empty++;
                continue;
            }
            $maxmark = (float)$row->maxmark;
            // The most points belong to the key, in case they differ between attempts.
            $key = $maxmark . '|' . answer_text::key($text, $matchcase);
            $groups[$key] ??= new answer_group($key, $maxmark, $maxmark * (float)$row->minfraction);
            $groups[$key]->add(new answer(
                (int)$row->questionusageid,
                (int)$row->sequencenumber,
                $text,
                \question_state::get($row->state),
                $row->fraction === null ? null : (float)$row->fraction * $maxmark
            ));
        }
        uasort($groups, static fn(answer_group $a, answer_group $b): int
            => [count($b->get_answers()), $a->key] <=> [count($a->get_answers()), $b->key]);
        $this->groups = $groups;
        $this->apart = $apart;
        $this->empty = $empty;
    }

    /**
     * What was last written in every attempt.
     *
     * @param \qubaid_condition $attempts Attempts to read.
     * @param int $slot Place in the quiz.
     * @param int $questionid Question.
     * @return array[] Values by name, by question attempt.
     */
    private static function load_data(\qubaid_condition $attempts, int $slot, int $questionid): array {
        global $DB;
        $records = $DB->get_recordset_sql("SELECT d.id, qa.id AS questionattemptid, d.name, d.value
                  FROM {$attempts->from_question_attempts('qa')}
                  JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
                  JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id
                 WHERE {$attempts->where()} AND qa.slot = :lpaislot AND qa.questionid = :lpaiquestion
                       AND d.name IN ('answer', 'answerformat', 'attachments')
              ORDER BY qa.id, s.sequencenumber", $attempts->from_where_params()
            + ['lpaislot' => $slot, 'lpaiquestion' => $questionid]);
        $data = [];
        foreach ($records as $record) {
            $data[(int)$record->questionattemptid][$record->name] = (string)$record->value;
        }
        $records->close();
        return $data;
    }
}
