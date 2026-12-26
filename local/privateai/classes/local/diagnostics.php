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
use local_privateai\engine\client;
use local_privateai\node_guard;
use local_privateai\server_exception;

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
    private const CAUSES = ['blocked', 'diskfull', 'modelmissing', 'modelunknown', 'notlocal', 'unreachable'];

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
        $values = self::PROFILES[$profile];
        foreach (array_diff_key($values, ['embedmodel' => true, 'embeddingdims' => true]) as $name => $value) {
            set_config($name, $value, 'local_privateai');
        }
        set_config('profile', $profile, 'local_privateai');
        factory::reset();
        index_build::change_main_model($values['embedmodel'], $values['embeddingdims']);
    }

    /**
     * Explain an error in plain language, with the fix.
     *
     * @param \Throwable $e Error.
     * @return string
     */
    public static function explain(\Throwable $e): string {
        if ($e instanceof \local_privateai\policy_exception) {
            return server_exception::detail_of($e);
        }
        $code = self::code($e);
        return in_array($code, self::CAUSES, true)
            ? get_string('explain:' . $code, 'local_privateai')
            : get_string('explain:other', 'local_privateai', s(server_exception::detail_of($e)));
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
        $message = server_exception::detail_of($e);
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
        if ($mentions('no space left')) {
            return 'diskfull';
        }
        if ($mentions('file does not exist')) {
            return 'modelunknown';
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
                    // Only image descriptions need the image model. Everything else works without it.
                    $installed ? self::OK : ($purpose === 'vision' ? self::WARN : self::ERROR),
                    get_string($installed ? 'check:modelok' : 'check:modelmissing', 'local_privateai', s($model)),
                    $installed ? ''
                        : get_string($purpose === 'vision' ? 'fix:pullvision' : 'fix:pull', 'local_privateai', s($model))
                );
            } catch (\Throwable $e) {
                $add('model_' . $purpose, self::ERROR, self::explain($e), get_string('fix:server', 'local_privateai'));
            }
            if (!$backend->is_local()) {
                $add('remote_' . $purpose, self::WARN, get_string('check:remote', 'local_privateai'), '');
            }
        }
        if ($notice = model_change::notice()) {
            $add('modelversion', self::WARN, $notice, get_string('fix:modelversion', 'local_privateai'));
        }
        if (http_security::is_blocked(config::endpoint() . '/api/version')) {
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
            $count = $DB->count_records('local_privateai_chunks', ['generation' => config::generation()]);
            $add(
                'storage',
                $count > config::scan_limit() * 5 ? self::WARN : self::OK,
                get_string('check:moodlestore', 'local_privateai', $count),
                $count > config::scan_limit() * 5 ? get_string('fix:pgvector', 'local_privateai') : ''
            );
        }

        self::check_care($add);
        self::check_media($add);
        self::check_engine($add);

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

    /**
     * Check choices and conditions that somebody should know about: what leaves the network, what is kept, and whether the
     * site and the AI server keep up.
     *
     * @param callable $add Adds a check: name, status, message, fix.
     */
    private static function check_care(callable $add): void {
        global $DB;
        $warn = static fn(string $name, mixed $a = null) => $add(
            $name,
            self::WARN,
            get_string('check:' . $name . '_about', 'local_privateai', $a),
            get_string('fix:' . $name, 'local_privateai')
        );
        $lastcron = (int)get_config('tool_task', 'lastcronstart');
        if ($lastcron < time() - HOURSECS) {
            $warn('cron', $lastcron ? userdate($lastcron) : get_string('never'));
        }
        $open = [];
        foreach (connections::get_all('backend', true) as $connection) {
            try {
                $url = (string)($connection->config['endpoint'] ?? '');
                if (client::is_outside($url) && !client::is_encrypted($url)) {
                    $open[] = \local_privateai\helper::name($connection->name);
                }
            } catch (\moodle_exception) {
                // A wrong address is reported by the check of its models.
                continue;
            }
        }
        if ($open) {
            $warn('unencrypted', implode(', ', $open));
        }
        if (!scrubber::is_enabled()) {
            $warn('filteroff');
        }
        if ((int)config::get('historyretention', 90) <= 0 && config::get('storehistory', 1)) {
            $warn('keepforever');
        }
        // One slow answer says nothing, so there have to be some.
        $speed = $DB->get_record_sql(
            'SELECT COUNT(1) AS calls, AVG(durationms) AS ms FROM {local_privateai_usage}
              WHERE purpose = :p AND success = 1 AND timecreated > :t',
            ['p' => 'chat', 't' => time() - WEEKSECS]
        );
        if ($speed->calls >= 20 && $speed->ms > 45000) {
            $warn('slow', (int)round($speed->ms / 1000));
        }
    }

    /**
     * Check the media workers. A site without one is fine, so nothing is shown then.
     *
     * @param callable $add Adds a check: name, status, message, fix.
     */
    private static function check_media(callable $add): void {
        $used = media::in_use();
        foreach ($used as $purpose => $connection) {
            $result = media::check($connection);
            $id = match (true) {
                // A voice of its own is a second worker, when there is one for recordings.
                $purpose === 'speak' && isset($used['transcribe']) => 'media_speech',
                $purpose === 'render' => 'media_video',
                $purpose === 'clip' => 'media_clip',
                default => 'media',
            };
            $add($id, $result['ok'] ? self::OK : self::ERROR, $result['message'], $result['ok'] ? ''
                : get_string('fix:media', 'local_privateai', \local_privateai\helper::name($connection->name)));
        }
        if (!media::is_local()) {
            $add('remote_media', self::WARN, get_string('check:remote', 'local_privateai'));
        }
    }

    /**
     * Check the engine. A site without one is complete, so nothing is shown then.
     *
     * @param callable $add Adds a check: name, status, message, fix.
     */
    private static function check_engine(callable $add): void {
        $connection = engine::connection();
        if (!$connection) {
            return;
        }
        $result = engine::check($connection);
        $add('engine', $result['ok'] ? self::OK : self::ERROR, $result['message'], $result['ok'] ? ''
            : get_string('fix:engine', 'local_privateai', \local_privateai\helper::name($connection->name)));
        if ($connection->allowremote) {
            $info = get_string('check:remote_engine_info', 'local_privateai');
            $add('remote_engine', self::WARN, $info, get_string('fix:remote_engine', 'local_privateai'));
        }
    }
}
