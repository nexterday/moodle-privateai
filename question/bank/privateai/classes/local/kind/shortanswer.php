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
 * A question with an answer of a few words.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class shortanswer extends base {
    #[\Override]
    public function read(array $raw): ?array {
        // Moodle has room for 255 characters.
        $question = self::read_texts($raw) + ['answer' => text::clean($raw['answer'] ?? null, 250),
            'alternatives' => text::clean_list($raw['alternatives'] ?? null, 250)];
        return $question['question'] !== '' && $question['answer'] !== '' ? $question : null;
    }

    #[\Override]
    public function answers(array $question): array {
        return array_map(
            static fn(string $answer): array => ['text' => $answer, 'correct' => true, 'explanation' => ''],
            [$question['answer'], ...$question['alternatives']]
        );
    }

    #[\Override]
    public function form(array $question): array {
        // A star stands for any text in Moodle, unless it is escaped.
        $answers = array_map(
            static fn(string $answer): string => str_replace('*', '\*', $answer),
            [$question['answer'], ...$question['alternatives']]
        );
        return [
            'usecase' => 0,
            'penalty' => 0.3333333,
            'answer' => $answers,
            'fraction' => array_fill(0, count($answers), 1.0),
            'feedback' => array_fill(0, count($answers), text::editor('')),
        ];
    }
}
