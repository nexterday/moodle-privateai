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
use mod_aisimulator\local\simulation;
use mod_aisimulator\local\speech;

/**
 * An attempt for its learner, going on, waiting for a result, or finished.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     * @param string $obstacle Why AI cannot answer now, empty when it can.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var \stdClass Attempt. */
        private readonly \stdClass $attempt,
        /** @var string Why AI cannot answer now. */
        private readonly string $obstacle,
    ) {
    }

    /**
     * Whether the time for the learner is over.
     *
     * @return bool
     */
    private function is_over(): bool {
        return !$this->attempt->preview && attempts::is_over($this->simulation);
    }

    /**
     * Whether the learner can go on now.
     *
     * @return bool
     */
    public function can_talk(): bool {
        return $this->attempt->state === attempts::OPEN && $this->obstacle === '' && !$this->is_over();
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $settings = $this->simulation->record;
        $isopen = $this->attempt->state === attempts::OPEN;
        $features = $this->can_talk() ? speech::features($this->simulation) : ['record' => false, 'listen' => false];
        $turns = attempts::turns($this->attempt->id);
        $spoken = attempts::count_learner($turns);
        return $this->export_result() + [
            'id' => $this->attempt->id,
            'cmid' => $this->simulation->cm->id,
            'sesskey' => sesskey(),
            'situation' => $settings->situation,
            'goals' => $settings->goals,
            'lang' => $settings->language,
            'islogbook' => $this->simulation->is_logbook(),
            'ispreview' => (bool)$this->attempt->preview,
            'isopen' => $isopen,
            'needsteacher' => $this->simulation->is_graded() && !$settings->autorelease && !$this->attempt->preview,
            'turns' => transcript::turns($this->simulation, $turns, $features['listen']),
            'notice' => match (true) {
                !$isopen => '',
                $this->is_over() => get_string('notice:closed', 'mod_aisimulator'),
                default => $this->obstacle,
            },
            'cantalk' => $this->can_talk(),
            'canrecord' => $features['record'],
            'canlisten' => $features['listen'],
            'maxseconds' => speech::MAX_SECONDS,
            'maxtext' => $this->simulation->max_text(),
            'left' => max(0, $settings->maxturns - $spoken),
            'hasspoken' => $spoken > 0,
            'backurl' => $this->simulation->url()->out(false),
        ];
    }

    /**
     * The result, or what the learner waits for.
     *
     * @return array
     */
    private function export_result(): array {
        $result = $this->attempt->state === attempts::RELEASED ? $this->attempt->result : null;
        // Nobody else looks at what a teacher tries out, so a failure is shown.
        $error = $this->attempt->preview ? (string)($this->attempt->assessment['error'] ?? '') : '';
        return [
            'iswaiting' => !$result && $this->attempt->state !== attempts::OPEN && $error === '',
            'previewerror' => $error,
            'hasresult' => (bool)$result,
            'result' => $result ? transcript::result($result, $this->simulation->is_graded()) : null,
            'percent' => $result ? transcript::percent($this->attempt->finalpercent) : '',
            'bymachine' => !empty($result['automatic']),
        ];
    }
}
