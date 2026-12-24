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

namespace mod_aisimulator\output;

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\simulation;

/**
 * What was said and what it is worth, in the form the templates need.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcript {
    /**
     * Turns for the template turn.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass[] $turns Turns.
     * @param bool $canlisten Whether answers can be read aloud.
     * @param string $learner Name of the learner, empty when it is the reader.
     * @return array[]
     */
    public static function turns(simulation $simulation, array $turns, bool $canlisten, string $learner = ''): array {
        return array_map(static function (\stdClass $turn) use ($simulation, $canlisten, $learner): array {
            $islearner = $turn->speaker === attempts::LEARNER;
            return [
                'id' => $turn->id,
                'text' => $turn->turntext,
                'lang' => $simulation->record->language,
                'islearner' => $islearner,
                'speaker' => match (true) {
                    !$islearner && $learner !== '' => get_string('speaker:ai', 'mod_aisimulator'),
                    !$islearner => get_string($simulation->is_logbook() ? 'speaker:coach' : 'speaker:partner', 'mod_aisimulator'),
                    $learner !== '' => $learner,
                    default => get_string('speaker:you', 'mod_aisimulator'),
                },
                'time' => $simulation->is_logbook() && $islearner ? userdate($turn->timecreated) : '',
                'spoken' => (bool)$turn->spoken,
                'canlisten' => $canlisten && !$islearner,
                'hassources' => (bool)$turn->sources,
                'sources' => array_map(self::source(...), $turn->sources),
            ];
        }, $turns);
    }

    /**
     * A source with a full address. A restored course can bring anything, so only pages of this site get a link.
     *
     * @param array $source Source with an address inside of the site.
     * @return array
     */
    public static function source(array $source): array {
        global $CFG;
        $url = (string)$source['url'];
        $islocal = str_starts_with($url, '/') || str_starts_with($url, $CFG->wwwroot . '/');
        return ['url' => $islocal ? (new \moodle_url($url))->out(false) : ''] + $source;
    }

    /**
     * A result for the template result.
     *
     * @param array $result Result.
     * @param bool $isgraded Whether there are points.
     * @return array
     */
    public static function result(array $result, bool $isgraded): array {
        return [
            'criteria' => array_map(static fn(array $criterion): array => [
                'title' => $criterion['title'],
                'remark' => $criterion['remark'],
                'quote' => $criterion['quote'],
                'points' => $isgraded && $criterion['given'] !== null ? get_string('result:points', 'mod_aisimulator', (object)[
                    'given' => format_float($criterion['given'], 2, true, true), 'points' => $criterion['points']]) : '',
            ], $result['criteria']),
            'summary' => $result['summary'],
            'next' => $result['next'],
        ];
    }

    /**
     * A percentage for people.
     *
     * @param float|null $percent Percentage.
     * @return string Empty when there is none.
     */
    public static function percent(?float $percent): string {
        return $percent === null ? '' : get_string('percents', 'moodle', format_float($percent, 1, true, true));
    }
}
