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

namespace tool_privateai_workflows\local\trigger;

use tool_privateai_workflows\local\occurrence;

/**
 * Something that happens in a course. The preview and the real run ask the same question, so the preview shows what will happen.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface trigger {
    /**
     * What happened in a time span and may be seen by a teacher.
     *
     * @param int $courseid Course.
     * @param array $settings Blanks the teacher filled in.
     * @param int $teacherid Teacher.
     * @param int $from Later than this.
     * @param int $to Up to this.
     * @return occurrence[] The oldest first.
     */
    public function find(int $courseid, array $settings, int $teacherid, int $from, int $to): array;

    /**
     * Whether it is still worth preparing something. A question can have been answered in the meantime.
     *
     * @param \stdClass $item Item.
     * @param array $settings Blanks the teacher filled in.
     * @return bool
     */
    public function still_holds(\stdClass $item, array $settings): bool;

    /**
     * Whether a teacher may see what an item is about.
     *
     * @param \stdClass $item Item.
     * @param int $teacherid Teacher.
     * @return bool
     */
    public function may_see(\stdClass $item, int $teacherid): bool;
}
