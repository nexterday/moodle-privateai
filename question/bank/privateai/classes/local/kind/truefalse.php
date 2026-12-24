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
 * A statement that is true or false.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class truefalse extends base {
    #[\Override]
    public function read(array $raw): ?array {
        $question = self::read_texts($raw) + ['correct' => $raw['correct'] ?? null];
        return $question['question'] !== '' && is_bool($question['correct']) ? $question : null;
    }

    #[\Override]
    public function answers(array $question): array {
        $answers = [];
        foreach (['true' => true, 'false' => false] as $name => $value) {
            $correct = $question['correct'] === $value;
            $answers[] = ['text' => get_string($name, 'qtype_truefalse'), 'correct' => $correct,
                'explanation' => $correct ? '' : $question['explanation']];
        }
        return $answers;
    }

    #[\Override]
    public function form(array $question): array {
        // The explanation is the general feedback, so it is not said twice.
        return [
            'correctanswer' => (int)$question['correct'],
            'feedbacktrue' => text::editor(''),
            'feedbackfalse' => text::editor(''),
            'showstandardinstruction' => 0,
            'penalty' => 1,
        ];
    }
}
