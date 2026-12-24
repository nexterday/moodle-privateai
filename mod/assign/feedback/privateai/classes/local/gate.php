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

namespace assignfeedback_privateai\local;

use local_privateai\api;

/**
 * Who may have feedback drafted, for whom, and whether AI is available.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'assignfeedback_privateai';

    /**
     * An assignment.
     *
     * @param int $cmid Course module.
     * @return \assign
     */
    public static function assign(int $cmid): \assign {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * This plugin in an assignment.
     *
     * @param \assign $assign Assignment.
     * @return \assign_feedback_privateai|null Null when it is switched off there or on the site.
     */
    public static function plugin(\assign $assign): ?\assign_feedback_privateai {
        $plugin = $assign->get_feedback_plugin_by_type('privateai');
        return $plugin && $plugin->is_visible() && $plugin->is_enabled() ? $plugin : null;
    }

    /**
     * Whether somebody may have feedback drafted in an assignment.
     *
     * @param \assign $assign Assignment.
     * @param int $userid User.
     * @return bool
     */
    public static function can_draft(\assign $assign, int $userid): bool {
        return has_all_capabilities(['mod/assign:grade', 'assignfeedback/privateai:draft'], $assign->get_context(), $userid);
    }

    /**
     * Stop when the current user may not have feedback drafted here.
     *
     * @param \assign $assign Assignment.
     */
    public static function require_draft(\assign $assign): void {
        require_capability('mod/assign:grade', $assign->get_context());
        require_capability('assignfeedback/privateai:draft', $assign->get_context());
        if (!self::plugin($assign)) {
            throw new \moodle_exception('error:notenabled', self::COMPONENT);
        }
    }

    /**
     * Stop when the current user does not grade a learner: somebody of another group, or of another marker.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     */
    public static function require_learner(\assign $assign, int $learnerid): void {
        if (!self::is_learner($assign, $learnerid)) {
            throw new \moodle_exception('error:notyourlearner', self::COMPONENT);
        }
    }

    /**
     * Whether the current user grades a learner.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     * @return bool
     */
    public static function is_learner(\assign $assign, int $learnerid): bool {
        return isset($assign->list_participants(0, true)[$learnerid]) && self::is_visible($assign, $learnerid);
    }

    /**
     * The submissions the current user may see when their group or the choice of markers limits them.
     *
     * @param \assign $assign Assignment.
     * @return int[]|null Null when there is no limit.
     */
    public static function own_submissions(\assign $assign): ?array {
        $context = $assign->get_context();
        $instance = $assign->get_instance();
        $grouped = (int)groups_get_activity_groupmode($assign->get_course_module()) === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $context);
        $allocated = !empty($instance->markingworkflow) && !empty($instance->markingallocation)
            && !has_capability('mod/assign:manageallocations', $context);
        if (!$grouped && !$allocated) {
            return null;
        }
        $ids = array_map(static fn(int $id): int => (int)(self::submission($assign, $id)->id ?? 0), self::learners($assign));
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * The learners the current user grades. In separate groups these are the members of the own groups.
     *
     * @param \assign $assign Assignment.
     * @return int[]
     */
    public static function learners(\assign $assign): array {
        return array_values(array_filter(
            array_map('intval', array_keys($assign->list_participants(0, true))),
            static fn(int $id): bool => self::is_visible($assign, $id)
        ));
    }

    /**
     * Whether the current user may see the work of a participant.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     * @return bool
     */
    private static function is_visible(\assign $assign, int $learnerid): bool {
        return $assign->can_view_submission($learnerid)
            && groups_user_groups_visible($assign->get_course(), $learnerid, $assign->get_course_module());
    }

    /**
     * Why a task cannot be started right now.
     *
     * @param \context $context Where.
     * @param int $userid User.
     * @param string $task Task of the engine.
     * @return array Keys message (empty when it can be started) and url (page where the user can change that, or null).
     */
    public static function obstacle(\context $context, int $userid, string $task): array {
        if (!api::is_enabled_for($context, 'teachertools') || !api::is_client_enabled(self::COMPONENT)) {
            return ['message' => get_string('error:off', self::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state($task);
        if (!$engine['ready']) {
            return ['message' => $engine['message'], 'url' => $engine['url']];
        }
        $state = api::get_policy_state($context, $userid);
        return ['message' => $state['resting'] ? $state['message'] : '', 'url' => null];
    }

    /**
     * The submission of a learner or of their group.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     * @param int $attempt Attempt, starting at 0. -1 for the latest.
     * @return \stdClass|null
     */
    public static function submission(\assign $assign, int $learnerid, int $attempt = -1): ?\stdClass {
        $submission = $assign->get_instance()->teamsubmission
            ? $assign->get_group_submission($learnerid, 0, false, $attempt)
            : $assign->get_user_submission($learnerid, false, $attempt);
        return $submission ?: null;
    }

    /**
     * Whether a submission is ready to be graded.
     *
     * @param \stdClass|null $submission Submission.
     * @return bool
     */
    public static function is_submitted(?\stdClass $submission): bool {
        return $submission && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
    }
}
