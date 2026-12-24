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

namespace tool_privateai_workflows\local\action;

/**
 * What a recipe does when its trigger fired.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface action {
    /**
     * Why it cannot work right now.
     *
     * @param \context_course $context Course.
     * @return array Keys message (empty when it can) and url (page where the user can change that, or null).
     */
    public function obstacle(\context_course $context): array;

    /**
     * Prepare it. Nothing reaches a learner here.
     *
     * @param \stdClass $rule Rule.
     * @param \stdClass $item Item.
     * @return array What to keep, see each action.
     */
    public function prepare(\stdClass $rule, \stdClass $item): array;

    /**
     * Whether a teacher has to look at it. Everything that reaches a learner needs that.
     *
     * @return bool
     */
    public function needs_teacher(): bool;

    /**
     * Why it must not reach the learner yet.
     *
     * @param \stdClass $item Item.
     * @return string Message for the teacher, empty when it can go out.
     */
    public function hold(\stdClass $item): string;

    /**
     * Do it, after a teacher has read and perhaps changed the text. The current user is the teacher.
     *
     * @param \stdClass $item Item.
     * @param string $html Text of the teacher.
     */
    public function release(\stdClass $item, string $html): void;
}
