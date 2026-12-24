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

namespace local_aivideo\local;

/**
 * Cuts a transcript into passages for the search. An answer cites the time its passage starts at.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class passages {
    /** @var int Characters in a passage, below the size at which the hub would cut it again. */
    public const LENGTH = 500;

    /** @var int Seconds a passage lasts at most, so the time leads close to what was said. */
    public const DURATION = 60;

    /** @var int A last sentence up to this length is repeated in the next passage, so nothing is torn apart. */
    private const OVERLAP = 100;

    /**
     * The passages of a transcript.
     *
     * @param \stdClass[] $segments Records from captions::records().
     * @return array[] List of id (of the first segment), start (whole seconds, null without times) and text.
     */
    public static function from_segments(array $segments): array {
        $segments = array_values($segments);
        $timed = self::has_times($segments);
        $passages = [];
        $current = [];
        foreach ($segments as $segment) {
            if ($current && !self::fits($current, $segment)) {
                $passages[] = self::passage($current, $timed);
                $last = end($current);
                $repeat = count($current) > 1 && \core_text::strlen($last->segmenttext) <= self::OVERLAP
                    && self::fits([$last], $segment);
                $current = $repeat ? [$last] : [];
            }
            $current[] = $segment;
        }
        return $current ? [...$passages, self::passage($current, $timed)] : [];
    }

    /**
     * Whether the worker said when the sentences start.
     *
     * @param \stdClass[] $segments Records with starttime and endtime.
     * @return bool
     */
    public static function has_times(array $segments): bool {
        foreach ($segments as $segment) {
            if ((float)$segment->starttime > 0 || (float)$segment->endtime > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a sentence still belongs into a passage.
     *
     * @param \stdClass[] $current Sentences of the passage.
     * @param \stdClass $segment Next sentence.
     * @return bool
     */
    private static function fits(array $current, \stdClass $segment): bool {
        $length = \core_text::strlen(self::text([...$current, $segment]));
        return $length <= self::LENGTH && (float)$segment->starttime - (float)$current[0]->starttime < self::DURATION;
    }

    /**
     * A finished passage.
     *
     * @param \stdClass[] $segments Sentences.
     * @param bool $timed Whether the times mean anything.
     * @return array
     */
    private static function passage(array $segments, bool $timed): array {
        return ['id' => (int)$segments[0]->id, 'start' => $timed ? (int)$segments[0]->starttime : null,
            'text' => self::text($segments)];
    }

    /**
     * Sentences as one text.
     *
     * @param \stdClass[] $segments Sentences.
     * @return string
     */
    private static function text(array $segments): string {
        return implode(' ', array_map(static fn(\stdClass $segment): string => trim($segment->segmenttext), $segments));
    }
}
