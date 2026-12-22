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

namespace local_privateai\task;

use local_privateai\config;
use local_privateai\local\evaluation;
use local_privateai\local\policy;
use local_privateai\node_guard;

/**
 * Asks an AI model the test questions of a course. An administrator asked for it, so it does not wait for Night-Shift.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluation_run extends \core\task\adhoc_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:evaluationrun', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (!config::is_enabled()) {
            // The run stays queued until Private AI is on again.
            policy::defer($this);
            return;
        }
        if (node_guard::enforce_or_requeue($this) && !policy::defer_when_paused($this)) {
            evaluation::run((int)$this->get_custom_data()->runid);
        }
    }
}
