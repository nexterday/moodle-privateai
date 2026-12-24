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

namespace aiplacement_privateai\local;

use core_ai\aiactions\explain_text;
use core_ai\aiactions\summarise_text;
use core_ai\manager;
use local_privateai\api;

/**
 * Decides who sees and uses the study buttons, and where.
 *
 * The page and the web service ask the same questions here.
 *
 * @package    aiplacement_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var string This plugin. */
    public const COMPONENT = 'aiplacement_privateai';

    /** @var string[] Study tools that are actions of Moodle, too. */
    public const ACTIONS = ['summary' => summarise_text::class, 'explain' => explain_text::class];

    /** @var string[] Study tools with a setting of this plugin. In a course or an activity they follow "Explain". */
    public const EXTRAS = ['flashcards', 'practice'];

    /** @var string[] Activities people read. Elsewhere there is nothing to study, or help would be out of place. */
    public const MODULES = ['book', 'folder', 'page', 'resource'];

    /**
     * Study tools a person can use in an activity now.
     *
     * @param \context $context Context.
     * @param int $userid User.
     * @return string[]
     */
    public static function tools(\context $context, int $userid): array {
        if (!self::is_open($context, $userid)) {
            return [];
        }
        $tools = array_merge(array_keys(self::ACTIONS), self::EXTRAS);
        return array_values(array_filter($tools, fn(string $tool): bool => self::is_action_on($context, $tool)));
    }

    /**
     * Whether a study tool is switched on.
     *
     * @param \context $context Course or activity.
     * @param string $tool Study tool.
     * @param bool $checkcontext Whether the settings of the course and the activity count.
     * @return bool
     */
    public static function is_action_on(\context $context, string $tool, bool $checkcontext = true): bool {
        $manager = \core\di::get(manager::class);
        if (isset(self::ACTIONS[$tool])) {
            $on = $manager->is_action_enabled(self::COMPONENT, self::ACTIONS[$tool]);
        } else {
            $on = in_array($tool, self::EXTRAS, true) && get_config(self::COMPONENT, $tool);
        }
        if (!$on || !$checkcontext) {
            return (bool)$on;
        }
        // Moodle 5.0 has no such settings in courses and activities.
        return !method_exists($manager, 'is_action_enabled_in_context')
            || $manager->is_action_enabled_in_context($context, self::ACTIONS[$tool] ?? explain_text::class);
    }

    /**
     * Whether Moodle's own course assistance already lists an action.
     *
     * @param \context $context Course or activity.
     * @param string $class Action.
     * @return bool
     */
    public static function is_listed_by_course_assistance(\context $context, string $class): bool {
        $other = '\\aiplacement_courseassist\\placement';
        if (!\core\plugininfo\aiplacement::is_plugin_enabled('courseassist') || !method_exists($other, 'get_actions_available')) {
            return false;
        }
        return in_array($class::get_basename(), array_column($other::get_actions_available($context, false), 'action'), true);
    }

    /**
     * Whether the placement is open for a person in an activity, whatever the tool.
     *
     * @param \context $context Context.
     * @param int $userid User.
     * @return bool
     */
    private static function is_open(\context $context, int $userid): bool {
        if ((int)$context->contextlevel !== CONTEXT_MODULE || !\core\plugininfo\aiplacement::is_plugin_enabled('privateai')) {
            return false;
        }
        $cm = get_coursemodule_from_id('', $context->instanceid);
        if (!$cm || !in_array($cm->modname, self::MODULES, true) || (int)$cm->course === (int)SITEID) {
            return false;
        }
        return !isguestuser($userid)
            && has_capability('aiplacement/privateai:use', $context, $userid)
            && has_capability('local/privateai:use', $context, $userid)
            && api::is_client_enabled(self::COMPONENT)
            && api::is_enabled_for($context, 'studytools');
    }
}
