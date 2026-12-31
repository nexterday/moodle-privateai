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

namespace local_privateai;

/**
 * Teacher question generation (Moodle XML) and student quiz mistake coaching.
 *
 * Questions are generated as JSON and turned into Moodle XML by PHP, so the file is always well formed and every
 * text is escaped, whatever the model returns.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_tools {
    /** @var string[] Supported question types. */
    public const TYPES = ['multichoice', 'truefalse', 'shortanswer'];

    /**
     * JSON schema for generated questions.
     *
     * @return array
     */
    public static function schema(): array {
        return ['type' => 'object', 'required' => ['questions'], 'properties' => ['questions' => ['type' => 'array',
            'minItems' => 1, 'items' => ['type' => 'object', 'required' => ['type', 'question', 'options', 'correct'],
            'properties' => [
                'type' => ['type' => 'string', 'enum' => self::TYPES],
                'name' => ['type' => 'string'],
                'question' => ['type' => 'string'],
                'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                'correct' => ['type' => 'integer', 'description' => 'Index of the correct option, from 0'],
                'answer' => ['type' => 'string', 'description' => 'Expected answer for shortanswer, true or false for truefalse'],
                'explanation' => ['type' => 'string'],
            ]]]]];
    }

    /**
     * Validate and normalise one generated question.
     *
     * @param mixed $q Raw question.
     * @param string|null $forcetype Type to force.
     * @return array|null Clean question or null when unusable.
     */
    public static function clean_question(mixed $q, ?string $forcetype = null): ?array {
        if (!is_array($q)) {
            return null;
        }
        $type = $forcetype ?? (in_array($q['type'] ?? '', self::TYPES, true) ? $q['type'] : 'multichoice');
        $string = static fn(mixed $value): string => is_scalar($value) ? trim((string)$value) : '';
        $text = $string($q['question'] ?? '');
        if ($text === '') {
            return null;
        }
        $clean = ['type' => $type, 'name' => $string($q['name'] ?? '') ?: shorten_text($text, 60), 'question' => $text,
            'options' => [], 'correct' => 0, 'answer' => '', 'explanation' => $string($q['explanation'] ?? '')];
        $options = array_map($string, array_values((array)($q['options'] ?? [])));
        // The number counts the options as they were sent, so the text is looked up before empty and double ones go.
        $right = is_numeric($q['correct'] ?? 0) ? $options[(int)($q['correct'] ?? 0)] ?? '' : '';
        if ($type === 'multichoice') {
            $options = array_values(array_unique(array_filter($options, static fn(string $option): bool => $option !== '')));
            if (count($options) < 2 || $right === '') {
                return null;
            }
            $clean['options'] = $options;
            $clean['correct'] = (int)array_search($right, $options, true);
        } else if ($type === 'truefalse') {
            $answer = is_bool($q['answer'] ?? null) ? ($q['answer'] ? 'true' : 'false') : $string($q['answer'] ?? '');
            $answer = \core_text::strtolower($answer !== '' ? $answer : $right);
            // A guess would mark a wrong answer as the right one.
            if (!in_array($answer, ['true', 'yes', '1', 'false', 'no', '0'], true)) {
                return null;
            }
            $clean['answer'] = in_array($answer, ['false', 'no', '0'], true) ? 'false' : 'true';
        } else {
            $answer = $string($q['answer'] ?? '');
            $answer = $answer !== '' ? $answer : $right;
            if ($answer === '') {
                return null;
            }
            $clean['answer'] = $answer;
        }
        return $clean;
    }

    /**
     * Generate questions from course material, as a teacher.
     *
     * @param int $userid Teacher.
     * @param int $courseid Course.
     * @param int $cmid Course module to focus on, or 0.
     * @param string $topic Topic.
     * @param int $count Number of questions.
     * @param string[] $types Question types.
     * @param string $difficulty easy, medium or hard.
     * @return array Clean questions.
     */
    public static function generate(
        int $userid,
        int $courseid,
        int $cmid,
        string $topic,
        int $count,
        array $types,
        string $difficulty
    ): array {
        $types = array_values(array_intersect($types, self::TYPES)) ?: ['multichoice'];
        $count = min(30, max(1, $count));
        $context = \context_course::instance($courseid);
        return local\tracer::run('local_privateai', 'questions', $userid, $context, function (local\tracer $trace) use (
            $userid,
            $context,
            $courseid,
            $cmid,
            $topic,
            $count,
            $types,
            $difficulty
        ): array {
            $trace->span('breakers', fn() => local\policy::require_open($userid, $context));
            $trace->span('access', function () use ($context): void {
                if (!local\context_settings::is_available($context, 'teachertools')) {
                    throw new \moodle_exception('error:featureoff', 'local_privateai');
                }
            });
            $chunks = $trace->span('retrieve', function () use ($topic, $userid, $courseid, $cmid): array {
                $collector = new context_collector(null, backend\factory::for_purpose('embed'));
                $chunks = $collector->collect($topic !== '' ? $topic : 'key concepts', $userid, $courseid, $cmid, 12);
                if (!$chunks) {
                    throw new \moodle_exception('error:nomaterial', 'local_privateai');
                }
                return $chunks;
            });
            $material = '';
            foreach ($chunks as $chunk) {
                $material .= $chunk->sourcelabel . "\n" . $chunk->chunktext . "\n\n";
            }
            $settings = local\context_settings::resolve($context);
            $language = $settings['language'] !== '' ? 'Write in the language with code ' . $settings['language'] . '.'
                : 'Write in the language of the material.';
            $prompt = "Write $count $difficulty exam questions about " . ($topic !== '' ? "\"$topic\"" : 'the material')
                . ' using only the course material below. Allowed types: ' . implode(', ', $types)
                . '. multichoice: 4 options, one correct, "correct" is its index. truefalse: options ["True","False"], '
                . 'answer "true" or "false". shortanswer: a one or two word "answer". Add a one-sentence explanation. '
                . $language . ' ' . study_tools::RULE . "\n\n$material";
            $data = api::complete_structured($prompt, self::schema(), ['component' => 'local_privateai', 'userid' => $userid,
                'context' => $context]);
            $questions = [];
            foreach ((array)($data['questions'] ?? []) as $q) {
                $clean = self::clean_question($q);
                if ($clean && in_array($clean['type'], $types, true)) {
                    $questions[] = $clean;
                }
            }
            if (!$questions) {
                throw new \moodle_exception('error:structured', 'local_privateai');
            }
            return array_slice($questions, 0, $count);
        });
    }

    /**
     * Moodle XML for clean questions.
     *
     * @param array $questions Clean questions.
     * @param string $category Category path, for example "Generated/Week 1".
     * @return string
     */
    public static function to_xml(array $questions, string $category = ''): string {
        $x = new \XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'UTF-8');
        $x->startElement('quiz');
        if ($category !== '') {
            $x->startElement('question');
            $x->writeAttribute('type', 'category');
            $x->startElement('category');
            $x->writeElement('text', '$course$/top/' . trim($category, '/'));
            $x->endElement();
            $x->endElement();
        }
        foreach ($questions as $q) {
            $x->startElement('question');
            $x->writeAttribute('type', $q['type']);
            $x->startElement('name');
            $x->writeElement('text', $q['name']);
            $x->endElement();
            self::text($x, 'questiontext', '<p>' . s($q['question']) . '</p>', 'html');
            self::text($x, 'generalfeedback', $q['explanation'] !== '' ? '<p>' . s($q['explanation']) . '</p>' : '', 'html');
            $x->writeElement('defaultgrade', '1.0000000');
            $x->writeElement('penalty', $q['type'] === 'truefalse' ? '1.0000000' : '0.3333333');
            $x->writeElement('hidden', '0');
            if ($q['type'] === 'multichoice') {
                $x->writeElement('single', 'true');
                $x->writeElement('shuffleanswers', 'true');
                $x->writeElement('answernumbering', 'abc');
                foreach ($q['options'] as $i => $option) {
                    self::answer($x, $i === $q['correct'] ? 100 : 0, $option);
                }
            } else if ($q['type'] === 'truefalse') {
                self::answer($x, $q['answer'] === 'true' ? 100 : 0, 'true', 'moodle_auto_format');
                self::answer($x, $q['answer'] === 'false' ? 100 : 0, 'false', 'moodle_auto_format');
            } else {
                $x->writeElement('usecase', '0');
                // A star stands for any text in Moodle, unless it is escaped.
                self::answer($x, 100, str_replace('*', '\*', $q['answer']), 'moodle_auto_format');
            }
            $x->endElement();
        }
        $x->endElement();
        $x->endDocument();
        return $x->outputMemory();
    }

    /**
     * Write a text element with format.
     *
     * @param \XMLWriter $x Writer.
     * @param string $name Element.
     * @param string $text Text.
     * @param string $format Format.
     */
    private static function text(\XMLWriter $x, string $name, string $text, string $format): void {
        $x->startElement($name);
        $x->writeAttribute('format', $format);
        $x->writeElement('text', $text);
        $x->endElement();
    }

    /**
     * Write an answer element.
     *
     * @param \XMLWriter $x Writer.
     * @param int $fraction Fraction in percent.
     * @param string $text Answer text.
     * @param string $format Format.
     */
    private static function answer(\XMLWriter $x, int $fraction, string $text, string $format = 'html'): void {
        $x->startElement('answer');
        $x->writeAttribute('fraction', (string)$fraction);
        $x->writeAttribute('format', $format);
        $x->writeElement('text', $format === 'html' ? '<p>' . s($text) . '</p>' : $text);
        $x->startElement('feedback');
        $x->writeAttribute('format', 'html');
        $x->writeElement('text', '');
        $x->endElement();
        $x->endElement();
    }

    /**
     * Explain the concepts behind the questions a student missed in a quiz attempt they may review.
     *
     * @param int $attemptid Attempt id.
     * @param int $userid Student.
     * @return array Same keys as assistant::answer().
     */
    public static function explain_attempt(int $attemptid, int $userid): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attemptobj = \mod_quiz\quiz_attempt::create($attemptid);
        if ((int)$attemptobj->get_userid() !== $userid || !$attemptobj->is_finished()) {
            throw new \moodle_exception('error:reviewnotallowed', 'local_privateai');
        }
        $options = $attemptobj->get_display_options(true);
        if ($options->attempt == \question_display_options::HIDDEN || $options->correctness == \question_display_options::HIDDEN) {
            throw new \moodle_exception('error:reviewnotallowed', 'local_privateai');
        }
        $missed = [];
        foreach ($attemptobj->get_slots() as $slot) {
            $qa = $attemptobj->get_question_attempt($slot);
            $fraction = $qa->get_fraction();
            if ($fraction === null || $fraction >= 0.999) {
                continue;
            }
            $line = 'Question ' . $attemptobj->get_question_number($slot) . ': '
                . shorten_text((string)$qa->get_question_summary(), 600);
            $response = $qa->get_response_summary();
            if ($response !== null && $response !== '') {
                $line .= "\nStudent answer: " . shorten_text((string)$response, 300);
            }
            if ($options->rightanswer != \question_display_options::HIDDEN) {
                $right = $qa->get_right_answer_summary();
                if ($right) {
                    $line .= "\nCorrect answer: " . shorten_text((string)$right, 300);
                }
            }
            $missed[] = $line;
            if (count($missed) >= 8) {
                break;
            }
        }
        if (!$missed) {
            return ['answer' => get_string('coach:allcorrect', 'local_privateai'), 'sources' => [], 'messageid' => 0,
                'mode' => 'coach'];
        }
        $question = "Help me understand the questions I missed:\n\n" . implode("\n\n", $missed);
        $result = (new assistant())->answer($question, ['userid' => $userid, 'courseid' => (int)$attemptobj->get_courseid(),
            'cmid' => (int)$attemptobj->get_cmid(), 'mode' => 'coach', 'remember' => false]);
        event\mistakes_explained::create([
            'objectid' => $attemptid,
            'context' => \context_module::instance((int)$attemptobj->get_cmid()),
            'userid' => $userid,
            'other' => ['missed' => count($missed)],
        ])->trigger();
        return $result;
    }
}
