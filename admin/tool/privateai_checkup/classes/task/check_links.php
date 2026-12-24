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

use tool_privateai_checkup\local\check\links;
use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Checks whether links to other servers still work.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_links extends base {
    #[\Override]
    public function get_name(): string {
        return get_string('task:links', checkup::COMPONENT);
    }

    #[\Override]
    protected function work(\stdClass $run, course_scan $scan): void {
        [$found, $checked, $unknown] = links::run_outside($scan);
        checkup::keep($run, finding::LINKS, $found);
        checkup::update($run, ['linkschecked' => $checked, 'linksunknown' => $unknown, 'linkstate' => checkup::DONE]);
    }
}
