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
use mod_aisimulator\form\review_form;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\simulation;

/**
 * One attempt for graders.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     * @param review_form|null $form Form for the result, null while the learner works on the attempt.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var \stdClass Attempt. */
        private readonly \stdClass $attempt,
        /** @var review_form|null Form for the result. */
        private readonly ?review_form $form,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $assessment = $this->attempt->assessment ?? [];
        $learner = fullname(\core_user::get_user($this->attempt->userid, '*', MUST_EXIST));
        return [
            'id' => $this->attempt->id,
            'sesskey' => sesskey(),
            'title' => get_string('review:title', 'mod_aisimulator', (object)['learner' => $learner,
                'attempt' => $this->attempt->attempt]),
            'situation' => $this->simulation->record->situation,
            'briefing' => $this->simulation->record->briefing,
            'turns' => transcript::turns($this->simulation, attempts::turns($this->attempt->id), false, $learner),
            'isopen' => $this->attempt->state === attempts::OPEN,
            'isassessing' => $this->attempt->state === attempts::SUBMITTED,
            'isassessed' => $this->attempt->state === attempts::ASSESSED,
            'isreleased' => $this->attempt->state === attempts::RELEASED,
            'incomplete' => !empty($assessment['incomplete']),
            'error' => $assessment['error'] ?? '',
            'form' => $this->form?->render() ?? '',
            'backurl' => (new \moodle_url('/mod/aisimulator/report.php', ['id' => $this->simulation->cm->id]))->out(false),
        ];
    }
}
