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

namespace tiny_aivideo;

use local_aivideo\local\files;
use local_aivideo\local\video_projects;
use local_privateai\api;

/**
 * Videos that a user can insert.
 *
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class videos {
    /**
     * Whether the current user can insert videos into texts of a context.
     *
     * @param \context $context Context of the text.
     * @return bool
     */
    public static function can_use(\context $context): bool {
        $course = $context->get_course_context(false);
        return $course && (int)$course->instanceid !== (int)SITEID && has_capability('tiny/aivideo:use', $context)
            && files::can_see_jobs($course) && api::is_client_enabled('local_aivideo');
    }

    /**
     * Finished videos of the course, the newest first.
     *
     * @param \context $context Context of the text.
     * @return \stdClass[] Jobs by id, each with the field video, a stored_file.
     */
    public static function all(\context $context): array {
        global $USER;
        if (!self::can_use($context)) {
            throw new \moodle_exception('error:notallowed', 'tiny_aivideo');
        }
        return video_projects::finished($context->get_course_context(), (int)$USER->id);
    }
}
