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
use local_privateai\hook\register_extensions;

/**
 * Policies and usage for plugins that call the Private AI API.
 *
 * Each calling component can be switched off, routed to a specific backend and limited to a number of calls per
 * user and day. Every call is logged with its duration and token counts.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class clients {
    /** @var string Usage table. */
    public const TABLE = 'local_privateai_usage';

    /**
     * Policy of all components.
     *
     * @return array Policy by component: enabled (int), route (int), dailyquota (int).
     */
    public static function get_policies(): array {
        $policies = json_decode((string)config::get('clientpolicy', '{}'), true);
        return is_array($policies) ? $policies : [];
    }

    /**
     * Policy of one component, with defaults.
     *
     * @param string $component Component.
     * @return array
     */
    public static function get_policy(string $component): array {
        return array_merge(['enabled' => 1, 'route' => 0, 'dailyquota' => 0], self::get_policies()[$component] ?? []);
    }

    /**
     * Save the policy of one component.
     *
     * @param string $component Component.
     * @param array $policy Policy.
     */
    public static function set_policy(string $component, array $policy): void {
        $policies = self::get_policies();
        $policies[$component] = [
            'enabled' => empty($policy['enabled']) ? 0 : 1,
            'route' => max(0, (int)($policy['route'] ?? 0)),
            'dailyquota' => max(0, (int)($policy['dailyquota'] ?? 0)),
        ];
        set_config('clientpolicy', json_encode($policies), 'local_privateai');
    }

    /**
     * Backend route of a component, 0 for the site route.
     *
     * @param string $component Component.
     * @return int
     */
    public static function get_route(string $component): int {
        return (int)self::get_policy($component)['route'];
    }

    /**
     * Throw when a component may not call the API for a user now.
     *
     * @param string $component Component.
     * @param int $userid User id, 0 for automatic calls (no quota).
     * @param \context|null $context Where it is asked.
     * @throws \moodle_exception When the component is switched off or over quota, or another plugin refuses.
     */
    public static function require_allowed(string $component, int $userid, ?\context $context = null): void {
        global $DB;
        $policy = self::get_policy($component);
        if (!$policy['enabled']) {
            throw new \moodle_exception('error:clientdisabled', 'local_privateai', '', s($component));
        }
        if ($policy['dailyquota'] > 0 && $userid > 0) {
            $used = $DB->count_records_select(
                self::TABLE,
                'component = :c AND userid = :u AND timecreated > :t',
                ['c' => $component, 'u' => $userid, 't' => time() - DAYSECS]
            );
            if ($used >= $policy['dailyquota']) {
                throw new \moodle_exception('error:clientquota', 'local_privateai', '', s($component));
            }
        }
        $hook = new \local_privateai\hook\check_usage($component, $userid, $context);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        if ($hook->get_reason() !== '') {
            throw new \moodle_exception('error:refused', 'local_privateai', '', s($hook->get_reason()));
        }
    }

    /**
     * Log one call.
     *
     * @param string $component Calling component.
     * @param string $purpose Purpose, such as chat, embed, structured, vision.
     * @param int $userid User id or 0.
     * @param int $contextid Context id or 0.
     * @param string $backend Backend id.
     * @param string $model Model.
     * @param array $result Backend result with token counts, when available.
     * @param float $start Start time from microtime(true).
     * @param bool $success Whether the call succeeded.
     */
    public static function log(
        string $component,
        string $purpose,
        int $userid,
        int $contextid,
        string $backend,
        string $model,
        array $result,
        float $start,
        bool $success
    ): void {
        global $DB;
        $DB->insert_record(self::TABLE, (object)[
            'component' => \core_text::substr($component, 0, 100),
            'purpose' => \core_text::substr($purpose, 0, 40),
            'userid' => $userid,
            'contextid' => $contextid,
            'backend' => \core_text::substr($backend, 0, 40),
            'model' => \core_text::substr($model, 0, 100),
            'prompttokens' => (int)($result['prompttokens'] ?? 0),
            'completiontokens' => (int)($result['completiontokens'] ?? 0),
            'durationms' => (int)round((microtime(true) - $start) * 1000),
            'success' => $success ? 1 : 0,
            'timecreated' => time(),
        ]);
    }

    /**
     * Known clients: registered through the hook, or seen in the usage log.
     *
     * @return array Rows with component, description, registered, calls30d, avgms, policy.
     */
    public static function get_overview(): array {
        global $DB;
        $registered = register_extensions::dispatch_once()->get_clients();
        $registered += ['local_privateai' => get_string('client:self', 'local_privateai')];
        foreach (['aiprovider_privateai', 'filter_privateai', 'tiny_privateai'] as $own) {
            if (\core_component::get_component_directory($own)) {
                $registered += [$own => get_string('client:suite', 'local_privateai')];
            }
        }
        $stats = $DB->get_records_sql('SELECT component, COUNT(1) AS calls, AVG(durationms) AS avgms,
                SUM(prompttokens + completiontokens) AS tokens
            FROM {' . self::TABLE . '} WHERE timecreated > :t GROUP BY component', ['t' => time() - 30 * DAYSECS]);
        $components = array_unique(array_merge(array_keys($registered), array_keys($stats)));
        sort($components);
        $rows = [];
        foreach ($components as $component) {
            $rows[] = [
                'component' => $component,
                'description' => $registered[$component] ?? '',
                'registered' => isset($registered[$component]),
                'calls' => (int)($stats[$component]->calls ?? 0),
                'avgms' => (int)round((float)($stats[$component]->avgms ?? 0)),
                'tokens' => (int)($stats[$component]->tokens ?? 0),
                'policy' => self::get_policy($component),
            ];
        }
        return $rows;
    }
}
