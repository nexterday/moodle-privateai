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

namespace block_privateai\local;

use local_privateai\api;

/**
 * Decides who may use the teaching tools, and what stands in the way of the model.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'block_privateai';

    /** @var string Capability of teachers. */
    public const TEACH = 'block/privateai:teach';

    /** @var string Capability of learners. */
    public const PRACTISE = 'block/privateai:practise';

    /**
     * Why the model cannot be asked right now. Everything else works without it.
     *
     * @param \context $context Course.
     * @param int $userid User.
     * @param string $task Task of the engine.
     * @return array Keys message (empty when it can be asked) and url (page where the user can change that, or null).
     */
    public static function obstacle(\context $context, int $userid, string $task): array {
        if (!api::is_enabled_for($context, 'teachertools') || !api::is_client_enabled(self::COMPONENT)) {
            return ['message' => get_string('off', self::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state($task);
        if (!$engine['ready']) {
            return ['message' => $engine['message'], 'url' => $engine['url']];
        }
        $state = api::get_policy_state($context, $userid);
        return ['message' => $state['resting'] ? $state['message'] : '', 'url' => null];
    }

    /**
     * What a page shows in place of a button, for its template.
     *
     * @param \context $context Course.
     * @param int $userid User.
     * @param string $task Task of the engine.
     * @return array Keys obstacle and obstacleurl.
     */
    public static function export(\context $context, int $userid, string $task): array {
        $obstacle = self::obstacle($context, $userid, $task);
        return ['obstacle' => $obstacle['message'], 'obstacleurl' => $obstacle['url']?->out(false) ?? ''];
    }

    /**
     * Check a call of a web service.
     *
     * @param int $courseid Course.
     * @return array Course and its context.
     */
    public static function enter(int $courseid): array {
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        \core_external\external_api::validate_context($context);
        require_capability(self::TEACH, $context);
        return [$course, $context];
    }

    /**
     * Groups a teacher is limited to.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @param \cm_info|null $cm Activity, when it is about one.
     * @return int[]|null Null when the teacher may see everybody. An empty list means nobody.
     */
    public static function groups(\stdClass $course, int $userid, ?\cm_info $cm = null): ?array {
        $mode = $cm ? groups_get_activity_groupmode($cm, $course) : groups_get_course_groupmode($course);
        $context = $cm ? $cm->context : \context_course::instance($course->id);
        if ((int)$mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context, $userid)) {
            return null;
        }
        $grouping = $cm ? $cm->groupingid : $course->defaultgroupingid;
        // Groups that are not for participation do not make somebody a teacher of their members.
        return array_map('intval', array_keys(groups_get_all_groups($course->id, $userid, $grouping, 'g.id', false, true)));
    }

    /**
     * SQL for the ids of active learners.
     *
     * @param \context $context Course or activity.
     * @param string $capability What makes somebody a learner.
     * @param int[]|null $groups Groups to look at, see groups().
     * @return array SQL and parameters.
     */
    public static function learners(\context $context, string $capability, ?array $groups): array {
        // Moodle reads an empty list of groups as everybody.
        return $groups === [] ? ['SELECT id FROM {user} WHERE 1 = 2', []]
            : get_enrolled_sql($context, $capability, $groups ?? 0, true);
    }
}
