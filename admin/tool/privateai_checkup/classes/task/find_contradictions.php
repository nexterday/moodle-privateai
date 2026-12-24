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

namespace tool_privateai_checkup\task;

use local_privateai\api;
use local_privateai\server_exception;
use tool_privateai_checkup\local\check\contradictions;
use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Looks for rules that contradict each other, with the Private AI Engine and a model.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_contradictions extends base {
    #[\Override]
    public function get_name(): string {
        return get_string('task:contradictions', checkup::COMPONENT);
    }

    #[\Override]
    protected function work(\stdClass $run, course_scan $scan): void {
        $context = \context_course::instance($run->courseid);
        if (!api::may_run($this, ['component' => checkup::COMPONENT, 'userid' => (int)$run->userid, 'context' => $context])) {
            return;
        }
        try {
            [$found, $cut] = contradictions::run($scan, (int)$run->userid);
        } catch (\moodle_exception $e) {
            // The page says that it did not work. Trying again and again would only keep the model busy.
            mtrace('tool_privateai_checkup: no hints: ' . server_exception::detail_of($e));
            checkup::update($run, ['hintstate' => checkup::FAILED]);
            return;
        }
        checkup::keep($run, [finding::CONTRADICTION], $found);
        checkup::update($run, ['hintscut' => (int)$cut, 'hintstate' => checkup::DONE]);
    }
}
