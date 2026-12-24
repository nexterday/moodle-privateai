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
 * Multiple choice with one right answer. Every wrong answer says why it is wrong.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class multichoice extends base {
    #[\Override]
    public function read(array $raw): ?array {
        $question = self::read_texts($raw) + ['answer' => text::clean($raw['answer'] ?? null), 'wrong' => []];
        foreach (text::rows($raw['wrong'] ?? null) as $wrong) {
            $wrong = ['text' => text::clean($wrong['text'] ?? null), 'why' => text::clean($wrong['why'] ?? null)];
            if ($wrong['text'] !== '') {
                $question['wrong'][] = $wrong;
            }
        }
        return $question['question'] !== '' && $question['answer'] !== '' && $question['wrong'] ? $question : null;
    }

    #[\Override]
    public function answers(array $question): array {
        $answers = [['text' => $question['answer'], 'correct' => true, 'explanation' => $question['explanation']]];
        foreach ($question['wrong'] as $wrong) {
            $answers[] = ['text' => $wrong['text'], 'correct' => false, 'explanation' => $wrong['why']];
        }
        return $answers;
    }

    #[\Override]
    public function form(array $question): array {
        $answers = $this->answers($question);
        return self::combined_feedback() + [
            'single' => 1,
            'shuffleanswers' => 1,
            'answernumbering' => 'abc',
            'showstandardinstruction' => 0,
            'penalty' => 0.3333333,
            'answer' => array_map(static fn(array $answer): array => text::editor($answer['text']), $answers),
            'fraction' => array_map(static fn(array $answer): float => $answer['correct'] ? 1.0 : 0.0, $answers),
            // Why the right answer is right is the general feedback, so it is not said twice.
            'feedback' => array_map(
                static fn(array $answer): array => text::editor($answer['correct'] ? '' : $answer['explanation']),
                $answers
            ),
        ];
    }
}
