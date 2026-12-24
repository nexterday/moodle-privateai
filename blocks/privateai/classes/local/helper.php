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

use local_privateai\api;

/**
 * Has the engine write what helps a teacher.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class helper {
    /** @var string Task for the questions a class found difficult. */
    public const BRIEF = 'brief_class';

    /** @var string Task for discussions. */
    public const SUMMARISE = 'summarize_discussion';

    /** @var string Task for what people wrote in a feedback activity. */
    public const THEMES = 'find_themes';

    /** @var string Task for the questions of a ticket. */
    public const WRITE = 'write_questions';

    /** @var int Characters of an activity that are read for a ticket. */
    private const MATERIAL = 20000;

    /**
     * Suggest what to do about difficult questions.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param array[] $questions See lesson::difficult().
     * @return array[] Keys: question, reason (can be empty), idea and figures (in the idea, but not in the question).
     */
    public static function brief(\context_course $context, int $userid, array $questions): array {
        if (!$questions) {
            throw new \moodle_exception('lesson:nothing', gate::COMPONENT);
        }
        $input = ['questions' => array_map(static fn(array $question): array => [
            'text' => shorten_text($question['text'], 1000),
            'count' => $question['count'],
            'of' => $question['of'],
            'right' => shorten_text($question['right'], 500),
            'wrong' => shorten_text($question['wrong'], 500),
        ], $questions)];
        $found = [];
        foreach (self::rows(self::run(self::BRIEF, $input, $context, $userid)['entries'] ?? null) as $row) {
            $question = $questions[(int)($row['question'] ?? 0) - 1] ?? null;
            $idea = self::text($row['idea'] ?? null);
            if ($question && $idea !== '') {
                $found[] = [
                    'question' => $question['text'],
                    'reason' => self::text($row['reason'] ?? null),
                    'idea' => $idea,
                    'figures' => self::figures($row),
                ];
            }
        }
        return $found ?: throw new \moodle_exception('noanswer', gate::COMPONENT);
    }

    /**
     * Summarise a discussion.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param array $discussion See discussions::read().
     * @return array Keys: points, disagreements and open (each a list with text and links), and figures (not in the posts).
     */
    public static function summarise(\context_course $context, int $userid, array $discussion): array {
        if (count($discussion['posts']) < 2) {
            throw new \moodle_exception('discussion:short', gate::COMPONENT);
        }
        $answer = self::run(self::SUMMARISE, ['title' => $discussion['title'], 'posts' => $discussion['posts']], $context, $userid);
        $summary = [];
        foreach (['points', 'disagreements', 'open'] as $part) {
            $summary[$part] = [];
            foreach (self::rows($answer[$part] ?? null) as $row) {
                $links = [];
                foreach (is_array($row['posts'] ?? null) ? $row['posts'] : [] as $number) {
                    if (is_int($number) && isset($discussion['urls'][$number])) {
                        $links[] = ['number' => $number, 'url' => $discussion['urls'][$number]];
                    }
                }
                $text = self::text($row['text'] ?? null);
                if ($links && $text !== '') {
                    $summary[$part][] = ['text' => $text, 'links' => $links];
                }
            }
        }
        if (!$summary['points']) {
            throw new \moodle_exception('noanswer', gate::COMPONENT);
        }
        return $summary + ['figures' => self::figures($answer)];
    }

    /**
     * Find themes in what people wrote.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param array $opinions See opinions::read().
     * @return array Keys: good and improve (lists with topic, text, figures, count and answers), and rest (other answers).
     */
    public static function find_themes(\context_course $context, int $userid, array $opinions): array {
        $answer = self::run(self::THEMES, [
            'question' => shorten_text($opinions['question'], 500),
            'answers' => array_values($opinions['answers']),
        ], $context, $userid);
        $pick = static fn(mixed $numbers): array => is_array($numbers) ? array_values(array_intersect_key(
            $opinions['answers'],
            array_flip(array_filter($numbers, 'is_int'))
        )) : [];
        $themes = [];
        foreach (['good', 'improve'] as $side) {
            $themes[$side] = [];
            foreach (self::rows($answer[$side] ?? null) as $row) {
                $topic = self::text($row['topic'] ?? null, 100);
                $answers = $pick($row['answers'] ?? null);
                if ($topic !== '' && $answers) {
                    $themes[$side][] = ['topic' => $topic, 'text' => self::text($row['text'] ?? null), 'count' => count($answers),
                        'figures' => self::figures($row), 'answers' => $answers];
                }
            }
        }
        if (!$themes['good'] && !$themes['improve']) {
            throw new \moodle_exception('noanswer', gate::COMPONENT);
        }
        return $themes + ['rest' => $pick($answer['rest'] ?? null)];
    }

    /**
     * Draft the questions of a ticket.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param int $cmid Activity with the material.
     * @param string $topic What to ask about, can be empty.
     * @return array[] Questions in the form of tickets::open().
     */
    public static function draft(\context_course $context, int $userid, int $cmid, string $topic): array {
        $module = \context_module::instance($cmid);
        if ((int)$module->get_course_context()->id !== (int)$context->id) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        $material = trim(implode("\n\n", array_column(api::read_activity($module, $userid), 'text')));
        if ($material === '') {
            throw new \moodle_exception('ticket:nomaterial', gate::COMPONENT);
        }
        $answer = self::run(self::WRITE, [
            'questions' => [['kind' => 'multichoice', 'count' => tickets::QUESTIONS]],
            'levels' => ['understand', 'apply'],
            'sources' => [['label' => $module->get_context_name(false, false, false),
                'text' => \core_text::substr($material, 0, self::MATERIAL)]],
            'topic' => $topic,
            'portion' => 1,
            'before' => [],
        ], $context, $userid);
        $questions = [];
        foreach (self::rows($answer['questions'] ?? null) as $i => $row) {
            $wrong = array_filter(array_map(static fn(array $entry): string => self::text($entry['text'] ?? null, 255), self::rows(
                $row['wrong'] ?? null
            )));
            $right = self::text($row['answer'] ?? null, 255);
            $text = self::text($row['question'] ?? null);
            if ($text === '' || $right === '' || !$wrong) {
                continue;
            }
            $options = array_slice(array_values($wrong), 0, tickets::OPTIONS - 1);
            // The right answer is not always in the same place.
            $place = $i % (count($options) + 1);
            array_splice($options, $place, 0, [$right]);
            $questions[] = ['text' => $text, 'options' => $options, 'right' => $place];
        }
        return array_slice($questions, 0, tickets::QUESTIONS) ?: throw new \moodle_exception('noanswer', gate::COMPONENT);
    }

    /**
     * Run a task, or take the answer from earlier today.
     *
     * @param string $task Task.
     * @param array $input Input without the language.
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @return array
     */
    private static function run(string $task, array $input, \context_course $context, int $userid): array {
        $obstacle = gate::obstacle($context, $userid, $task);
        if ($obstacle['message'] !== '') {
            throw new \moodle_exception('obstacle', gate::COMPONENT, '', $obstacle['message']);
        }
        $input['language'] = (string)(api::get_settings($context)['language'] ?? '');
        $cache = \cache::make(gate::COMPONENT, 'texts');
        $key = sha1($task . json_encode($input));
        // Whoever asks for new questions wants new ones.
        $known = $task === self::WRITE ? false : $cache->get($key);
        if ($known !== false) {
            return $known;
        }
        \core_php_time_limit::raise(600);
        $answer = api::run_task($task, $input, ['component' => gate::COMPONENT, 'userid' => $userid, 'context' => $context]);
        $cache->set($key, $answer);
        return $answer;
    }

    /**
     * Figures the model did not take from what it was given.
     *
     * @param array $answer Part of an answer.
     * @return string
     */
    private static function figures(array $answer): string {
        $figures = is_array($answer['unsupported'] ?? null) ? array_filter($answer['unsupported'], 'is_string') : [];
        return clean_param(implode(', ', $figures), PARAM_TEXT);
    }

    /**
     * The objects of a list from the engine.
     *
     * @param mixed $value Value.
     * @return array[]
     */
    private static function rows(mixed $value): array {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /**
     * A text from the engine.
     *
     * @param mixed $value Value.
     * @param int $most Characters.
     * @return string
     */
    private static function text(mixed $value, int $most = 2000): string {
        return is_string($value) ? trim(\core_text::substr(clean_param($value, PARAM_TEXT), 0, $most)) : '';
    }
}
