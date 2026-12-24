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

namespace mod_aisimulator\task;

use local_privateai\api;
use local_privateai\policy_exception;
use local_privateai\server_exception;
use mod_aisimulator\event\attempt_assessed;
use mod_aisimulator\local\assessor;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\results;
use mod_aisimulator\local\simulation;

/**
 * Has an attempt assessed in the background. When that fails for good, a teacher assesses it without a suggestion.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assess_attempt extends \core\task\adhoc_task {
    /** @var int Tries before a teacher has to do it. */
    public const MAX_TRIES = 3;

    /** @var int Wait after an error. */
    private const RETRY_DELAY = 5 * MINSECS;

    /** @var int Wait while AI rests. */
    private const RESTING_DELAY = 15 * MINSECS;

    /**
     * Queue the assessment.
     *
     * @param int $id Attempt.
     * @param int $tries Tries so far.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $id, int $tries = 0, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['id' => $id, 'tries' => $tries]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:assess', 'mod_aisimulator');
    }

    #[\Override]
    public function execute(): void {
        $data = $this->get_custom_data();
        $attempt = attempts::get((int)($data->id ?? 0));
        if (!$attempt || $attempt->state !== attempts::SUBMITTED) {
            return;
        }
        $simulation = simulation::from_instance($attempt->aisimulator);
        if (gate::is_off($simulation)) {
            self::finish($simulation, $attempt, get_string('notice:off', 'mod_aisimulator'));
            return;
        }
        if (!api::may_run($this, ['context' => $simulation->context])) {
            return;
        }
        $tries = (int)($data->tries ?? 0);
        try {
            (new assessor($simulation, $attempt))->run();
        } catch (policy_exception $e) {
            // AI was paused meanwhile, or the learner sits an exam. That does not count as a try.
            self::queue($attempt->id, $tries, self::RESTING_DELAY);
            return;
        } catch (\Throwable $e) {
            mtrace("mod_aisimulator: assessment of attempt {$attempt->id} failed: " . server_exception::detail_of($e));
            if ($tries + 1 < self::MAX_TRIES) {
                self::queue($attempt->id, $tries + 1, self::RETRY_DELAY);
                return;
            }
            self::finish($simulation, $attempt, server_exception::message_for_user($e));
            return;
        }
        self::finish($simulation, $attempt);
    }

    /**
     * Give the assessment to the learner, or leave it to a teacher.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     * @param string $error Why there is no complete suggestion, empty when there is one.
     */
    private static function finish(simulation $simulation, \stdClass $attempt, string $error = ''): void {
        // The model takes its time. Meanwhile a teacher may have graded or deleted the attempt.
        if (attempts::get($attempt->id)?->state !== attempts::SUBMITTED) {
            return;
        }
        attempts::update($attempt, ['state' => attempts::ASSESSED, 'assessment' => ['error' => $error] + $attempt->assessment]);
        attempt_assessed::create_for($attempt, $simulation, true)->trigger();
        // Practice without a grade needs no teacher, and teachers who try a simulation out see what learners would get.
        $isfree = !$simulation->is_graded() || $attempt->preview
            || ($simulation->record->autorelease && results::is_complete($attempt->assessment));
        if ($error === '' && $isfree) {
            results::release($simulation, $attempt, $attempt->assessment, 0);
        }
    }
}
