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

/**
 * Callbacks for local_aivideo that have no hook equivalent yet.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve captions and videos to people who may enter the course or activity they belong to.
 *
 * @param stdClass $course Course.
 * @param stdClass|null $cm Course module, null in a course context.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Job id and file path.
 * @param bool $forcedownload Whether to download instead of showing the file.
 * @param array $options Options for send_stored_file().
 * @return bool False when the file does not exist or is not for this user.
 */
function local_aivideo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $USER;
    if (!$context->get_course_context(false)) {
        return false;
    }
    require_course_login($course, true, $cm);
    $file = \local_aivideo\local\files::find($context, $filearea, $args, (int)$USER->id);
    if (!$file) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
    return true;
}

/**
 * Add the recordings and the wizard for videos to the course navigation for people who work with them, and speaking practice for
 * everybody who can use it.
 *
 * @param navigation_node $parentnode Course administration node.
 * @param stdClass $course Course.
 * @param context_course $context Course context.
 */
function local_aivideo_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context): void {
    global $USER;
    $wanted = (int)$course->id !== (int)SITEID && \local_privateai\api::is_available();
    if ($wanted && \local_aivideo\local\files::can_see_jobs($context)) {
        $parentnode->add(
            get_string('recordings:title', 'local_aivideo'),
            new moodle_url('/local/aivideo/recordings.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_aivideo_recordings',
            new pix_icon('i/messagecontentvideo', '')
        );
    }
    if (\local_aivideo\local\video_projects::is_possible($context, (int)$USER->id)) {
        $parentnode->add(
            get_string('video:make', 'local_aivideo'),
            new moodle_url('/local/aivideo/create.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_aivideo_create',
            new pix_icon('i/messagecontentvideo', '')
        );
    }
    if (\local_aivideo\local\practices::is_offered($context, (int)$USER->id)) {
        $parentnode->add(
            get_string('practice:title', 'local_aivideo'),
            new moodle_url('/local/aivideo/practice.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_aivideo_practice',
            new pix_icon('i/messagecontentaudio', '')
        );
    }
}
