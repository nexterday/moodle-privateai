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

namespace tool_privateai_tune\task;

use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

/**
 * Starts trainings when heavy work may run, and asks the engine how far they are.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class follow_runs extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task:follow', pairs::COMPONENT);
    }

    #[\Override]
    public function execute() {
        runs::follow_all();
    }
}
