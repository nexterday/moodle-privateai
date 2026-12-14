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

namespace local_privateai\store;

/**
 * Reciprocal rank fusion and vector maths shared by the stores.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rrf {
    /** @var int Rank constant from the original RRF paper; dampens the weight of top ranks. */
    public const K = 60;

    /**
     * Fuse ranked id lists.
     *
     * @param int[] ...$rankings Lists of ids, best first.
     * @return array<int, float> Score per id, best first.
     */
    public static function fuse(array ...$rankings): array {
        $scores = [];
        foreach ($rankings as $ranking) {
            foreach (array_values($ranking) as $position => $id) {
                $scores[$id] = ($scores[$id] ?? 0.0) + 1.0 / (self::K + $position + 1);
            }
        }
        arsort($scores);
        return $scores;
    }

    /**
     * Cosine similarity of two vectors.
     *
     * @param float[] $a First vector.
     * @param float[] $b Second vector.
     * @return float Similarity from -1 to 1, 0 for mismatched or empty vectors.
     */
    public static function cosine(array $a, array $b): float {
        $n = count($a);
        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }
        if ($na <= 0.0 || $nb <= 0.0) {
            return 0.0;
        }
        return $dot / (sqrt($na) * sqrt($nb));
    }

    /**
     * Search terms from a question: words of three or more characters, at most eight, longest first.
     *
     * @param string $text Query text.
     * @return string[]
     */
    public static function terms(string $text): array {
        $words = preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_unique(array_filter($words, fn($w) => \core_text::strlen($w) >= 3));
        usort($words, fn($a, $b) => \core_text::strlen($b) <=> \core_text::strlen($a));
        return array_slice($words, 0, 8);
    }
}
