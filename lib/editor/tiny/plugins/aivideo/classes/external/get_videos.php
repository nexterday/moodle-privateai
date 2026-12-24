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

namespace tiny_aivideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use tiny_aivideo\videos;

/**
 * Finished videos of a course for the dialogue of the editor.
 *
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_videos extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the editor'),
            'maxbytes' => new external_value(PARAM_INT, 'Largest file the text can hold, 0 for no limit', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * List the videos.
     *
     * @param int $contextid Context.
     * @param int $maxbytes Largest file.
     * @return array
     */
    public static function execute(int $contextid, int $maxbytes = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'maxbytes'));
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $limit = $params['maxbytes'];
        $list = [];
        foreach (videos::all($context) as $job) {
            $toolarge = $limit > 0 && $job->video->get_filesize() > $limit;
            $list[] = [
                'id' => $job->id,
                'title' => $job->title,
                'about' => get_string('about', 'tiny_aivideo', [
                    'length' => self::time((float)(storyboard::get($job)['length'] ?? 0)),
                    'date' => userdate($job->video->get_timecreated(), get_string('strftimedatefullshort', 'langconfig')),
                    'size' => display_size($job->video->get_filesize()),
                ]),
                'problem' => $toolarge ? get_string('toolarge', 'tiny_aivideo', display_size($limit)) : '',
            ];
        }
        $course = $context->get_course_context();
        $possible = video_projects::is_possible($course, (int)$USER->id);
        $url = new \moodle_url('/local/aivideo/create.php', ['courseid' => $course->instanceid]);
        return ['videos' => $list, 'makeurl' => $possible ? $url->out(false) : ''];
    }

    /**
     * Length of a video.
     *
     * @param float $seconds Seconds.
     * @return string Minutes and seconds.
     */
    private static function time(float $seconds): string {
        return sprintf('%d:%02d', intdiv((int)round($seconds), MINSECS), (int)round($seconds) % MINSECS);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'videos' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the video'),
                'title' => new external_value(PARAM_TEXT, 'Title'),
                'about' => new external_value(PARAM_TEXT, 'Length, day and size'),
                'problem' => new external_value(PARAM_TEXT, 'Why it cannot be inserted here, empty if it can'),
            ])),
            'makeurl' => new external_value(PARAM_URL, 'Page to make a video, empty when that is not possible'),
        ]);
    }
}
