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
 * Saves the steps of the setup wizard.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setup_steps {
    /** @var string[] Steps in order. */
    public const STEPS = ['profile', 'server', 'models', 'knowledge', 'people', 'finish'];

    /**
     * Save one step.
     *
     * @param string $step Step.
     * @param \stdClass $data Form data.
     */
    public static function save(string $step, \stdClass $data): void {
        match ($step) {
            'profile' => self::save_profile($data),
            'server' => set_config('endpoint', rtrim((string)$data->endpoint, '/'), 'local_privateai'),
            'models' => self::save_models($data),
            'knowledge' => self::save_knowledge($data),
            'people' => self::save_people($data),
            'finish' => self::finish($data),
            default => throw new \invalid_parameter_exception('Unknown step.'),
        };
        \local_privateai\backend\factory::reset();
        \local_privateai\db_manager::reset();
        context_settings::reset();
        \local_privateai\event\setup_completed::create(['context' => \context_system::instance(),
            'userid' => \local_privateai\helper::actor(), 'other' => ['step' => $step]])->trigger();
    }

    /**
     * The step after a step.
     *
     * @param string $step Step.
     * @return string Empty after the last one.
     */
    public static function next(string $step): string {
        return self::STEPS[(int)array_search($step, self::STEPS, true) + 1] ?? '';
    }

    /**
     * Hardware profile and preset. Choosing the current profile again keeps models that were changed by hand.
     *
     * @param \stdClass $data Form data.
     */
    private static function save_profile(\stdClass $data): void {
        // From now on the choice of the administrator counts, not the recommendation.
        set_config('setupprofile', 1, 'local_privateai');
        if ($data->profile !== config::get('profile')) {
            diagnostics::apply_profile($data->profile);
        }
        if ($data->preset !== '') {
            presets::apply($data->preset);
        }
    }

    /**
     * Models for chat, search and images.
     *
     * @param \stdClass $data Form data.
     */
    private static function save_models(\stdClass $data): void {
        self::save_values($data, ['chatmodel', 'visionmodel']);
        index_build::change_main_model((string)$data->embedmodel, (int)$data->embeddingdims);
        index_build::change_dims((int)$data->embeddingdims);
    }

    /**
     * Sources and storage.
     *
     * @param \stdClass $data Form data.
     */
    private static function save_knowledge(\stdClass $data): void {
        $sources = array_map(fn(string $s): string => 'source_' . $s, array_merge(config::PUBLIC_SOURCES, config::PRIVATE_SOURCES));
        self::save_values($data, array_merge($sources, ['backend', 'ext_host', 'ext_port', 'ext_dbname', 'ext_user']));
        if (($data->ext_pass ?? '') !== '') {
            config::set_secret('ext_pass', (string)$data->ext_pass);
        }
        set_config('ext_provisioned', '', 'local_privateai');
    }

    /**
     * Courses, features and limits.
     *
     * @param \stdClass $data Form data.
     */
    private static function save_people(\stdClass $data): void {
        $features = array_filter(context_settings::FEATURES, fn(string $f): bool => !empty($data->{'feature_' . $f}));
        set_config('sitefeatures', implode(',', $features), 'local_privateai');
        $data->ratelimit = max(0, (int)$data->ratelimit);
        self::save_values($data, ['coursepolicy', 'ratelimit', 'storehistory']);
    }

    /**
     * Switch on and build the index.
     *
     * @param \stdClass $data Form data.
     */
    private static function finish(\stdClass $data): void {
        self::save_values($data, ['enabled']);
        set_config('setupcomplete', time(), 'local_privateai');
        if (!empty($data->indexnow) && $data->enabled) {
            $task = new \local_privateai\task\index_all();
            $task->set_component('local_privateai');
            \core\task\manager::queue_adhoc_task($task, true);
        }
    }

    /**
     * Save settings that have the name of their form field. Fields the form hides are not part of the data.
     *
     * @param \stdClass $data Form data.
     * @param string[] $names Settings.
     */
    private static function save_values(\stdClass $data, array $names): void {
        foreach ($names as $name) {
            if (property_exists($data, $name)) {
                set_config($name, $data->$name, 'local_privateai');
            }
        }
    }
}
