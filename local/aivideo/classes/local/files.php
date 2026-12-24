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

namespace local_aivideo\local;

/**
 * Decides who may see jobs and download their results.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files {
    /**
     * Whether a user may open the list of jobs of a course.
     *
     * @param \context_course $context Course.
     * @param int|null $userid User, null for the current one.
     * @return bool
     */
    public static function can_see_jobs(\context_course $context, ?int $userid = null): bool {
        $capabilities = ['local/aivideo:transcribe', 'local/aivideo:generate', 'local/aivideo:manage'];
        return has_any_capability($capabilities, $context, $userid);
    }

    /**
     * Whether a user may follow a job.
     *
     * @param \stdClass $job Job.
     * @param int $userid User.
     * @return bool
     */
    public static function can_see_job(\stdClass $job, int $userid): bool {
        $context = \context_course::instance($job->courseid, IGNORE_MISSING);
        return $context && ($job->userid === $userid || self::can_see_jobs($context, $userid));
    }

    /**
     * Find a result for a user who may already enter the course or activity.
     *
     * @param \context $context Context of the request.
     * @param string $area File area.
     * @param array $args Job id and file path.
     * @param int $userid User.
     * @return \stored_file|null Null when there is no such file, or it is not for this user.
     */
    public static function find(\context $context, string $area, array $args, int $userid): ?\stored_file {
        $ismaterial = $area === jobs::MATERIALAREA;
        $job = $ismaterial || in_array($area, jobs::FILEAREAS, true) ? jobs::get((int)array_shift($args)) : null;
        if (!$job || !$args || $job->contextid !== (int)$context->id) {
            return null;
        }
        if (!($ismaterial ? jobs::can_control($job, $userid) : self::can_see_result($job, $context, $userid))) {
            return null;
        }
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        $file = get_file_storage()->get_file($context->id, 'local_aivideo', $area, $job->id, $filepath, $filename);
        if (!$file || $file->is_directory() || ($ismaterial && !$file->is_valid_image())) {
            return null;
        }
        return $file;
    }

    /**
     * Whether a job is ready and its result is for a user. The transcript of an online class is for those who may watch its
     * recording, and the audio version of a text for those who may read it. Any other transcript is for those who may play the
     * recording. A video is for teachers until they put a copy of it
     * into an activity.
     *
     * @param \stdClass $job Job.
     * @param \context $context Context of the job.
     * @param int $userid User.
     * @return bool
     */
    public static function can_see_result(\stdClass $job, \context $context, int $userid): bool {
        if ($job->status !== jobs::READY) {
            return false;
        }
        if ($job->bbbrecordingid) {
            return class_recordings::can_see($job->bbbrecordingid, $context, $userid);
        }
        if ($job->jobkind === 'narrate') {
            return narrations::can_listen($job, $context, $userid);
        }
        if ($job->jobkind === 'create') {
            return $job->userid === $userid || self::can_see_jobs($context->get_course_context(), $userid);
        }
        return recordings::may_read($job, $userid);
    }
}
