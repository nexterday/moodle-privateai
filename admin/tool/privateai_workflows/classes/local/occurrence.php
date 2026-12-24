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

namespace tool_privateai_workflows\local;

/**
 * One time a trigger fired.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class occurrence {
    /**
     * Constructor.
     *
     * @param string $key Names the thing it is about, so that it is handled once.
     * @param int $time When it happened.
     * @param string $label What people recognise it by. Plain text.
     * @param int $objectid Discussion, quiz or course.
     * @param int $cmid Activity, 0 for none.
     * @param int $userid Learner it is about, 0 for none.
     */
    public function __construct(
        /** @var string Key. */
        public readonly string $key,
        /** @var int Time. */
        public readonly int $time,
        /** @var string Label. */
        public readonly string $label,
        /** @var int Object. */
        public readonly int $objectid,
        /** @var int Activity. */
        public readonly int $cmid = 0,
        /** @var int Learner. */
        public readonly int $userid = 0
    ) {
    }
}
