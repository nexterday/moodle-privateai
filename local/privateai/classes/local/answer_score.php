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

namespace local_privateai\local;

/**
 * Scores an answer against the course material it was written from, without asking another model.
 *
 * Grounded: the share of sentences whose longer words mostly appear in the material.
 * Citations: the share of citations such as [1] that exist and point to a passage that fits their sentence. When the
 * question names the activity that holds the answer, at least one citation has to point there.
 *
 * Words are compared by their beginning, so inflected forms match. Paraphrases score lower than quotes, and an answer in
 * another language than the material scores low. The scores are made for comparing models on the same questions.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_score {
    /** @var float Share of the words of a sentence that has to appear in the material. */
    private const GROUNDED = 0.5;

    /** @var float Share of the words of a sentence that has to appear in a cited passage. */
    private const CITED = 0.3;

    /** @var int Sentences with fewer longer words, such as greetings, are not judged. */
    private const MIN_WORDS = 3;

    /** @var string One citation, also of several passages. */
    private const CITATION = '/\[(\d{1,3}(?:\s*[,\-–]\s*\d{1,3})*)\]/u';

    /** @var int Most sources that a range such as [2-5] can name. */
    private const LONGEST_RANGE = 20;

    /**
     * Score an answer.
     *
     * @param string $answer Answer in Markdown.
     * @param \stdClass[] $chunks Passages the model received, numbered from 1 in this order.
     * @param int $cmid Activity the answer has to cite, 0 for any.
     * @return array Keys grounded and citations, percentages.
     */
    public static function score(string $answer, array $chunks, int $cmid = 0): array {
        $chunks = array_values($chunks);
        $passages = array_map(fn(\stdClass $chunk): array => self::words($chunk->sourcelabel . ' ' . $chunk->chunktext), $chunks);
        $sentences = self::sentences($answer);
        return [
            'grounded' => self::grounded($sentences, $passages ? array_replace(...$passages) : []),
            'citations' => self::citations($sentences, $passages, array_map(fn($chunk): int => (int)$chunk->cmid, $chunks), $cmid),
        ];
    }

    /**
     * Share of the sentences that the material supports.
     *
     * @param string[] $sentences Sentences.
     * @param array $material Words of all passages.
     * @return int Percentage.
     */
    private static function grounded(array $sentences, array $material): int {
        $judged = [];
        foreach ($sentences as $sentence) {
            $words = self::words($sentence);
            if (count($words) >= self::MIN_WORDS) {
                $judged[] = self::overlap($words, $material) >= self::GROUNDED;
            }
        }
        if (!$judged) {
            // A very short answer is judged as a whole.
            $words = self::words(implode(' ', $sentences));
            $judged = $words ? [self::overlap($words, $material) >= self::GROUNDED] : [false];
        }
        return self::percent(count(array_filter($judged)), count($judged));
    }

    /**
     * Share of the citations that are right.
     *
     * @param string[] $sentences Sentences.
     * @param array[] $passages Words of each passage.
     * @param int[] $cmids Activity of each passage.
     * @param int $cmid Activity that has to be cited, 0 for any.
     * @return int Percentage.
     */
    private static function citations(array $sentences, array $passages, array $cmids, int $cmid): int {
        $total = 0;
        $right = 0;
        $expected = $cmid === 0;
        foreach ($sentences as $sentence) {
            $words = self::words($sentence);
            foreach (self::cited($sentence) as $number) {
                $total++;
                $passage = $passages[$number - 1] ?? null;
                if ($passage === null || self::overlap($words, $passage) < self::CITED) {
                    continue;
                }
                $right++;
                $expected = $expected || $cmids[$number - 1] === $cmid;
            }
        }
        return $expected ? self::percent($right, $total) : 0;
    }

    /**
     * Numbers cited in a sentence, such as [1], [1, 3] or [2-5].
     *
     * @param string $sentence Sentence.
     * @return int[]
     */
    public static function cited(string $sentence): array {
        preg_match_all(self::CITATION, $sentence, $matches);
        $numbers = [];
        foreach ($matches[1] as $list) {
            foreach (explode(',', $list) as $part) {
                $ends = array_map('intval', preg_split('/[\-–]/u', $part));
                $last = end($ends);
                // Small models write a range. Anything longer than a list of sources is something else, such as years.
                $isrange = count($ends) === 2 && $ends[0] > 0 && $last > $ends[0] && $last - $ends[0] < self::LONGEST_RANGE;
                $numbers = array_merge($numbers, $isrange ? range($ends[0], $last) : (count($ends) === 1 ? $ends : []));
            }
        }
        return array_values(array_unique($numbers));
    }

    /**
     * Sentences of an answer. A citation behind the full stop belongs to the sentence before it.
     *
     * @param string $answer Answer.
     * @return string[]
     */
    private static function sentences(string $answer): array {
        $answer = preg_replace('/([.!?。！？])((?:\s*\[\d[\d\s,\-–]*\])+)/u', '$2$1', $answer) ?? $answer;
        return preg_split('/(?<=[.!?。！？])\s+|\R+/u', trim($answer), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Beginnings of the longer words and the numbers of a text, without citations.
     *
     * @param string $text Text.
     * @return array Word beginnings as keys.
     */
    private static function words(string $text): array {
        $text = \core_text::strtolower(preg_replace(self::CITATION, ' ', $text) ?? $text);
        preg_match_all('/\p{N}+|[\p{L}\p{M}]{4,}/u', $text, $matches);
        // The prefix keeps numbers from becoming integer keys, which would be renumbered when lists are merged.
        return array_fill_keys(array_map(fn(string $word): string => '_' . \core_text::substr($word, 0, 6), $matches[0]), true);
    }

    /**
     * Share of words that appear in a passage.
     *
     * @param array $words Words.
     * @param array $passage Words of the passage.
     * @return float
     */
    private static function overlap(array $words, array $passage): float {
        return $words ? count(array_intersect_key($words, $passage)) / count($words) : 0.0;
    }

    /**
     * Percentage.
     *
     * @param int $part Part.
     * @param int $total Total.
     * @return int
     */
    private static function percent(int $part, int $total): int {
        return $total ? (int)round(100 * $part / $total) : 0;
    }
}
