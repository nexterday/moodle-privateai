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
use local_aivideo\local\jobs;
use local_aivideo\local\storyboard;
use local_aivideo\output\storyboard_page;

/**
 * Store the changes of a teacher to a storyboard (local_aivideo_save_storyboard).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_storyboard extends external_api {
    /**
     * Parameters. All texts are plain text and cleaned when they are stored.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'jobid' => new external_value(PARAM_INT, 'Job id'),
            'version' => new external_value(PARAM_INT, 'Version the changes are based on'),
            'title' => new external_value(PARAM_RAW, 'Title of the video'),
            'scenes' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the scene, 0 for a new one'),
                'scene_type' => new external_value(PARAM_ALPHA, 'slide, diagram, image or clip'),
                'title' => new external_value(PARAM_RAW, 'Title'),
                'narration' => new external_value(PARAM_RAW, 'What the narrator says'),
                'points' => new external_multiple_structure(new external_value(PARAM_RAW, 'Point on the slide')),
                'visual_prompt' => new external_value(PARAM_RAW, 'What is drawn or filmed'),
                'asset_refs' => new external_multiple_structure(new external_value(PARAM_RAW, 'Name of a picture')),
            ]), 'All scenes in their order'),
        ]);
    }

    /**
     * Store a storyboard.
     *
     * @param int $jobid Job id.
     * @param int $version Version the changes are based on.
     * @param string $title Title.
     * @param array[] $scenes Scenes.
     * @return array
     */
    public static function execute(int $jobid, int $version, string $title, array $scenes): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('jobid', 'version', 'title', 'scenes'));
        $job = jobs::get($params['jobid']);
        $context = $job && $job->jobkind === 'create' ? \context::instance_by_id($job->contextid, IGNORE_MISSING) : false;
        if (!$context) {
            throw new \moodle_exception('error:nostoryboard', 'local_aivideo');
        }
        self::validate_context($context);
        if (!jobs::can_control($job, (int)$USER->id)) {
            throw new \moodle_exception('error:notyourjob', 'local_aivideo');
        }
        $storyboard = storyboard::save($job->id, $params['version'], $params['title'], $params['scenes']);
        return [
            'version' => $storyboard['version'],
            'summary' => storyboard_page::summary($storyboard['scenes']),
            'scenes' => array_map(static fn(array $scene): array => [
                'id' => $scene['id'],
                'duration' => storyboard_page::duration($scene),
            ], $storyboard['scenes']),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'version' => new external_value(PARAM_INT, 'New version'),
            'summary' => new external_value(PARAM_TEXT, 'Number of scenes and length in words'),
            'scenes' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the scene'),
                'duration' => new external_value(PARAM_TEXT, 'Length'),
            ]), 'The scenes in their order'),
        ]);
    }
}
