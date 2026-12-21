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

use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\node_guard;

/**
 * Health checks and plain-language explanations for administrators who are not technical.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class diagnostics {
    /** @var string Status: fine. */
    public const OK = 'ok';
    /** @var string Status: works, but could be better. */
    public const WARN = 'warn';
    /** @var string Status: broken. */
    public const ERROR = 'error';

    /** @var string[] Causes that are recognised from the error message. */
    private const CAUSES = ['blocked', 'modelmissing', 'notlocal', 'unreachable'];

    /** @var array Hardware profiles: models and limits that fit typical school hardware. */
    public const PROFILES = [
        'tiny' => ['chatmodel' => 'qwen2.5:1.5b', 'embedmodel' => 'nomic-embed-text', 'embeddingdims' => 768,
            'visionmodel' => '', 'contextchunks' => 4, 'historyturns' => 4, 'ratelimit' => 30, 'timeout' => 180,
            'default_answerlength' => 'short'],
        'small' => ['chatmodel' => 'qwen2.5:3b', 'embedmodel' => 'nomic-embed-text', 'embeddingdims' => 768,
            'visionmodel' => 'moondream', 'contextchunks' => 5, 'historyturns' => 6, 'ratelimit' => 40, 'timeout' => 150,
            'default_answerlength' => 'medium'],
        'standard' => ['chatmodel' => 'qwen2.5:7b', 'embedmodel' => 'nomic-embed-text', 'embeddingdims' => 768,
            'visionmodel' => 'qwen2.5vl:7b', 'contextchunks' => 6, 'historyturns' => 6, 'ratelimit' => 60, 'timeout' => 120,
            'default_answerlength' => 'medium'],
        'gpu' => ['chatmodel' => 'qwen2.5:14b', 'embedmodel' => 'bge-m3', 'embeddingdims' => 1024,
            'visionmodel' => 'qwen2.5vl:7b', 'contextchunks' => 8, 'historyturns' => 8, 'ratelimit' => 120, 'timeout' => 90,
            'default_answerlength' => 'medium'],
    ];

    /**
     * Apply a hardware profile.
     *
     * @param string $profile Profile key.
     */
    public static function apply_profile(string $profile): void {
        if (!isset(self::PROFILES[$profile])) {
            throw new \invalid_parameter_exception('Unknown profile.');
        }
        foreach (self::PROFILES[$profile] as $name => $value) {
            set_config($name, $value, 'local_privateai');
        }
        set_config('profile', $profile, 'local_privateai');
        factory::reset();
    }

    /**
     * Explain an error in plain language, with the fix.
     *
     * @param \Throwable $e Error.
     * @return string
     */
    public static function explain(\Throwable $e): string {
        if ($e instanceof \local_privateai\policy_exception) {
            return $e->getMessage();
        }
        $code = self::code($e);
        return in_array($code, self::CAUSES, true)
            ? get_string('explain:' . $code, 'local_privateai')
            : get_string('explain:other', 'local_privateai', s($e->getMessage()));
    }

    /**
     * Short code of an error that is safe to store: it never contains text from the error message.
     *
     * @param \Throwable $e Error.
     * @return string One of CAUSES, a Moodle error code, or "internal".
     */
    public static function code(\Throwable $e): string {
        $errorcode = $e instanceof \moodle_exception ? (string)$e->errorcode : '';
        if ($e instanceof \local_privateai\policy_exception) {
            return $errorcode;
        }
        $message = $e->getMessage();
        $mentions = fn(string ...$needles): bool => (bool)array_filter($needles, fn($n) => stripos($message, $n) !== false);
        if ($errorcode === 'error:blocked' || $mentions('blocked')) {
            return 'blocked';
        }
        if ($errorcode === 'error:endpointnotlocal') {
            return 'notlocal';
        }
        if ($mentions('Connection refused', 'Failed to connect', 'timed out', 'Could not resolve')) {
            return 'unreachable';
        }
        if ($mentions('not found') && $mentions('model')) {
            return 'modelmissing';
        }
        // Some code passes a whole sentence as the error code.
        return preg_match('~^[a-z][a-z0-9_:/-]{0,59}$~i', $errorcode) ? $errorcode : 'internal';
    }

    /**
     * Explain a stored error code in plain language.
     *
     * @param string $code Code from code().
     * @return string
     */
    public static function explain_code(string $code): string {
        if (in_array($code, self::CAUSES, true)) {
            return get_string('explain:' . $code, 'local_privateai');
        }
        $key = 'explain:code_' . preg_replace('/^error:/', '', $code);
        return get_string_manager()->string_exists($key, 'local_privateai')
            ? get_string($key, 'local_privateai') : get_string('explain:code_other', 'local_privateai');
    }

    /**
     * Whether Moodle's HTTP security settings block an endpoint.
     *
     * @param string $url Endpoint.
     * @return bool
     */
    public static function is_blocked_by_moodle(string $url): bool {
        $helper = new \core\files\curl_security_helper();
        return $helper->url_is_blocked($url);
    }

    /**
     * Allow exactly one local endpoint in Moodle's HTTP security settings, keeping every other blocked address blocked.
     *
     * The address is cut out of the blocked range (for example 127.0.0.0/8 becomes the ranges around 127.0.0.1),
     * and its port is added to the allowed ports when that list is in use.
     *
     * @param string $url Endpoint.
     * @return bool Whether anything changed.
     */
    public static function allow_endpoint(string $url): bool {
        global $CFG;
        $address = \local_privateai\backend\base::validate_local_endpoint($url);
        $ip = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $address : ($address === 'localhost' ? '127.0.0.1' : '');
        $changed = false;
        $entries = array_filter(array_map('trim', preg_split('/[\n,]+/', (string)($CFG->curlsecurityblockedhosts ?? '')) ?: []));
        $new = [];
        foreach ($entries as $entry) {
            $lower = \core_text::strtolower($entry);
            if ($lower === 'localhost' && ($address === 'localhost' || $ip === '127.0.0.1')) {
                $changed = true;
                continue;
            }
            if ($ip !== '' && str_contains($entry, '/') && address_in_subnet($ip, $entry)) {
                $new = array_merge($new, self::exclude_ip($entry, $ip));
                $changed = true;
                continue;
            }
            if ($ip !== '' && $entry === $ip) {
                $changed = true;
                continue;
            }
            $new[] = $entry;
        }
        if ($changed) {
            set_config('curlsecurityblockedhosts', implode("\n", $new));
        }
        $port = (int)(parse_url($url, PHP_URL_PORT) ?: 0);
        $ports = array_filter(array_map('trim', preg_split('/[\n,]+/', (string)($CFG->curlsecurityallowedport ?? '')) ?: []));
        if ($port && $ports && !in_array((string)$port, $ports, true)) {
            $ports[] = (string)$port;
            set_config('curlsecurityallowedport', implode("\n", $ports));
            $changed = true;
        }
        return $changed;
    }

    /**
     * Split an IPv4 CIDR range into the ranges that cover it except one address.
     *
     * @param string $cidr Range such as 127.0.0.0/8.
     * @param string $ip Address to exclude.
     * @return string[] CIDR ranges.
     */
    public static function exclude_ip(string $cidr, string $ip): array {
        [$base, $bits] = explode('/', $cidr) + [1 => '32'];
        $bits = (int)$bits;
        $target = ip2long($ip);
        $network = ip2long($base) & (-1 << (32 - $bits));
        $result = [];
        // Walk from the range down to the single address, keeping the sibling half at each step.
        for ($len = $bits + 1; $len <= 32; $len++) {
            $mask = -1 << (32 - $len);
            $half = $target & $mask;
            $sibling = $half ^ (1 << (32 - $len));
            if (($sibling & (-1 << (32 - $bits))) === $network) {
                $result[] = long2ip($sibling) . '/' . $len;
            }
        }
        return $result;
    }

    /**
     * Health checks for the dashboard.
     *
     * @return array List of ['id', 'name', 'status', 'message', 'fix'].
     */
    public static function checks(): array {
        global $DB;
        $checks = [];
        $add = function (string $name, string $status, string $message, string $fix = '') use (&$checks) {
            $checks[] = ['id' => $name, 'name' => get_string('check:' . $name, 'local_privateai'), 'status' => $status,
                'message' => $message, 'fix' => $fix];
        };
        $add(
            'enabled',
            config::is_enabled() ? self::OK : self::WARN,
            config::is_enabled()
            ? get_string('check:enabled_ok', 'local_privateai') : get_string('check:enabled_off', 'local_privateai'),
            config::is_enabled() ? '' : get_string('fix:enable', 'local_privateai')
        );

        foreach (factory::PURPOSES as $purpose) {
            $backend = factory::for_purpose($purpose);
            $model = $backend->get_model($purpose);
            if ($purpose === 'vision' && $model === '') {
                $add(
                    'model_vision',
                    self::WARN,
                    get_string('check:novision', 'local_privateai'),
                    get_string('fix:vision', 'local_privateai')
                );
                continue;
            }
            try {
                $models = $backend->list_models();
                $installed = in_array($model, $models, true) || in_array($model . ':latest', $models, true);
                $add(
                    'model_' . $purpose,
                    $installed ? self::OK : self::ERROR,
                    get_string($installed ? 'check:modelok' : 'check:modelmissing', 'local_privateai', s($model)),
                    $installed ? '' : get_string('fix:pull', 'local_privateai', s($model))
                );
            } catch (\Throwable $e) {
                $add('model_' . $purpose, self::ERROR, self::explain($e), get_string('fix:server', 'local_privateai'));
            }
            if (!$backend->is_local()) {
                $add('remote_' . $purpose, self::WARN, get_string('check:remote', 'local_privateai'), '');
            }
        }
        if (self::is_blocked_by_moodle(config::endpoint() . '/api/version')) {
            $add(
                'curlsecurity',
                self::ERROR,
                get_string('check:curlblocked', 'local_privateai'),
                get_string('fix:curlblocked', 'local_privateai')
            );
        }

        if (config::backend() === 'external') {
            $result = db_manager::check_external();
            $add(
                'storage',
                $result['ok'] ? self::OK : self::ERROR,
                $result['message'],
                $result['ok'] ? '' : get_string('fix:storage', 'local_privateai')
            );
        } else {
            $count = $DB->count_records('local_privateai_chunks');
            $add(
                'storage',
                $count > config::scan_limit() * 5 ? self::WARN : self::OK,
                get_string('check:moodlestore', 'local_privateai', $count),
                $count > config::scan_limit() * 5 ? get_string('fix:pgvector', 'local_privateai') : ''
            );
        }

        $lastrun = (int)config::get('lastindexrun', 0);
        $add('indexrun', $lastrun > time() - 2 * DAYSECS ? self::OK : self::WARN, $lastrun
            ? get_string('check:lastrun', 'local_privateai', userdate($lastrun))
            : get_string('check:neverrun', 'local_privateai'), $lastrun ? '' : get_string('fix:runindex', 'local_privateai'));

        $add(
            'worker',
            node_guard::is_allowed_worker() ? self::OK : self::WARN,
            get_string('check:workerinfo', 'local_privateai', ['host' => s(node_guard::hostname()),
            'nodes' => s(implode(
                ', ',
                config::worker_nodes()
            ) ?: get_string(
                'allnodes',
                'local_privateai'
            ))])
        );

        $binary = (string)config::get('pathtopdftotext', '/usr/bin/pdftotext');
        $pdf = $binary !== '' && is_executable($binary);
        $add(
            'pdftotext',
            $pdf ? self::OK : self::WARN,
            get_string($pdf ? 'check:pdfok' : 'check:pdfphp', 'local_privateai'),
            $pdf ? '' : get_string('fix:pdftotext', 'local_privateai')
        );

        $queued = $DB->count_records('local_privateai_jobs', ['status' => 0]);
        $failed = $DB->count_records_select('local_privateai_jobs', 'status = 3 AND timemodified > :t', ['t' => time() - DAYSECS]);
        $add('jobs', $failed ? self::WARN : self::OK, get_string(
            'check:jobsinfo',
            'local_privateai',
            ['queued' => $queued, 'failed' => $failed]
        ));
        return $checks;
    }
}
