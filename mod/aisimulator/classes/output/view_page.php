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

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\simulation;

/**
 * Start page of a simulation.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class view_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Current user.
     * @param string $obstacle Why AI cannot answer now, empty when it can.
     * @param string $solutionurl Page where the current user can change that, empty when there is none.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var int Current user. */
        private readonly int $userid,
        /** @var string Why AI cannot answer now. */
        private readonly string $obstacle,
        /** @var string Page where the current user can change that. */
        private readonly string $solutionurl = '',
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $settings = $this->simulation->record;
        $isgrader = gate::is_grader($this->simulation, $this->userid);
        $canattempt = has_capability('mod/aisimulator:attempt', $this->simulation->context, $this->userid);
        $all = $canattempt ? attempts::of_user($this->simulation, $this->userid) : [];
        $isopen = (bool)array_filter($all, static fn(\stdClass $attempt): bool => $attempt->state === attempts::OPEN);
        $wait = $canattempt && !$isopen ? attempts::obstacle($this->simulation, $this->userid, $all) : '';
        return [
            'cmid' => $this->simulation->cm->id,
            'sesskey' => sesskey(),
            'situation' => $settings->situation,
            'goals' => $settings->goals,
            'criteria' => array_map(fn(array $criterion): array => ['title' => $criterion['title'],
                'points' => $this->simulation->is_graded() ? $criterion['points'] : 0], $settings->criteria),
            'facts' => $this->facts(),
            'isgrader' => $isgrader,
            'waiting' => $isgrader ? report_page::count_waiting($this->simulation) : 0,
            'reporturl' => (new \moodle_url('/mod/aisimulator/report.php', ['id' => $this->simulation->cm->id]))->out(false),
            // What was begun can be finished and read, also while AI rests.
            'obstacle' => $wait === '' && $canattempt ? $this->obstacle : '',
            'solutionurl' => $this->solutionurl,
            'wait' => $wait,
            'canstart' => $canattempt && $wait === '' && ($isopen || $this->obstacle === ''),
            'startlabel' => get_string(match (true) {
                $isopen => 'attempt:continue',
                $isgrader => 'attempt:try',
                $all !== [] => 'attempt:again',
                default => 'attempt:start',
            }, 'mod_aisimulator'),
            'hasattempts' => (bool)$all,
            'attempts' => array_map(self::row(...), $all),
        ];
    }

    /**
     * An attempt for its learner, who does not need to know who works on the result.
     *
     * @param \stdClass $attempt Attempt.
     * @return array
     */
    private static function row(\stdClass $attempt): array {
        $isreleased = $attempt->state === attempts::RELEASED;
        $state = $attempt->state === attempts::ASSESSED ? attempts::SUBMITTED : $attempt->state;
        return [
            'name' => get_string('attempt:number', 'mod_aisimulator', $attempt->attempt),
            'url' => (new \moodle_url('/mod/aisimulator/attempt.php', ['id' => $attempt->id]))->out(false),
            'time' => userdate($attempt->timecreated),
            'state' => get_string("state:{$state}_learner", 'mod_aisimulator'),
            'percent' => transcript::percent($isreleased ? $attempt->finalpercent : null),
        ];
    }

    /**
     * What learners should know before they begin.
     *
     * @return string[]
     */
    private function facts(): array {
        $settings = $this->simulation->record;
        $c = 'mod_aisimulator';
        $facts = [get_string($this->simulation->is_logbook() ? 'fact:entries' : 'fact:turns', $c, $settings->maxturns)];
        if ($this->simulation->allows_voice()) {
            $facts[] = get_string('fact:voice', $c);
        }
        if ($settings->maxattempts > 0 && !$this->simulation->is_logbook()) {
            $facts[] = get_string('fact:attempts', $c, $settings->maxattempts);
        }
        $facts[] = get_string('fact:ai', $c);
        $facts[] = get_string('fact:readers', $c);
        if ($this->simulation->is_graded()) {
            $facts[] = get_string($settings->autorelease ? 'fact:auto' : 'fact:teacher', $c);
        }
        if ($this->simulation->is_logbook()) {
            $facts[] = get_string('fact:names', $c);
        }
        return $facts;
    }
}
