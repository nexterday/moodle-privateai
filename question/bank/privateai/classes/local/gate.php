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

namespace qbank_privateai\local;

use local_privateai\api;

/**
 * Decides who may use the plugin, and where.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'qbank_privateai';

    /**
     * Whether somebody may have questions written for a question bank.
     *
     * @param \context $context Question bank.
     * @param int $userid User.
     * @return bool
     */
    public static function can_write(\context $context, int $userid): bool {
        return self::is_enabled() && has_capability('qbank/privateai:generate', $context, $userid);
    }

    /**
     * Whether somebody may have the questions of a quiz checked. They see all its questions and answers.
     *
     * @param \context_module $context Quiz.
     * @param int $userid User.
     * @return bool
     */
    public static function can_check(\context_module $context, int $userid): bool {
        return self::is_enabled() && has_all_capabilities(['mod/quiz:manage', 'qbank/privateai:generate'], $context, $userid);
    }

    /**
     * Whether the teacher tools of Private AI are on here.
     *
     * @param \context $context Where.
     * @return bool
     */
    public static function is_on(\context $context): bool {
        return api::is_enabled_for($context, 'teachertools') && api::is_client_enabled(self::COMPONENT);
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
        if (!self::is_on($context)) {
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
     * An obstacle for its template.
     *
     * @param array $obstacle See obstacle().
     * @return array Template data.
     */
    public static function export(array $obstacle): array {
        return ['obstacle' => $obstacle['message'], 'obstacleurl' => $obstacle['url']?->out(false) ?? ''];
    }

    /**
     * Whether the plugin is switched on in the administration of question bank plugins.
     *
     * @return bool
     */
    private static function is_enabled(): bool {
        return \core\plugininfo\qbank::is_plugin_enabled(self::COMPONENT);
    }
}
