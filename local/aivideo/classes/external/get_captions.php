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

namespace local_aivideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\captions;
use local_aivideo\local\recordings;

/**
 * Captions for the players on a course page (local_aivideo_get_captions).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_captions extends external_api {
    /** @var int Players looked up in one request. */
    public const MAX_URLS = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'urls' => new external_multiple_structure(new external_value(PARAM_RAW, 'Address of an audio or video file')),
        ]);
    }

    /**
     * Find the captions of recordings the user can see.
     *
     * @param int $courseid Course id.
     * @param string[] $urls Addresses of media files.
     * @return array[]
     */
    public static function execute(int $courseid, array $urls): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'urls'));
        $course = get_course($params['courseid']);
        self::validate_context(\context_course::instance($course->id));
        $found = [];
        foreach (array_slice($params['urls'], 0, self::MAX_URLS) as $index => $url) {
            $file = recordings::from_url($url);
            $job = $file ? recordings::ready_job($file) : null;
            if (!$job || $job->courseid !== (int)$course->id) {
                continue;
            }
            if ($file->get_component() === 'mod_lesson') {
                recordings::mark_shown($job);
            }
            if (recordings::may_read($job, (int)$USER->id)) {
                $found[] = ['index' => $index] + self::export($job);
            }
        }
        return $found;
    }

    /**
     * What a player needs to know about a transcript.
     *
     * @param \stdClass $job Finished job.
     * @return array
     */
    private static function export(\stdClass $job): array {
        $name = captions::language_name($job->language);
        return [
            'captionsurl' => (string)captions::url($job)?->out(false),
            'language' => (string)$job->language,
            'label' => $name === '' ? get_string('captions:label', 'local_aivideo')
                : get_string('captions:labellanguage', 'local_aivideo', $name),
            'transcripturl' => (new \moodle_url('/local/aivideo/transcript.php', ['id' => $job->id]))->out(false),
        ];
    }

    /**
     * Returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'index' => new external_value(PARAM_INT, 'Position of the address in the request'),
            'captionsurl' => new external_value(PARAM_URL, 'WebVTT file, empty when there is only a transcript'),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Language code, empty when unknown'),
            'label' => new external_value(PARAM_TEXT, 'Name of the captions in the menu of the player'),
            'transcripturl' => new external_value(PARAM_URL, 'Page with the transcript'),
        ]));
    }
}
