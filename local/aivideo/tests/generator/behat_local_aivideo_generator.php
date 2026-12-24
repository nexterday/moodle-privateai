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
 * Behat data generator for local_aivideo.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_aivideo_generator extends behat_generator_base {
    /**
     * Things that can be created.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'jobs' => [
                'singular' => 'job',
                'datagenerator' => 'job',
                'required' => ['course', 'title'],
                'switchids' => ['course' => 'courseid', 'user' => 'userid'],
            ],
            'storyboards' => [
                'singular' => 'storyboard',
                'datagenerator' => 'storyboard',
                'required' => ['course', 'title', 'user'],
                'switchids' => ['course' => 'courseid', 'user' => 'userid'],
            ],
            'practices' => [
                'singular' => 'practice',
                'datagenerator' => 'practice',
                'required' => ['course', 'title'],
                'switchids' => ['course' => 'courseid', 'user' => 'userid'],
            ],
            'class recordings' => [
                'singular' => 'class recording',
                'datagenerator' => 'class_recording',
                'required' => ['activity', 'name'],
                'switchids' => ['activity' => 'bigbluebuttonbnid'],
            ],
        ];
    }

    /**
     * Find a BigBlueButton activity by its name.
     *
     * @param string $name Name.
     * @return int
     */
    protected function get_activity_id(string $name): int {
        global $DB;
        return (int)$DB->get_field('bigbluebuttonbn', 'id', ['name' => $name], MUST_EXIST);
    }
}
