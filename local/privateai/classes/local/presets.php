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

/**
 * Starting points for typical institutions: how AI helps learners, limits, privacy and safety controls.
 *
 * A preset can switch a safety control on, but never off: that stays a deliberate step on the Safety controls page.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presets {
    /** @var array[] Settings by preset. "grounded" stands for the safety control of that name. */
    public const PRESETS = [
        'school' => ['coursepolicy' => 'optin', 'default_defaultmode' => 'socratic', 'default_integrity' => 'strict',
            'default_grounding' => 'strict', 'default_readinglevel' => 'simple', 'ratelimit' => 30, 'historyretention' => 30,
            'insightsquestiontext' => 0, 'scrubber' => 1, 'grounded' => 0],
        'university' => ['coursepolicy' => 'optout', 'default_defaultmode' => 'tutor', 'default_integrity' => 'hints',
            'default_grounding' => 'preferred', 'default_readinglevel' => 'standard', 'ratelimit' => 60,
            'historyretention' => 90, 'insightsquestiontext' => 1, 'scrubber' => 1, 'grounded' => 0],
        'training' => ['coursepolicy' => 'optout', 'default_defaultmode' => 'tutor', 'default_integrity' => 'off',
            'default_grounding' => 'preferred', 'default_readinglevel' => 'standard', 'ratelimit' => 60,
            'historyretention' => 180, 'insightsquestiontext' => 1, 'scrubber' => 1, 'grounded' => 0],
        'exam' => ['coursepolicy' => 'optin', 'default_defaultmode' => 'socratic', 'default_integrity' => 'strict',
            'default_grounding' => 'strict', 'default_readinglevel' => 'standard', 'ratelimit' => 20, 'historyretention' => 30,
            'insightsquestiontext' => 0, 'scrubber' => 1, 'grounded' => 1],
    ];

    /** @var array Values that apply while a setting was never saved. */
    private const DEFAULTS = ['coursepolicy' => 'optout', 'default_defaultmode' => 'tutor', 'default_integrity' => 'hints',
        'default_grounding' => 'preferred', 'default_readinglevel' => 'standard', 'ratelimit' => 60, 'historyretention' => 90,
        'insightsquestiontext' => 1, 'scrubber' => 1];

    /**
     * What a preset would change.
     *
     * @param string $preset Preset.
     * @return array[] List of name, before, after (both as text) and changed.
     */
    public static function preview(string $preset): array {
        $rows = [];
        foreach (self::values($preset) as $name => $value) {
            $before = self::current($name);
            $rows[] = [
                'name' => self::label($name),
                'before' => self::describe($name, $before),
                'after' => self::describe($name, $value),
                'changed' => (string)$before !== (string)$value,
            ];
        }
        return $rows;
    }

    /**
     * Apply a preset. Every change is written to the configuration log.
     *
     * @param string $preset Preset.
     */
    public static function apply(string $preset): void {
        foreach (self::values($preset) as $name => $value) {
            $before = self::current($name);
            if ($name === 'grounded') {
                if ((int)$before !== (int)$value) {
                    policy::set(policy::GROUNDED, (bool)$value, ['reason' => get_string('preset:' . $preset, 'local_privateai')]);
                }
                continue;
            }
            set_config($name, $value, 'local_privateai');
            if ((string)$before !== (string)$value) {
                add_to_config_log($name, (string)$before, (string)$value, 'local_privateai');
            }
        }
        set_config('preset', $preset, 'local_privateai');
        context_settings::reset();
    }

    /**
     * Values of a preset as they would be applied by the current user.
     *
     * @param string $preset Preset.
     * @return array
     */
    private static function values(string $preset): array {
        if (!isset(self::PRESETS[$preset])) {
            throw new \invalid_parameter_exception('Unknown preset.');
        }
        $values = self::PRESETS[$preset];
        if (!has_capability('local/privateai:breakers', \context_system::instance())) {
            unset($values['grounded']);
        } else if (self::current('grounded')) {
            $values['grounded'] = 1;
        }
        return $values;
    }

    /**
     * Current value of a setting.
     *
     * @param string $name Setting.
     * @return mixed
     */
    private static function current(string $name): mixed {
        return $name === 'grounded' ? (int)policy::get(policy::GROUNDED)['on'] : config::get($name, self::DEFAULTS[$name]);
    }

    /**
     * Label of a setting.
     *
     * @param string $name Setting.
     * @return string
     */
    private static function label(string $name): string {
        $key = $name === 'grounded' ? 'breaker_grounded' : preg_replace('/^default_/', 'cfg_', $name);
        return get_string($key, 'local_privateai');
    }

    /**
     * Value of a setting as text.
     *
     * @param string $name Setting.
     * @param mixed $value Value.
     * @return string
     */
    private static function describe(string $name, mixed $value): string {
        return match ($name) {
            'coursepolicy' => get_string('coursepolicy_' . $value, 'local_privateai'),
            'insightsquestiontext', 'scrubber', 'grounded' => get_string($value ? 'on' : 'off', 'local_privateai'),
            'ratelimit' => $value ? get_string('preset:perhour', 'local_privateai', (int)$value)
                : get_string('preset:nolimit', 'local_privateai'),
            'historyretention' => $value ? get_string('numdays', 'moodle', (int)$value)
                : get_string('preset:nolimit', 'local_privateai'),
            default => get_string('opt_' . substr($name, strlen('default_')) . '_' . $value, 'local_privateai'),
        };
    }
}
