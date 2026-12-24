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

namespace local_privateai\tool;

use local_privateai\local\calculation;
use local_privateai\local\stated_facts;

/**
 * A live tool that calculates. Its result is shown on a card made by code, before the words of the model.
 *
 * A calculation is no source for an answer: under the Grounded-Only Lock an answer still needs course material or data of the user.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface calculation_interface extends tool_interface {
    /**
     * Calculate. Small models pass on wrong numbers, so every number has to be found in the facts.
     *
     * @param array $arguments Arguments from the model (validate them).
     * @param int $userid User id.
     * @param int $courseid Course scope, 0 for all courses.
     * @param stated_facts $facts What the user wrote, the passages that were found, and results of earlier tools.
     * @return calculation
     */
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation;
}
