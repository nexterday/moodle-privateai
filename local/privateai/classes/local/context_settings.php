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

namespace local_privateai\local;

use local_privateai\config;
use local_privateai\helper;

/**
 * Effective AI settings for a course, activity, resource or block.
 *
 * Values are resolved from the site defaults, then the course, then the activity or block. Teachers can only
 * change the setting groups the administrator made overridable, and features switched off for the whole site
 * stay off. A course switched off cannot be switched on again by one of its activities. The site-wide
 * Grounded-Only Lock overrides every grounding choice.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_settings {
    /** @var string Table. */
    public const TABLE = 'local_privateai_ctxcfg';

    /** @var string[] Features. */
    public const FEATURES = ['chat', 'socratic', 'studytools', 'quizcoach', 'checkpoints', 'editortools', 'teachertools',
        'insights', 'askteacher'];

    /**
     * Setting definitions: type, default, group, levels where the key can be set, and choices.
     *
     * @return array
     */
    public static function definitions(): array {
        $defs = [
            'enabled' => ['bool', 1, 'general', ['course', 'module', 'block']],
            'defaultmode' => ['choice', 'tutor', 'persona', ['course', 'module'], ['tutor', 'socratic']],
            'assistantname' => ['text', '', 'persona', ['course']],
            'welcome' => ['textarea', '', 'persona', ['course', 'module']],
            'suggestions' => ['textarea', '', 'persona', ['course', 'module']],
            'tone' => ['choice', 'friendly', 'persona', ['course', 'module'], ['friendly', 'neutral', 'formal', 'encouraging']],
            'readinglevel' => ['choice', 'standard', 'persona', ['course', 'module'], ['simple', 'standard', 'advanced']],
            'answerlength' => ['choice', 'medium', 'persona', ['course', 'module'], ['short', 'medium', 'long']],
            'language' => ['choice', '', 'persona', ['course', 'module'], array_merge(
                [''],
                array_keys(get_string_manager()->get_list_of_translations(true))
            )],
            'grounding' => ['choice', 'preferred', 'guardrails', ['course', 'module'], ['strict', 'preferred', 'open']],
            'integrity' => ['choice', 'hints', 'guardrails', ['course', 'module'], ['off', 'hints', 'strict']],
            'instructions' => ['textarea', '', 'guardrails', ['course', 'module', 'block']],
            'blockedtopics' => ['textarea', '', 'guardrails', ['course', 'module']],
            'dailylimit' => ['int', 0, 'guardrails', ['course']],
            'availablefrom' => ['date', 0, 'availability', ['course', 'module']],
            'availableuntil' => ['date', 0, 'availability', ['course', 'module']],
            'includeinindex' => ['bool', 1, 'knowledge', ['module']],
            'useglobalknowledge' => ['bool', 1, 'knowledge', ['course']],
        ];
        foreach (self::FEATURES as $feature) {
            $defs['feature_' . $feature] = ['bool', 1, 'features', ['course', 'module']];
        }
        return $defs;
    }

    /** @var array Resolved settings per context id for this request. */
    private static array $resolved = [];

    /**
     * Level name of a context.
     *
     * @param \context $context Context.
     * @return string course, module, block or other.
     */
    public static function level(\context $context): string {
        return match ((int)$context->contextlevel) {
            CONTEXT_COURSE => 'course',
            CONTEXT_MODULE => 'module',
            CONTEXT_BLOCK => 'block',
            default => 'other',
        };
    }

    /**
     * Site default of a key.
     *
     * @param string $key Key.
     * @return mixed
     */
    public static function site_default(string $key): mixed {
        $def = self::definitions()[$key];
        $value = config::get('default_' . $key, $def[1]);
        return self::cast($def[0], $value);
    }

    /**
     * Whether teachers may change a setting group.
     *
     * @param string $group Group name.
     * @return bool
     */
    public static function group_overridable(string $group): bool {
        if ($group === 'general') {
            return true;
        }
        $groups = explode(',', (string)config::get('teacheroverride', 'features,persona,guardrails,availability,knowledge'));
        return in_array($group, $groups, true);
    }

    /**
     * Whether a feature is available on the site at all.
     *
     * @param string $feature Feature.
     * @return bool
     */
    public static function site_feature(string $feature): bool {
        $features = explode(',', (string)config::get('sitefeatures', implode(',', self::FEATURES)));
        return in_array($feature, $features, true);
    }

    /**
     * Stored overrides of a context.
     *
     * @param int $contextid Context id.
     * @return array
     */
    public static function get_overrides(int $contextid): array {
        global $DB;
        $json = $DB->get_field(self::TABLE, 'settings', ['contextid' => $contextid]);
        $values = $json ? json_decode((string)$json, true) : [];
        return is_array($values) ? $values : [];
    }

    /**
     * Save overrides of a context. Keys with the value null are removed (inherit).
     *
     * @param \context $context Context.
     * @param array $values Values by key.
     */
    public static function save_overrides(\context $context, array $values): void {
        global $DB;
        $defs = self::definitions();
        $level = self::level($context);
        $current = self::get_overrides((int)$context->id);
        foreach ($values as $key => $value) {
            if (!isset($defs[$key]) || !in_array($level, $defs[$key][3], true)) {
                continue;
            }
            if ($value === null) {
                unset($current[$key]);
            } else {
                $current[$key] = self::cast($defs[$key][0], $value);
            }
        }
        $record = $DB->get_record(self::TABLE, ['contextid' => $context->id]);
        if (!$current) {
            if ($record) {
                $DB->delete_records(self::TABLE, ['id' => $record->id]);
            }
        } else if ($record) {
            $DB->update_record(self::TABLE, (object)['id' => $record->id, 'settings' => json_encode($current),
                'usermodified' => helper::actor(), 'timemodified' => time()]);
        } else {
            $DB->insert_record(self::TABLE, (object)['contextid' => $context->id, 'settings' => json_encode($current),
                'usermodified' => helper::actor(), 'timemodified' => time()]);
        }
        self::$resolved = [];
        \local_privateai\event\context_settings_updated::create([
            'context' => $context,
            'userid' => helper::actor(),
            'other' => ['keys' => implode(',', array_keys($values))],
        ])->trigger();
    }

    /**
     * Effective settings for a context.
     *
     * @param \context $context Course, module or block context (others resolve to the site defaults).
     * @return array Values by key, plus "available" (bool) for the date window.
     */
    public static function resolve(\context $context): array {
        if (isset(self::$resolved[$context->id])) {
            return self::$resolved[$context->id];
        }
        $defs = self::definitions();
        $values = [];
        foreach (array_keys($defs) as $key) {
            $values[$key] = self::site_default($key);
        }
        if (config::get('coursepolicy', 'optout') === 'optin') {
            $values['enabled'] = 0;
        }
        $chain = [];
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext) {
            $chain[] = $coursecontext;
        }
        if ($context->contextlevel == CONTEXT_MODULE || $context->contextlevel == CONTEXT_BLOCK) {
            $chain[] = $context;
        }
        $courseenabled = null;
        foreach ($chain as $ctx) {
            $level = self::level($ctx);
            foreach (self::get_overrides((int)$ctx->id) as $key => $value) {
                if (!isset($defs[$key]) || !in_array($level, $defs[$key][3], true) || !self::group_overridable($defs[$key][2])) {
                    continue;
                }
                $values[$key] = self::cast($defs[$key][0], $value);
            }
            if ($level === 'course') {
                $courseenabled = (int)$values['enabled'];
            }
        }
        // An activity or block cannot switch on what its course switched off.
        if ($courseenabled === 0) {
            $values['enabled'] = 0;
        }
        foreach (self::FEATURES as $feature) {
            if (!self::site_feature($feature)) {
                $values['feature_' . $feature] = 0;
            }
        }
        if (policy::is_grounded_only()) {
            $values['grounding'] = 'strict';
        }
        $now = time();
        $values['available'] = (bool)$values['enabled'] && config::is_enabled()
            && (!$values['availablefrom'] || $values['availablefrom'] <= $now)
            && (!$values['availableuntil'] || $values['availableuntil'] >= $now);
        return self::$resolved[$context->id] = $values;
    }

    /**
     * Whether a feature can be used in a context right now.
     *
     * @param \context $context Context.
     * @param string $feature Feature name, or empty to check only that AI is on.
     * @return bool
     */
    public static function is_available(\context $context, string $feature = ''): bool {
        $values = self::resolve($context);
        if (!$values['available']) {
            return false;
        }
        return $feature === '' || !empty($values['feature_' . $feature]);
    }

    /**
     * Cast a value to a definition type.
     *
     * @param string $type Type.
     * @param mixed $value Value.
     * @return mixed
     */
    private static function cast(string $type, mixed $value): mixed {
        return match ($type) {
            'bool' => empty($value) ? 0 : 1,
            'int', 'date' => max(0, (int)$value),
            default => trim((string)$value),
        };
    }

    /**
     * Settings from a backup that exist here and have a possible value.
     *
     * @param \context $context Context they are restored into.
     * @param array $values Values by key.
     * @return array
     */
    public static function from_backup(\context $context, array $values): array {
        $clean = [];
        foreach (self::definitions() as $key => $def) {
            $value = $values[$key] ?? null;
            if (!is_scalar($value) || !in_array(self::level($context), $def[3], true)) {
                continue;
            }
            $value = self::cast($def[0], $value);
            if ($def[0] !== 'choice' || in_array($value, array_map('strval', $def[4]), true)) {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    /**
     * Delete overrides of a context and its children (course or module deletion).
     *
     * @param int $contextid Context id.
     */
    public static function delete_for_context(int $contextid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['contextid' => $contextid]);
        self::$resolved = [];
    }

    /**
     * Forget resolved values (tests).
     */
    public static function reset(): void {
        self::$resolved = [];
    }
}
