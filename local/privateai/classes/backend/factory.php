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

namespace local_privateai\backend;

use local_privateai\config;
use local_privateai\local\clients;
use local_privateai\local\connections;
use local_privateai\ollama_client;

/**
 * Picks the backend for a purpose.
 *
 * Routing order: a per-plugin route set on the Connected plugins page, then the site route for the purpose
 * (Site administration > Private AI > Connections), then the built-in Ollama server.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class factory {
    /** @var string[] Purposes. */
    public const PURPOSES = ['chat', 'embed', 'vision'];

    /** @var backend_interface[] Cache per connection id for this request. */
    private static array $cache = [];

    /**
     * Backend for a purpose.
     *
     * @param string $purpose chat, embed or vision.
     * @param string $component Calling component, for per-plugin routing.
     * @return backend_interface
     */
    public static function for_purpose(string $purpose, string $component = 'local_privateai'): backend_interface {
        $id = 0;
        // Embeddings always follow the site route, so every vector in the index comes from the same model.
        if ($purpose !== 'embed') {
            $id = clients::get_route($component);
        }
        if (!$id) {
            $id = (int)config::get('route_' . $purpose, 0);
        }
        return self::get($id);
    }

    /**
     * Backend by connection id, 0 for the built-in Ollama server.
     *
     * @param int $id Connection id.
     * @return backend_interface
     */
    public static function get(int $id): backend_interface {
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }
        $backend = null;
        if ($id) {
            $connection = connections::get($id);
            if ($connection && $connection->enabled && $connection->kind === 'backend') {
                $backend = self::from_connection($connection);
            }
        }
        return self::$cache[$id] = $backend ?? new ollama_client();
    }

    /**
     * Build a backend from a connection record.
     *
     * @param \stdClass $connection Decoded connection.
     * @return backend_interface
     */
    public static function from_connection(\stdClass $connection): backend_interface {
        $c = $connection->config;
        $models = ['chat' => $c['chatmodel'] ?? '', 'embed' => $c['embedmodel'] ?? '', 'vision' => $c['visionmodel'] ?? ''];
        $id = 'conn' . $connection->id;
        $remote = !empty($connection->allowremote);
        if ($connection->driver === 'openai') {
            return new openai_compatible((string)($c['endpoint'] ?? ''), $models, $remote, (string)($c['apikey'] ?? ''), $id);
        }
        return new ollama_client((string)($c['endpoint'] ?? ''), $models, $remote, (string)($c['apikey'] ?? ''), $id);
    }

    /**
     * Forget cached backends (tests, after settings change).
     */
    public static function reset(): void {
        self::$cache = [];
    }
}
