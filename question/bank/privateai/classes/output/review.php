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

namespace qbank_privateai\output;

use qbank_privateai\local\jobs;
use qbank_privateai\local\kind\base as kind;
use qbank_privateai\local\levels;
use qbank_privateai\local\messenger;
use qbank_privateai\local\saver;

/**
 * Data for the pages about written questions.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review {
    /**
     * Earlier jobs for the start page.
     *
     * @param \stdClass[] $jobs Jobs.
     * @param \context $context Question bank.
     * @return array Template data.
     */
    public static function export_list(array $jobs, \context $context): array {
        $rows = [];
        foreach ($jobs as $job) {
            $rows[] = [
                'url' => messenger::url($job, $context)->out(false),
                'name' => userdate($job->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'topic' => $job->params['topic'],
                'state' => get_string('state:' . $job->status, 'qbank_privateai'),
                'questions' => count($job->result['questions'] ?? []),
                'isdone' => $job->status === jobs::DONE,
                'isfailed' => $job->status === jobs::FAILED,
            ];
        }
        return ['hasjobs' => (bool)$rows, 'jobs' => $rows];
    }

    /**
     * The questions of a job.
     *
     * @param \stdClass $job Job.
     * @param \context $context Question bank.
     * @param string $category Chosen category, as "category,context".
     * @return array Template data.
     */
    public static function export(\stdClass $job, \context $context, string $category): array {
        $questions = [];
        $open = 0;
        foreach ($job->status === jobs::DONE ? $job->result['questions'] : [] as $number => $question) {
            $questions[] = self::export_question($question, $number);
            $open += empty($question['questionid']) ? 1 : 0;
        }
        $wanted = array_sum($job->params['counts']);
        $written = count($job->result['questions'] ?? []);
        return [
            'actionurl' => (new \moodle_url('/question/bank/privateai/review.php'))->out(false),
            'id' => $job->id,
            'sesskey' => sesskey(),
            'iswaiting' => $job->status === jobs::QUEUED,
            'progress' => get_string('review:progress', 'qbank_privateai', ['written' => $written, 'wanted' => $wanted]),
            'error' => $job->status === jobs::FAILED ? (string)$job->error : '',
            'missing' => $job->status === jobs::DONE && $written < $wanted
                ? get_string('review:missing', 'qbank_privateai', ['written' => $written, 'wanted' => $wanted]) : '',
            'incomplete' => !empty($job->result['incomplete']),
            'empty' => implode(', ', $job->result['empty'] ?? []),
            'questions' => $questions,
            'canpick' => $open > 0,
            'categories' => $open ? self::export_categories($context, $category) : [],
        ];
    }

    /**
     * A question.
     *
     * @param array $question Checked question.
     * @param int $number Its place in the job, starting at 0.
     * @return array Template data.
     */
    private static function export_question(array $question, int $number): array {
        $options = [];
        foreach (levels::names() as $level => $name) {
            $options[] = ['value' => $level, 'name' => $name, 'selected' => $level === $question['level']];
        }
        return [
            'index' => $number,
            'number' => $number + 1,
            'type' => get_string('pluginname', 'qtype_' . $question['type']),
            'question' => $question['question'],
            'answers' => kind::get($question['type'])->answers($question),
            // In multiple choice questions this is said next to the right answer.
            'explanation' => $question['type'] === 'multichoice' ? '' : $question['explanation'],
            'source' => $question['source'],
            'levels' => $options,
            'level' => levels::names()[$question['level']],
            'issaved' => !empty($question['questionid']),
        ];
    }

    /**
     * Categories to save into.
     *
     * @param \context $context Question bank.
     * @param string $chosen Chosen category.
     * @return array[] List of name and options.
     */
    private static function export_categories(\context $context, string $chosen): array {
        $groups = [];
        foreach (saver::categories($context) as $name => $categories) {
            $options = [];
            foreach ($categories as $value => $label) {
                // Moodle indents the names of categories with non-breaking spaces and has escaped them already.
                $options[] = ['value' => $value, 'name' => html_entity_decode((string)$label, ENT_QUOTES, 'UTF-8'),
                    'selected' => (string)$value === $chosen];
            }
            $groups[] = ['name' => html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8'), 'options' => $options];
        }
        return $groups;
    }
}
