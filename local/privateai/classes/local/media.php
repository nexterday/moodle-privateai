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

use local_privateai\media\background_interface;
use local_privateai\media\comfyui;
use local_privateai\media\openai_audio;
use local_privateai\media\video_worker;
use local_privateai\media\worker_interface;
use local_privateai\server_exception;

/**
 * The media worker connections: speech recognition for audio and video, voices that read texts aloud, the video worker that
 * turns storyboards into videos, and ComfyUI for short film clips. Other plugins use them through the API. One worker can listen
 * and speak, or each has its own connection.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media {
    /** @var int Minutes a worker may take for one file, unless the connection says otherwise. */
    public const DEFAULT_MINUTES = 60;

    /** @var string[] Purposes and the setting of a connection that names the model for each. */
    public const PURPOSES = ['transcribe' => 'model', 'speak' => 'speechmodel', 'render' => 'renderer',
        'clip' => 'clipmodel'];

    /** @var \stdClass[]|null Enabled connections, null when not looked up yet in this request. */
    private static ?array $connections = null;

    /**
     * The media connection in use: the first enabled one with a model for the purpose.
     *
     * @param string $purpose See PURPOSES.
     * @return \stdClass|null
     */
    public static function connection(string $purpose = 'transcribe'): ?\stdClass {
        self::$connections ??= connections::get_all('media', true);
        foreach (self::$connections as $connection) {
            if (($connection->config[self::PURPOSES[$purpose]] ?? '') !== '') {
                return $connection;
            }
        }
        return null;
    }

    /**
     * All connections in use, each once.
     *
     * @return \stdClass[] By the first purpose they are used for.
     */
    public static function in_use(): array {
        $used = [];
        foreach (array_keys(self::PURPOSES) as $purpose) {
            $connection = self::connection($purpose);
            if ($connection && !in_array($connection->id, array_column($used, 'id'), true)) {
                $used[$purpose] = $connection;
            }
        }
        return $used;
    }

    /**
     * Whether every worker in use is on this server or the local network.
     *
     * @return bool
     */
    public static function is_local(): bool {
        foreach (self::in_use() as $connection) {
            if (!self::driver($connection)->is_local()) {
                return false;
            }
        }
        return true;
    }

    /**
     * Forget the connection looked up, after connections changed.
     */
    public static function reset(): void {
        self::$connections = null;
    }

    /**
     * Whether a media worker is set up.
     *
     * @param string $purpose See PURPOSES.
     * @return bool
     */
    public static function is_available(string $purpose = 'transcribe'): bool {
        return self::connection($purpose) !== null;
    }

    /**
     * What plugins need to know before they plan work for the media worker.
     *
     * @return array Keys extensions (list of file extensions), timeout (seconds one recording may take), and speech with
     *               maxchars (characters of one text to read aloud) and timeout (seconds it may take), and video and clip,
     *               each with timeout (seconds the making of one may take).
     */
    public static function limits(): array {
        return [
            'extensions' => openai_audio::EXTENSIONS,
            'timeout' => self::timeout(self::connection()),
            'speech' => ['maxchars' => openai_audio::MAX_INPUT, 'timeout' => self::timeout(self::connection('speak'))],
            'video' => ['timeout' => self::timeout(self::connection('render'))],
            'clip' => ['timeout' => self::timeout(self::connection('clip'))],
        ];
    }

    /**
     * Seconds a worker may take for one file.
     *
     * @param \stdClass|null $connection Decoded connection.
     * @return int
     */
    private static function timeout(?\stdClass $connection): int {
        return max(1, (int)($connection?->config['minutes'] ?? self::DEFAULT_MINUTES)) * MINSECS;
    }

    /**
     * The driver of a connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return worker_interface
     */
    public static function driver(\stdClass $connection): worker_interface {
        $config = $connection->config;
        return match ($connection->driver) {
            'openai_audio' => new openai_audio(
                (string)($config['url'] ?? ''),
                (string)($config['model'] ?? ''),
                (string)($config['apikey'] ?? ''),
                (bool)$connection->allowremote,
                self::timeout($connection),
                'conn' . $connection->id,
                (string)($config['speechmodel'] ?? ''),
                (string)($config['voices'] ?? '')
            ),
            'video_worker' => new video_worker(
                (string)($config['url'] ?? ''),
                (string)($config['apikey'] ?? ''),
                (bool)$connection->allowremote,
                'conn' . $connection->id
            ),
            'comfyui' => new comfyui(
                (string)($config['url'] ?? ''),
                (string)($config['clipmodel'] ?? ''),
                (string)($config['apikey'] ?? ''),
                (bool)$connection->allowremote,
                'conn' . $connection->id
            ),
            default => throw new \coding_exception('Unknown media driver.'),
        };
    }

    /**
     * The driver of the connection in use.
     *
     * @param string $purpose See PURPOSES.
     * @return worker_interface
     * @throws \moodle_exception When no media worker is set up.
     */
    public static function current(string $purpose = 'transcribe'): worker_interface {
        $connection = self::connection($purpose);
        if (!$connection) {
            $error = ['speak' => 'error:nospeech', 'render' => 'error:novideoworker', 'clip' => 'error:noclipworker'][$purpose]
                ?? 'error:nomedia';
            throw new \moodle_exception($error, 'local_privateai');
        }
        return self::driver($connection);
    }

    /**
     * The worker that has a video or clip, also after another connection became the first one.
     *
     * @param string $videoid Id from api::render_video() or api::make_clip(): the connection and the id at the worker.
     * @return array Driver (background_interface) and the id at the worker.
     * @throws \moodle_exception When the connection is gone or switched off.
     */
    public static function video(string $videoid): array {
        [$connectionid, $id] = explode(':', $videoid, 2) + [1 => ''];
        $connection = connections::get((int)$connectionid);
        $driver = $connection && $connection->kind === 'media' && $connection->enabled ? self::driver($connection) : null;
        if (!$driver instanceof background_interface) {
            throw new \moodle_exception('error:novideoworker', 'local_privateai');
        }
        return [$driver, $id];
    }

    /**
     * The language the administrator set for recordings.
     *
     * @return string Language code, empty to let the worker find out.
     */
    public static function default_language(): string {
        return (string)(self::connection()?->config['language'] ?? '');
    }

    /**
     * Ask a worker whether it is ready. No recording or text is sent.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array Keys ok (bool) and message (plain language, with the fix when there is a problem).
     */
    public static function check(\stdClass $connection): array {
        $c = 'local_privateai';
        try {
            $driver = self::driver($connection);
            $wanted = $driver->get_models();
            $models = $driver->list_models();
            $missing = array_diff($wanted, $models);
            if (!$missing && self::is_outdated($connection, $models)) {
                return ['ok' => false, 'message' => get_string('media:oldvideoworker', $c)];
            }
            if (!$missing) {
                return ['ok' => true, 'message' => get_string('media:ready', $c, s(implode(', ', $wanted)))];
            }
            $a = ['model' => s(implode(', ', $missing)), 'models' => s(shorten_text(implode(', ', $models), 300)) ?: '-'];
            return ['ok' => false, 'message' => get_string('media:modelmissing', $c, $a)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => self::explain($e, $connection)];
        }
    }

    /**
     * Whether a video worker is too old to show the film clips this site can make.
     *
     * @param \stdClass $connection Decoded connection.
     * @param string[] $models What the worker can do.
     * @return bool
     */
    private static function is_outdated(\stdClass $connection, array $models): bool {
        return $connection->driver === 'video_worker' && self::is_available('clip')
            && !in_array(video_worker::CLIPS, $models, true);
    }

    /**
     * Check a worker and remember the outcome on its connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array See check().
     */
    public static function test(\stdClass $connection): array {
        $result = self::check($connection);
        connections::set_status($connection->id, get_string('media:status', 'local_privateai', [
            'time' => userdate(time()), 'message' => $result['message']]));
        return $result;
    }

    /**
     * Explain an error of a media worker in plain language.
     *
     * @param \Throwable $e Error.
     * @param \stdClass $connection Decoded connection.
     * @return string
     */
    private static function explain(\Throwable $e, \stdClass $connection): string {
        $c = 'local_privateai';
        $url = (string)($connection->config['url'] ?? '');
        $code = diagnostics::code($e);
        if ($code === 'blocked') {
            $port = parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
            return get_string('media:blocked', $c, ['host' => s((string)parse_url($url, PHP_URL_HOST)), 'port' => $port]);
        }
        if ($code === 'unreachable') {
            return get_string('media:unreachable', $c);
        }
        if (str_contains(server_exception::detail_of($e), 'HTTP 404')) {
            $wrong = ['video_worker' => 'media:wrongvideoaddress', 'comfyui' => 'media:wrongclipaddress'][$connection->driver]
                ?? 'media:wrongaddress';
            return get_string($wrong, $c);
        }
        if (preg_match('/HTTP 40[13]/', server_exception::detail_of($e))) {
            return get_string('media:refused', $c);
        }
        return preg_match('/^error:(media|video|clip)/', $code) ? server_exception::detail_of($e) : diagnostics::explain($e);
    }
}
