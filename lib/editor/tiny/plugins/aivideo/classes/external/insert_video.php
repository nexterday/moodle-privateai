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
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\video_projects;
use tiny_aivideo\videos;

/**
 * Copy a video to the files of a text.
 *
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class insert_video extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the editor'),
            'id' => new external_value(PARAM_INT, 'Id of the video'),
            'draftitemid' => new external_value(PARAM_INT, 'Draft area of the text'),
        ]);
    }

    /**
     * Copy the video.
     *
     * @param int $contextid Context.
     * @param int $id Video.
     * @param int $draftitemid Draft area.
     * @return array
     */
    public static function execute(int $contextid, int $id, int $draftitemid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'id', 'draftitemid'));
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $job = videos::all($context)[$params['id']] ?? null;
        if (!$job || $params['draftitemid'] <= 0) {
            throw new \moodle_exception('error:gone', 'tiny_aivideo');
        }
        $copy = video_projects::copy_to_draft($job, $params['draftitemid']);
        \tiny_aivideo\event\video_inserted::create(['context' => $context, 'objectid' => $job->id])->trigger();
        return $copy + ['title' => $job->title];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'video' => new external_value(PARAM_URL, 'Address of the copy'),
            'captions' => new external_value(PARAM_URL, 'Address of the captions, empty for none'),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Language of the captions'),
            'label' => new external_value(PARAM_TEXT, 'Name of the captions'),
            'title' => new external_value(PARAM_TEXT, 'Title of the video'),
        ]);
    }
}
