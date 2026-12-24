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

use local_privateai\backend\base;
use local_privateai\config;

/**
 * Support bundle that is safe to attach to a public issue.
 *
 * Settings are listed by an allowlist: a setting that is not known to be harmless is only reported as set or empty.
 * Host names, addresses, names of people and courses, questions and answers never enter the bundle.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class diagnostic_bundle {
    /** @var int Problems included. */
    public const MAX_ERRORS = 200;

    /** @var string[] Settings whose value says nothing about people or the network. */
    private const OPEN_SETTINGS = ['activegeneration', 'backend', 'breaker_grounded', 'breaker_lockdown', 'breaker_lockdown_scope',
        'breaker_lockdown_teachers', 'breaker_pause', 'chatmodel', 'contextchunks', 'coursepolicy', 'drawerdashboard',
        'embeddingdims', 'embedmodel', 'enabled', 'globalknowledge', 'historyretention', 'historyturns', 'insightsquestiontext',
        'maxfilesize', 'maxquestionlength', 'maxruntime', 'needsrebuild', 'nightshift', 'nightshiftend', 'nightshiftstart',
        'peoplefirst', 'profile', 'ratelimit', 'scanlimit', 'scrubber', 'scrubbernames', 'setupcomplete', 'showdrawer',
        'sitefeatures', 'storehistory', 'streaming', 'streamtransport', 'teacheroverride', 'temperature', 'timeout', 'toolsenabled',
        'tsconfig', 'usageretention', 'version', 'visionmodel'];

    /** @var string[] Prefixes of on/off settings and connection numbers. */
    private const OPEN_PREFIXES = ['source_', 'tool_', 'route_'];

    /**
     * Files of the bundle.
     *
     * @return string[] Content by file name.
     */
    public static function files(): array {
        $files = ['README.txt' => get_string('bundle:readme', 'local_privateai') . "\n"];
        $parts = ['versions' => self::versions(), 'settings' => self::settings(), 'health' => self::health(),
            'nodes' => self::nodes(), 'errors' => self::errors()];
        foreach ($parts as $name => $data) {
            $files[$name . '.json'] = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        }
        return $files;
    }

    /**
     * Write the bundle to a temporary file.
     *
     * @return string Path.
     */
    public static function create(): string {
        $path = make_request_directory() . '/privateai-diagnostics.zip';
        $entries = array_map(fn(string $content) => [$content], self::files());
        if (!get_file_packer('application/zip')->archive_to_pathname($entries, $path)) {
            throw new \moodle_exception('error:bundle', 'local_privateai');
        }
        return $path;
    }

    /**
     * Versions of Moodle, the server software and the suite.
     *
     * @return array
     */
    private static function versions(): array {
        global $CFG, $DB;
        $plugins = [];
        $suite = ['local_privateai', 'aiprovider_privateai', 'filter_privateai', 'tiny_privateai', 'local_aivideo',
            'tiny_aivideo', 'assignfeedback_privateai', 'qbank_privateai', 'mod_aisimulator',
            'tool_privateai_checkup', 'tool_privateai_workflows', 'local_aitranslate', 'quiz_privateai', 'block_privateai',
            'local_paperexams', 'aiplacement_privateai', 'tool_privateai_gateway', 'tool_privateai_tune', 'block_privateai_welcome',
            'local_privateai_mobile'];
        foreach ($suite as $component) {
            $info = \core_plugin_manager::instance()->get_plugin_info($component);
            if ($info) {
                $plugins[$component] = ['release' => (string)$info->release, 'version' => (int)$info->versiondb];
            }
        }
        return [
            'moodle' => ['release' => (string)$CFG->release, 'version' => (string)$CFG->version],
            'php' => PHP_VERSION,
            'os' => PHP_OS_FAMILY,
            'database' => ['type' => $DB->get_dbfamily(), 'version' => (string)($DB->get_server_info()['version'] ?? '')],
            'plugins' => $plugins,
        ];
    }

    /**
     * Settings with everything private masked, and the kind of every connection.
     *
     * @return array
     */
    private static function settings(): array {
        global $DB;
        $settings = [];
        foreach ((array)get_config('local_privateai') as $name => $value) {
            $settings[$name] = self::is_open($name) ? (string)$value : ((string)$value === '' ? '(empty)' : '(set)');
        }
        $settings['endpoint'] = self::describe_endpoint(config::endpoint());
        ksort($settings);
        $connections = [];
        foreach ($DB->get_records('local_privateai_conns', null, 'id', 'id, kind, driver, enabled, allowremote') as $row) {
            $connections[] = ['id' => (int)$row->id, 'kind' => $row->kind, 'driver' => $row->driver,
                'enabled' => (int)$row->enabled, 'allowremote' => (int)$row->allowremote];
        }
        return ['settings' => $settings, 'connections' => $connections];
    }

    /**
     * Whether the value of a setting may be shown.
     *
     * @param string $name Setting.
     * @return bool
     */
    private static function is_open(string $name): bool {
        if (in_array($name, self::OPEN_SETTINGS, true)) {
            return true;
        }
        foreach (self::OPEN_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Kind of address and port, without the address itself.
     *
     * @param string $endpoint Endpoint.
     * @return string
     */
    private static function describe_endpoint(string $endpoint): string {
        try {
            $host = base::host_of($endpoint);
        } catch (\moodle_exception $e) {
            return $endpoint === '' ? '(empty)' : '(not a valid address)';
        }
        if ($host === 'localhost' || $host === '::1' || str_starts_with($host, '127.')) {
            $kind = 'this server';
        } else if (filter_var($host, FILTER_VALIDATE_IP)) {
            $kind = base::is_private_ip($host) ? 'private address' : 'public address';
        } else {
            $kind = 'host name';
        }
        $port = (int)(parse_url($endpoint, PHP_URL_PORT) ?: 0);
        return $kind . ($port ? ', port ' . $port : '');
    }

    /**
     * Health checks: which ones pass. The messages stay out because they can name servers.
     *
     * @return array
     */
    private static function health(): array {
        return array_map(fn(array $check) => ['check' => $check['id'], 'status' => $check['status']], diagnostics::checks());
    }

    /**
     * Servers that run background work, numbered instead of named.
     *
     * @return array
     */
    private static function nodes(): array {
        global $DB;
        $nodes = [];
        foreach ($DB->get_records('local_privateai_nodes', null, 'id', 'id, role, lastseen') as $row) {
            $nodes[] = ['node' => count($nodes) + 1, 'role' => $row->role, 'lastseen' => gmdate('c', (int)$row->lastseen)];
        }
        return ['allowedworkers' => count(config::worker_nodes()), 'seen' => $nodes];
    }

    /**
     * The latest requests that were refused or failed, without the person or the place.
     *
     * @return array
     */
    private static function errors(): array {
        global $DB;
        $rows = $DB->get_records_select(
            tracer::TABLE,
            'status <> :ok',
            ['ok' => tracer::OK],
            'timecreated DESC, id DESC',
            'id, component, purpose, status, errorcode, totalms, spans, timecreated',
            0,
            self::MAX_ERRORS
        );
        $errors = [];
        foreach ($rows as $row) {
            $spans = json_decode((string)$row->spans, true) ?: [];
            $last = $spans ? end($spans) : [];
            $errors[] = ['time' => gmdate('c', (int)$row->timecreated), 'component' => $row->component,
                'purpose' => $row->purpose, 'status' => $row->status, 'errorcode' => (string)$row->errorcode,
                'stage' => (string)($last['stage'] ?? ''), 'ms' => (int)$row->totalms];
        }
        return $errors;
    }
}
