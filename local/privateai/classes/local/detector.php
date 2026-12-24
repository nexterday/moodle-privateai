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
use local_privateai\backend\openai_compatible;
use local_privateai\config;
use local_privateai\ollama_client;

/**
 * Finds out what the setup wizard can know by itself: the hardware of this server and AI servers close to it.
 *
 * Hardware is read from /proc, nothing is executed. AI servers are looked for at a short, fixed list of local
 * addresses. When Moodle's HTTP security settings block an address, the detector only checks whether something
 * listens there and sends no request, so the wizard can offer to allow it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class detector {
    /** @var string The AI server answered. */
    public const READY = 'ready';

    /** @var string Something listens, but Moodle blocks requests to it. */
    public const BLOCKED = 'blocked';

    /** @var array[] Kind and address of the places where AI servers usually answer. */
    private const CANDIDATES = [
        ['ollama', 'http://127.0.0.1:11434'],
        ['ollama', 'http://host.docker.internal:11434'],
        ['ollama', 'http://ollama:11434'],
        ['ollama', 'http://172.17.0.1:11434'],
        ['openai', 'http://127.0.0.1:8000/v1'],
        ['openai', 'http://127.0.0.1:8080/v1'],
        ['openai', 'http://host.docker.internal:8000/v1'],
        ['openai', 'http://host.docker.internal:8080/v1'],
    ];

    /** @var int Seconds to wait for a connection. */
    private const CONNECT_TIMEOUT = 1;

    /** @var \Closure Tells whether something listens: fn(string $host, int $port): bool. */
    private \Closure $listens;

    /**
     * Constructor.
     *
     * @param string $root Folder that holds proc and sys, for tests.
     * @param \Closure|null $listens Replacement for the connection check, for tests.
     */
    public function __construct(
        /** @var string Folder that holds proc and sys. */
        private readonly string $root = '',
        ?\Closure $listens = null
    ) {
        // With a stand-in for the AI server, tests must not depend on what else runs near the test site.
        $this->listens = $listens ?? (transport::get_mock() ? static fn(): bool => false : self::listens(...));
    }

    /**
     * Hardware of the server that runs Moodle, within the limits of its container.
     *
     * @return array Keys cores and memory (GB), 0 when unknown.
     */
    public function hardware(): array {
        $cores = (int)preg_match_all('/^processor\s*:/m', $this->read('/proc/cpuinfo'));
        if (preg_match('/^(\d+) (\d+)/', $this->read('/sys/fs/cgroup/cpu.max'), $m) && (int)$m[2] > 0) {
            $limit = max(1, (int)ceil((int)$m[1] / (int)$m[2]));
            $cores = $cores ? min($cores, $limit) : $limit;
        }
        $bytes = preg_match('/^MemTotal:\s*(\d+) kB/m', $this->read('/proc/meminfo'), $m) ? (int)$m[1] * 1024 : 0;
        $limit = trim($this->read('/sys/fs/cgroup/memory.max'));
        if ($bytes && ctype_digit($limit)) {
            $bytes = min($bytes, (int)$limit);
        }
        return ['cores' => $cores, 'memory' => (int)round($bytes / 1024 ** 3)];
    }

    /**
     * AI servers near this server, the configured one first.
     *
     * @return array[] Keys: kind (ollama or openai), url, status (READY or BLOCKED), version, models, gpu.
     */
    public function servers(): array {
        $found = [];
        $seen = [];
        foreach (array_merge([['ollama', config::endpoint()]], self::CANDIDATES) as [$kind, $url]) {
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $server = $this->probe($kind, $url);
            if ($server) {
                $found[] = $server;
            }
        }
        return $found;
    }

    /**
     * The hardware profile that fits.
     *
     * @param array $hardware From hardware().
     * @param array[] $servers From servers().
     * @return string Profile key, empty when nothing is known.
     */
    public static function recommend(array $hardware, array $servers): string {
        if (array_filter($servers, fn(array $server): bool => $server['gpu'])) {
            return 'gpu';
        }
        // The system keeps some memory for itself, so a 16 GB machine reports a little less.
        return match (true) {
            $hardware['memory'] <= 0 => '',
            $hardware['memory'] < 14 => 'tiny',
            $hardware['memory'] < 28 => 'small',
            default => 'standard',
        };
    }

    /**
     * Look at one address.
     *
     * @param string $kind ollama or openai.
     * @param string $url Address.
     * @return array|null See servers(), null when no AI server answers.
     */
    private function probe(string $kind, string $url): ?array {
        try {
            $address = base::validate_local_endpoint($url);
        } catch (\moodle_exception $e) {
            return null;
        }
        $port = (int)(parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80));
        if (!($this->listens)($address, $port)) {
            return null;
        }
        $server = ['kind' => $kind, 'url' => $url, 'status' => self::READY, 'version' => '', 'models' => 0, 'gpu' => false];
        if (http_security::is_blocked($url)) {
            return ['status' => self::BLOCKED] + $server;
        }
        try {
            if ($kind === 'openai') {
                return ['models' => count((new openai_compatible($url))->list_models())] + $server;
            }
            $client = new ollama_client($url);
            return [
                'version' => $client->version(),
                'models' => count($client->list_models()),
                'gpu' => $client->uses_gpu(),
            ] + $server;
        } catch (\Throwable $e) {
            // Another service uses this port.
            return null;
        }
    }

    /**
     * Read a small system file.
     *
     * @param string $path Path.
     * @return string Content, empty when it cannot be read.
     */
    private function read(string $path): string {
        $file = $this->root . $path;
        // The open_basedir setting of PHP may hide these files, which is fine.
        return @is_readable($file) ? (string)@file_get_contents($file, false, null, 0, 1024 * 1024) : '';
    }

    /**
     * Whether something accepts connections.
     *
     * @param string $host Host.
     * @param int $port Port.
     * @return bool
     */
    private static function listens(string $host, int $port): bool {
        if ($host === 'host.docker.internal' && !gethostbynamel($host)) {
            return false;
        }
        $address = str_contains($host, ':') ? '[' . $host . ']' : $host;
        $socket = @stream_socket_client('tcp://' . $address . ':' . $port, $code, $message, self::CONNECT_TIMEOUT);
        if (!$socket) {
            return false;
        }
        fclose($socket);
        return true;
    }
}
