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

/**
 * How the questions of a quiz are spread over the levels of Bloom's taxonomy.
 *
 * Tags of the teacher count. Without a tag the estimate of the last check is used, and shown as an estimate.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class blueprint {
    /** @var int Fewest questions before anything is said about the balance. */
    private const MIN_QUESTIONS = 5;

    /** @var float Share of questions on the two lowest levels from which on that is pointed out. */
    private const MANY = 0.8;

    /** @var array[] Questions and marks by level. The key "none" holds those without a level. */
    public readonly array $rows;

    /** @var string[] Level by question id, empty when it is not known. */
    public readonly array $levels;

    /**
     * Constructor.
     *
     * @param quiz_questions $quiz Questions.
     * @param string[] $estimates Level by question id, from the last check.
     */
    public function __construct(quiz_questions $quiz, array $estimates) {
        $rows = array_fill_keys([...levels::ALL, 'none'], ['questions' => 0, 'marks' => 0.0]);
        $chosen = [];
        foreach ($quiz->questions as $id => $question) {
            $level = $question->level !== '' ? $question->level : $estimates[$id] ?? '';
            $chosen[$id] = $level;
            $rows[$level !== '' ? $level : 'none']['questions']++;
            $rows[$level !== '' ? $level : 'none']['marks'] += $question->mark;
        }
        $this->rows = $rows;
        $this->levels = $chosen;
    }

    /**
     * What stands out.
     *
     * @return string Name of a language string without "hint:", empty when nothing does.
     */
    public function hint(): string {
        $counts = array_map(static fn(array $row): int => $row['questions'], $this->rows);
        unset($counts['none']);
        $known = array_sum($counts);
        if ($known < self::MIN_QUESTIONS) {
            return '';
        }
        if (max($counts) === $known) {
            return 'single';
        }
        return ($counts['remember'] + $counts['understand']) / $known >= self::MANY ? 'low' : '';
    }
}
