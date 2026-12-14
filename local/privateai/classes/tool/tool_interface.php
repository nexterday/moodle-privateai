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

/**
 * A live tool the model can call to read current Moodle data.
 *
 * Tools run as the asking user and must apply the same capability checks Moodle applies on the matching page.
 * Return only the data needed to answer; the result is sent to the local model.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface tool_interface {
    /**
     * Function name given to the model (letters, digits and underscores).
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Description that tells the model when to call the tool (English works best with most models).
     *
     * @return string
     */
    public function get_description(): string;

    /**
     * JSON schema of the arguments.
     *
     * @return array
     */
    public function get_parameters(): array;

    /**
     * Whether the user may use the tool in this scope.
     *
     * @param int $userid User id.
     * @param int $courseid Course scope, 0 for all courses.
     * @return bool
     */
    public function is_available(int $userid, int $courseid): bool;

    /**
     * Run the tool.
     *
     * @param array $arguments Arguments from the model (validate them).
     * @param int $userid User id.
     * @param int $courseid Course scope, 0 for all courses.
     * @return array JSON serialisable result.
     */
    public function execute(array $arguments, int $userid, int $courseid): array;
}
