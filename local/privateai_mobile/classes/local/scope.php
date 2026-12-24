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

namespace local_privateai_mobile\local;

use core_external\external_api;
use local_privateai\api;

/**
 * Where a question from the app belongs, with the checks of the assistant in the browser.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scope {
    /**
     * Context for a course or for all courses of the current user, when they may use the assistant there.
     *
     * @param int $courseid Course, 0 for all courses.
     * @param string $feature chat or studytools.
     * @return \context
     */
    public static function require(int $courseid, string $feature = 'chat'): \context {
        $context = $courseid && $courseid !== (int)SITEID ? \context_course::instance($courseid) : \context_system::instance();
        external_api::validate_context($context);
        if (isguestuser()) {
            throw new \require_login_exception('Guests cannot use the assistant.');
        }
        if ($context instanceof \context_course) {
            require_capability('local/privateai:use', $context);
        } else if ($feature !== 'chat') {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        if (!api::is_available()) {
            throw new \moodle_exception('error:disabled', 'local_privateai');
        }
        if ($context instanceof \context_course && !api::is_enabled_for($context, $feature)) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        return $context;
    }

    /**
     * Courses where the current user can use the assistant.
     *
     * @return int[]
     */
    public static function courses(): array {
        global $USER;
        if (!isloggedin() || isguestuser() || !api::is_available()) {
            return [];
        }
        $ids = \local_privateai\context_collector::get_accessible_course_ids((int)$USER->id);
        return array_values(array_filter(
            $ids,
            static fn(int $id): bool => api::is_enabled_for(\context_course::instance($id), 'chat')
        ));
    }
}
