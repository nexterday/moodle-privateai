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

namespace quiz_privateai\local;

/**
 * Answers that are the same.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_group {
    /** @var answer[] Answers. */
    private array $answers = [];

    /**
     * Constructor.
     *
     * @param string $key Key the answers share.
     * @param float $maxmark Most points.
     * @param float $minmark Fewest points.
     */
    public function __construct(
        /** @var string Key the answers share. */
        public readonly string $key,
        /** @var float Most points. */
        public readonly float $maxmark,
        /** @var float Fewest points. */
        public readonly float $minmark,
    ) {
    }

    /**
     * Add an answer.
     *
     * @param answer $answer Answer.
     */
    public function add(answer $answer): void {
        $this->answers[] = $answer;
    }

    /**
     * All answers, or those with certain spellings.
     *
     * @param string[]|null $spellings Identifiers of spellings, null for all.
     * @return answer[]
     */
    public function get_answers(?array $spellings = null): array {
        return $spellings === null ? $this->answers
            : array_values(array_filter($this->answers, static fn(answer $a): bool => in_array(sha1($a->text), $spellings, true)));
    }

    /**
     * Every way the answer was written, the most frequent first.
     *
     * @return array[] Keys: id, text and count.
     */
    public function get_spellings(): array {
        $found = [];
        foreach ($this->answers as $answer) {
            $id = sha1($answer->text);
            $found[$id] ??= ['id' => $id, 'text' => $answer->text, 'count' => 0];
            $found[$id]['count']++;
        }
        usort($found, static fn(array $a, array $b): int => [$b['count'], $a['text']] <=> [$a['count'], $b['text']]);
        return $found;
    }

    /**
     * How many answers have no points from a person yet.
     *
     * @return int
     */
    public function count_open(): int {
        return count(array_filter($this->answers, static fn(answer $answer): bool => !$answer->is_marked()));
    }

    /**
     * Points the answers have now, and how many have them.
     *
     * @return array[] Keys: mark (null for none), ismanual and count.
     */
    public function get_marks(): array {
        $found = [];
        foreach ($this->answers as $answer) {
            $id = var_export($answer->mark, true) . (int)$answer->is_marked();
            $found[$id] ??= ['mark' => $answer->mark, 'ismanual' => $answer->is_marked(), 'count' => 0];
            $found[$id]['count']++;
        }
        return array_values($found);
    }

    /**
     * Changes as soon as an answer joins, leaves or gets points.
     *
     * @return string
     */
    public function get_token(): string {
        $parts = array_map(static fn(answer $answer): string => $answer->usageid . ':' . $answer->steps, $this->answers);
        sort($parts);
        return sha1($this->key . '|' . implode('|', $parts));
    }
}
