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

namespace mod_aisimulator\local;

use mod_aisimulator\event\attempt_released;

/**
 * What an attempt is worth. The assessment is what the AI suggests, for graders. The result is what the learner gets.
 *
 * Both have the keys criteria (list of title, description, points, given, remark and quote), summary and next. The assessment also
 * has incomplete (whether something was too long to be read) and error (why there is no suggestion).
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /** @var int Characters of a remark. */
    public const MAX_REMARK = 2000;

    /**
     * An assessment without any answer.
     *
     * @param array[] $criteria Criteria.
     * @return array
     */
    public static function blank(array $criteria): array {
        return ['criteria' => array_map(static fn(array $criterion): array =>
            $criterion + ['given' => null, 'remark' => '', 'quote' => ''], $criteria),
            'summary' => '', 'next' => '', 'incomplete' => false, 'error' => ''];
    }

    /**
     * Whether every criterion has its points.
     *
     * @param array $result Assessment or result.
     * @return bool
     */
    public static function is_complete(array $result): bool {
        return $result['criteria'] && !in_array(null, array_column($result['criteria'], 'given'), true);
    }

    /**
     * Share of the points.
     *
     * @param array $result Assessment or result.
     * @return float|null Percentage, null when points are missing.
     */
    public static function percent(array $result): ?float {
        return self::is_complete($result)
            ? round(100 * array_sum(array_column($result['criteria'], 'given')) / array_sum(array_column(
                $result['criteria'],
                'points'
            )), 5) : null;
    }

    /**
     * The result a teacher made out of an assessment.
     *
     * @param array $assessment Assessment.
     * @param array $given Points by criterion.
     * @param string[] $remarks Remarks by criterion.
     * @param string $summary Feedback on the whole.
     * @param string $next What to do next.
     * @return array
     */
    public static function reviewed(array $assessment, array $given, array $remarks, string $summary, string $next): array {
        foreach ($assessment['criteria'] as $i => $criterion) {
            $points = $given[$i] ?? null;
            $assessment['criteria'][$i]['given'] = $points === null ? null : min($criterion['points'], max(0, round($points, 2)));
            $assessment['criteria'][$i]['remark'] = text::clean($remarks[$i] ?? '', self::MAX_REMARK);
        }
        return ['criteria' => $assessment['criteria'], 'summary' => text::clean($summary, self::MAX_REMARK),
            'next' => text::clean($next, self::MAX_REMARK)];
    }

    /**
     * Give the learner the result, and the gradebook the grade.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     * @param array $result Result.
     * @param int $graderid Teacher, 0 when nobody has looked at it.
     */
    public static function release(simulation $simulation, \stdClass $attempt, array $result, int $graderid): void {
        $isfirst = $attempt->state !== attempts::RELEASED;
        attempts::update($attempt, [
            'state' => attempts::RELEASED,
            'result' => array_intersect_key($result, ['criteria' => 1, 'summary' => 1, 'next' => 1])
                + ['automatic' => $graderid === 0],
            'finalpercent' => $simulation->is_graded() ? self::percent($result) : null,
            'gradedby' => $graderid,
            'timereleased' => attempts::now(),
        ]);
        if (!$attempt->preview) {
            grades::update($simulation->record, $attempt->userid);
        }
        attempt_released::create_for($attempt, $simulation, $graderid === 0)->trigger();
        if ($isfirst && !$attempt->preview) {
            messenger::released($simulation, $attempt);
        }
    }
}
