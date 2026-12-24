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

use tool_privateai_checkup\local\checkup;
use tool_privateai_workflows\local\messenger;
use tool_privateai_workflows\local\recipe;

/**
 * Runs the course check-up on a copy and tells its teachers. Needs no AI and changes nothing.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class check_copy implements action {
    #[\Override]
    public function obstacle(\context_course $context): array {
        return ['message' => class_exists(checkup::class) ? '' : get_string('nocheckup', recipe::COMPONENT), 'url' => null];
    }

    #[\Override]
    public function prepare(\stdClass $rule, \stdClass $item): array {
        $course = get_course((int)$item->objectid);
        $context = \context_course::instance($course->id);
        $teachers = get_enrolled_users($context, checkup::CAPABILITY, 0, 'u.*', null, 0, 0, true);
        if (!$teachers && has_capability(checkup::CAPABILITY, $context, $rule->userid)) {
            $teachers = [\core_user::get_user($rule->userid)];
        }
        if ($teachers) {
            $run = checkup::start($course, (int)$rule->userid, false);
            messenger::copy_checked($course, $teachers, count(checkup::get_findings($run)));
        }
        return ['teachers' => count($teachers)];
    }

    #[\Override]
    public function needs_teacher(): bool {
        return false;
    }

    #[\Override]
    public function hold(\stdClass $item): string {
        return '';
    }

    #[\Override]
    public function release(\stdClass $item, string $html): void {
        throw new \coding_exception('A check-up has nothing to release.');
    }
}
