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

namespace qbank_privateai\local;

use core_question\local\bank\question_edit_contexts;
use core_question\local\bank\question_version_status;
use qbank_privateai\event\questions_saved;
use qbank_privateai\local\kind\base as kind;

/**
 * Puts checked questions into the question bank, for the current user.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class saver {
    /** @var string Tag of all questions, so that everybody sees where they come from. */
    public const TAG = 'Private AI';

    /** @var int Longest tag, in characters. */
    private const MAX_TAG = 50;

    /**
     * Save questions of a job.
     *
     * @param \stdClass $job Job.
     * @param string[] $chosen Level by number of the question. Those that were saved before are left out.
     * @param int $categoryid Category.
     * @param bool $ready Whether quizzes can use them at once. Otherwise they are drafts.
     * @return int Number of saved questions.
     */
    public static function save(\stdClass $job, array $chosen, int $categoryid, bool $ready): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $category = self::category($job, $categoryid);
        $lock = \core\lock\lock_config::get_lock_factory(gate::COMPONENT)->get_lock('job' . $job->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            // Read again: the same page may be open twice.
            $current = jobs::get($job->id) ?? throw new \moodle_exception('error:gone', gate::COMPONENT);
            $count = 0;
            foreach ($chosen as $number => $level) {
                $question = $current->result['questions'][$number] ?? null;
                if (!$question || !empty($question['questionid'])) {
                    continue;
                }
                $question['level'] = in_array($level, levels::ALL, true) ? $level : $question['level'];
                $question['questionid'] = self::create($question, $category, $ready);
                $current->result['questions'][$number] = $question;
                $count++;
            }
            if ($count) {
                jobs::save_result($current);
                questions_saved::create_from_job($current, ['questions' => $count, 'categoryid' => (int)$category->id])->trigger();
            }
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        return $count;
    }

    /**
     * Categories the current user can save into.
     *
     * @param \context $context Question bank.
     * @return array[] Names by "category,context", grouped by context.
     */
    public static function categories(\context $context): array {
        $contexts = (new question_edit_contexts($context))->having_cap('moodle/question:add');
        return $contexts ? \qbank_managecategories\helper::question_category_options($contexts, false, 0, false, -1, false) : [];
    }

    /**
     * The category to save into, when it belongs to the question bank and the current user may add questions.
     *
     * @param \stdClass $job Job.
     * @param int $id Category.
     * @return \stdClass
     */
    private static function category(\stdClass $job, int $id): \stdClass {
        global $DB;
        $category = $DB->get_record('question_categories', ['id' => $id]);
        $contexts = (new question_edit_contexts(\context::instance_by_id($job->contextid)))->all();
        $ids = array_map(static fn(\context $context): int => (int)$context->id, $contexts);
        // The top category only holds other categories.
        if (!$category || !(int)$category->parent || !in_array((int)$category->contextid, $ids, true)) {
            throw new \moodle_exception('error:category', gate::COMPONENT);
        }
        require_capability('moodle/question:add', \context::instance_by_id((int)$category->contextid));
        return $category;
    }

    /**
     * Create a question with its tags.
     *
     * @param array $question Checked question.
     * @param \stdClass $category Category.
     * @param bool $ready Whether it is ready to use.
     * @return int Question.
     */
    private static function create(array $question, \stdClass $category, bool $ready): int {
        $form = (object)(kind::get($question['type'])->form($question) + [
            'category' => $category->id . ',' . $category->contextid,
            'name' => shorten_text($question['question'], 80),
            'questiontext' => text::editor($question['question']),
            'generalfeedback' => text::editor($question['explanation']),
            'defaultmark' => 1,
            'status' => $ready ? question_version_status::QUESTION_STATUS_READY : question_version_status::QUESTION_STATUS_DRAFT,
        ]);
        $record = (object)['qtype' => $question['type'], 'category' => $category->id];
        $saved = \question_bank::get_qtype($question['type'])->save_question($record, $form);
        if (\core_tag_tag::is_enabled('core_question', 'question')) {
            $tags = [self::TAG, levels::tag($question['level'])];
            if ($question['source'] !== '') {
                $tags[] = \core_text::substr('Source: ' . str_replace(',', ' ', $question['source']), 0, self::MAX_TAG);
            }
            \core_tag_tag::set_item_tags(
                'core_question',
                'question',
                (int)$saved->id,
                \context::instance_by_id((int)$category->contextid),
                $tags
            );
        }
        return (int)$saved->id;
    }
}
