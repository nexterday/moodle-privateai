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
 * Things that belong together.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class matching extends base {
    #[\Override]
    public function read(array $raw): ?array {
        $question = self::read_texts($raw) + ['pairs' => []];
        foreach (text::rows($raw['pairs'] ?? null) as $pair) {
            // Moodle has room for 255 characters.
            $pair = ['item' => text::clean($pair['item'] ?? null), 'match' => text::clean($pair['match'] ?? null, 250)];
            if ($pair['item'] !== '' && $pair['match'] !== '') {
                $question['pairs'][] = $pair;
            }
        }
        // Moodle refuses to save fewer.
        return $question['question'] !== '' && count($question['pairs']) >= 3 ? $question : null;
    }

    #[\Override]
    public function answers(array $question): array {
        return array_map(static fn(array $pair): array => [
            'text' => get_string('review:pair', 'qbank_privateai', $pair),
            'correct' => true,
            'explanation' => '',
        ], $question['pairs']);
    }

    #[\Override]
    public function form(array $question): array {
        return self::combined_feedback() + [
            'shuffleanswers' => 1,
            'penalty' => 0.3333333,
            'subquestions' => array_map(static fn(array $pair): array => text::editor($pair['item']), $question['pairs']),
            'subanswers' => array_column($question['pairs'], 'match'),
        ];
    }
}
