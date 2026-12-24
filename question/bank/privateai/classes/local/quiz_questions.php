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

use mod_quiz\question\bank\qbank_helper;

/**
 * The questions of a quiz as plain text.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_questions {
    /** @var int Longest text of a question or answer, in characters. */
    private const MAX_TEXT = 1500;

    /**
     * Constructor.
     *
     * @param \stdClass[] $questions By question id: id, number, name, type, mark, text, options, right, level and hasmedia.
     * @param int $random Random questions, which are different in each attempt.
     */
    private function __construct(
        /** @var \stdClass[] Questions by id. */
        public readonly array $questions,
        /** @var int Random questions. */
        public readonly int $random,
    ) {
    }

    /**
     * Load the questions of a quiz.
     *
     * @param \context_module $context Quiz.
     * @return self
     */
    public static function load(\context_module $context): self {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, MUST_EXIST);
        $random = 0;
        $number = 0;
        $slots = [];
        foreach (qbank_helper::get_question_structure((int)$cm->instance, $context) as $slot) {
            // Descriptions have the length 0 and no number.
            $number += (int)$slot->length;
            if ($slot->filtercondition) {
                $random++;
            } else if ($slot->length && $slot->qtype !== 'missingtype') {
                $slot->shownnumber = trim((string)$slot->displaynumber) !== '' ? (string)$slot->displaynumber : (string)$number;
                $slots[(int)$slot->questionid] = $slot;
            }
        }
        $records = $slots ? question_load_questions(array_keys($slots)) : [];
        $tags = $slots ? \core_tag_tag::get_items_tags('core_question', 'question', array_keys($slots)) : [];
        $questions = [];
        foreach ($slots as $id => $slot) {
            if (is_array($records) && isset($records[$id])) {
                $names = array_map(static fn($tag): string => $tag->rawname, $tags[$id] ?? []);
                $questions[$id] = self::describe($records[$id], $slot, levels::from_tags($names));
            }
        }
        return new self($questions, $random);
    }

    /**
     * Changes when questions, their versions or their marks change.
     *
     * @return string
     */
    public function hash(): string {
        return sha1(json_encode([$this->random, array_map(
            static fn(\stdClass $question): array => [$question->id, $question->mark],
            array_values($this->questions)
        )]));
    }

    /**
     * A question as plain text.
     *
     * @param \stdClass $record Question with its options.
     * @param \stdClass $slot Place in the quiz.
     * @param string $level Level by tag, or empty.
     * @return \stdClass
     */
    private static function describe(\stdClass $record, \stdClass $slot, string $level): \stdClass {
        [$options, $right] = self::answers($record);
        return (object)[
            'id' => (int)$record->id,
            'number' => $slot->shownnumber,
            'name' => $record->name,
            'type' => $record->qtype,
            'mark' => (float)$slot->maxmark,
            'text' => self::plain($record->questiontext, (int)$record->questiontextformat),
            'options' => $options,
            'right' => $right,
            'level' => $level,
            'hasmedia' => (bool)preg_match('/<(img|video|audio|iframe|object|svg)\b/i', $record->questiontext),
        ];
    }

    /**
     * Answers of a question.
     *
     * @param \stdClass $record Question with its options.
     * @return array[] Texts learners choose from, and right answers. Both are empty for types without a list of answers.
     */
    private static function answers(\stdClass $record): array {
        $options = [];
        $right = [];
        foreach ($record->options->subquestions ?? [] as $pair) {
            $item = self::plain($pair->questiontext, (int)$pair->questiontextformat);
            $options[] = $item === '' ? $pair->answertext : "$item = $pair->answertext";
        }
        // Calculated questions store formulas as answers, which mean nothing to readers.
        $answers = in_array($record->qtype, ['multichoice', 'truefalse', 'shortanswer', 'numerical'], true)
            ? $record->options->answers ?? [] : [];
        foreach ($answers as $answer) {
            $text = self::plain($answer->answer, (int)$answer->answerformat);
            if (in_array($record->qtype, ['multichoice', 'truefalse'], true)) {
                $options[] = $text;
            }
            if ($answer->fraction > 0 && $text !== '' && $text !== '*') {
                $right[] = $text;
            }
        }
        return [$options, $right];
    }

    /**
     * Text without HTML.
     *
     * @param string|null $text Text.
     * @param int $format Format.
     * @return string
     */
    private static function plain(?string $text, int $format): string {
        $text = $format === FORMAT_PLAIN ? (string)$text : html_to_text((string)$text, 0, false);
        return shorten_text(trim($text), self::MAX_TEXT, true);
    }
}
