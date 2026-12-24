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

namespace qbank_privateai\local\kind;

use qbank_privateai\local\text;

/**
 * A kind of question that can be written.
 *
 * The engine writes and checks the questions. A kind here takes one over and turns it into the form Moodle saves.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /** @var string[] Classes by question type. A new kind is an entry here and a class. */
    private const CLASSES = [
        'multichoice' => multichoice::class,
        'truefalse' => truefalse::class,
        'match' => matching::class,
        'shortanswer' => shortanswer::class,
        'essay' => essay::class,
    ];

    /**
     * Kinds whose question type is switched on.
     *
     * @return self[] By question type.
     */
    public static function all(): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $types = array_filter(array_keys(self::CLASSES), static fn(string $type): bool => \question_bank::qtype_enabled($type));
        return array_combine($types, array_map([self::class, 'get'], $types));
    }

    /**
     * A kind.
     *
     * @param string $type Question type.
     * @return self
     */
    public static function get(string $type): self {
        $class = self::CLASSES[$type] ?? throw new \coding_exception('Unknown kind of question: ' . $type);
        return new $class();
    }

    /**
     * Take over a question from the engine.
     *
     * @param array $raw Question.
     * @return array|null Its texts, with question and explanation. Null when it does not have the form that was agreed.
     */
    abstract public function read(array $raw): ?array;

    /**
     * Answers for the preview.
     *
     * @param array $question Checked question.
     * @return array[] List of text, correct and explanation.
     */
    abstract public function answers(array $question): array;

    /**
     * Fields of Moodle's question form that only this kind has.
     *
     * @param array $question Checked question.
     * @return array
     */
    abstract public function form(array $question): array;

    /**
     * The texts every kind has.
     *
     * @param array $raw Question.
     * @return array Keys question and explanation.
     */
    protected static function read_texts(array $raw): array {
        return ['question' => text::clean($raw['question'] ?? null), 'explanation' => text::clean($raw['explanation'] ?? null)];
    }

    /**
     * Feedback fields that several kinds have and that stay empty.
     *
     * @return array
     */
    protected static function combined_feedback(): array {
        $empty = ['text' => '', 'format' => FORMAT_HTML];
        return ['correctfeedback' => $empty, 'partiallycorrectfeedback' => $empty, 'incorrectfeedback' => $empty];
    }
}
