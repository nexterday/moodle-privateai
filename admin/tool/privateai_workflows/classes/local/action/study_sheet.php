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

namespace tool_privateai_workflows\local\action;

use mod_quiz\question\display_options;
use tool_privateai_workflows\local\messenger;
use tool_privateai_workflows\local\recipe;

/**
 * Writes a study sheet about the questions of a quiz a learner got wrong. The learner reads it after the teacher sent it.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_sheet extends model_action {
    /** @var string Task of the engine. */
    protected const TASK = 'write_sheet';

    /** @var int Questions a sheet is about. */
    private const QUESTIONS = 10;

    #[\Override]
    public function prepare(\stdClass $rule, \stdClass $item): array {
        $topics = self::difficult((int)$item->objectid, (int)$item->userid);
        $passages = $topics ? self::passages($rule, $item, implode("\n", $topics)) : [];
        $empty = ['html' => '', 'evidence' => [], 'unsupported' => [], 'exercise' => false];
        if (!$passages) {
            return $empty + ['missing' => get_string($topics ? 'nomaterial' : 'noquestions', recipe::COMPONENT)];
        }
        $result = self::write($rule, $item, ['topics' => $topics], $passages);
        $points = array_filter((array)($result['points'] ?? []), 'is_array');
        $evidence = array_filter(array_map(
            static fn(array $point): ?array => self::evidence($point['evidence'] ?? null, $passages),
            $points
        ));
        return ['html' => self::html($result, array_column($evidence, 'label', 'url')), 'missing' => '',
            'evidence' => array_values($evidence), 'unsupported' => self::unsupported($result)] + $empty;
    }

    #[\Override]
    public function hold(\stdClass $item): string {
        // The sheet itself tells that the grade is low, and which questions went wrong.
        return parent::hold($item)
            ?: (self::knows_grade($item) ? '' : get_string('error:gradehidden', recipe::COMPONENT));
    }

    /**
     * Whether the learner may see the grade: by the review options of the quiz, and in the gradebook.
     *
     * @param \stdClass $item Item.
     * @return bool
     */
    private static function knows_grade(\stdClass $item): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $quiz = $DB->get_record('quiz', ['id' => $item->objectid]);
        $attempts = $DB->get_records(
            'quiz_attempts',
            ['quiz' => $item->objectid, 'userid' => $item->userid, 'state' => 'finished', 'preview' => 0],
            'attempt DESC',
            '*',
            0,
            1
        );
        if (!$quiz || !$attempts) {
            return false;
        }
        // Some learners and groups have other dates.
        $quiz = quiz_update_effective_access($quiz, (int)$item->userid);
        $options = display_options::make_from_quiz($quiz, quiz_attempt_state($quiz, reset($attempts)));
        if ($options->marks < \question_display_options::MARK_AND_MAX) {
            return false;
        }
        $gradeitem = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id,
            'itemnumber' => 0, 'courseid' => $quiz->course]);
        if (!$gradeitem) {
            return true;
        }
        $grade = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $item->userid]);
        return !($grade ? $grade->is_hidden() : $gradeitem->is_hidden());
    }

    #[\Override]
    public function release(\stdClass $item, string $html): void {
        messenger::sheet($item);
    }

    /**
     * The questions a learner did not solve in the last finished attempt. Only the questions, not what the learner wrote.
     *
     * @param int $quizid Quiz.
     * @param int $userid Learner.
     * @return string[]
     */
    private static function difficult(int $quizid, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $attempts = $DB->get_records(
            'quiz_attempts',
            ['quiz' => $quizid, 'userid' => $userid, 'state' => 'finished', 'preview' => 0],
            'attempt DESC',
            'id, uniqueid',
            0,
            1
        );
        if (!$attempts) {
            return [];
        }
        $usage = \question_engine::load_questions_usage_by_activity(reset($attempts)->uniqueid);
        $topics = [];
        foreach ($usage->get_slots() as $slot) {
            $attempt = $usage->get_question_attempt($slot);
            $fraction = $attempt->get_fraction();
            $text = trim((string)$attempt->get_question_summary());
            // A question without an answer has no grade.
            $difficult = $attempt->get_state()->is_gave_up() || ($fraction !== null && $fraction < 0.5);
            if ($difficult && $attempt->get_max_mark() > 0 && $text !== '') {
                $topics[] = shorten_text($text, 600);
            }
        }
        return array_slice(array_values(array_unique($topics)), 0, self::QUESTIONS);
    }

    /**
     * The sheet as HTML. The teacher can change everything.
     *
     * @param array $result Result of the task.
     * @param string[] $sources Titles by address.
     * @return string
     */
    private static function html(array $result, array $sources): string {
        $c = recipe::COMPONENT;
        $text = static fn(mixed $entry, string $field): string => s(is_array($entry) ? (string)($entry[$field] ?? '') : '');
        $html = \html_writer::tag('h4', get_string('sheet:points', $c)) . \html_writer::alist(array_map(
            static fn(mixed $point): string => $text($point, 'text'),
            array_values((array)($result['points'] ?? []))
        ));
        if (!empty($result['terms'])) {
            $html .= \html_writer::tag('h4', get_string('sheet:terms', $c)) . \html_writer::alist(array_map(
                static fn(mixed $term): string
                    => \html_writer::tag('strong', $text($term, 'term')) . ': ' . $text($term, 'meaning'),
                array_values((array)$result['terms'])
            ));
        }
        if (!empty($result['practice'])) {
            $html .= \html_writer::tag('h4', get_string('sheet:practice', $c))
                . \html_writer::alist(array_map(static fn(mixed $question): string => s((string)$question), $result['practice']));
        }
        unset($sources['']);
        if ($sources) {
            $html .= \html_writer::tag('h4', get_string('sheet:sources', $c)) . \html_writer::alist(array_map(
                static fn(string $url, string $label): string => \html_writer::link($url, s($label)),
                array_keys($sources),
                $sources
            ));
        }
        return $html;
    }
}
