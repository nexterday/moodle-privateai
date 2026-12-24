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

namespace block_privateai\external;

use block_privateai\local\discussions;
use block_privateai\local\gate;
use block_privateai\local\helper;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Summarise a discussion in a forum.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summarise extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course.'),
            'discussionid' => new external_value(PARAM_INT, 'Discussion.'),
        ]);
    }

    /**
     * Summarise a discussion in a forum.
     *
     * @param int $courseid Course.
     * @param int $discussionid Discussion.
     * @return array
     */
    public static function execute(int $courseid, int $discussionid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'discussionid' => $discussionid]);
        [$course, $context] = gate::enter($params['courseid']);
        $discussion = discussions::read($params['discussionid'], $course, (int)$USER->id);
        return helper::summarise($context, (int)$USER->id, $discussion) + ['read' => count($discussion['posts']),
            'total' => $discussion['total']];
    }

    /**
     * Result. All texts are plain and can hold signs such as "<": escape them on output.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $part = static fn(string $about): external_multiple_structure => new external_multiple_structure(
            new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Statement.'),
                'links' => new external_multiple_structure(new external_single_structure([
                    'number' => new external_value(PARAM_INT, 'Number of the post.'),
                    'url' => new external_value(PARAM_URL, 'Address of the post.'),
                ]), 'Posts that say it.'),
            ]),
            $about
        );
        return new external_single_structure([
            'points' => $part('What was said.'),
            'disagreements' => $part('Where posts contradict each other.'),
            'open' => $part('Questions without a reply.'),
            'figures' => new external_value(PARAM_RAW, 'Figures that are not in the posts, can be empty.'),
            'read' => new external_value(PARAM_INT, 'Posts that were read.'),
            'total' => new external_value(PARAM_INT, 'Posts of the discussion.'),
        ]);
    }
}
