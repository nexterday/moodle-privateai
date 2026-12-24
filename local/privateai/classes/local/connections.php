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

use local_privateai\helper;

/**
 * Storage for additional AI backends, external knowledge sources, text recognition (OCR) services, media workers and the engine.
 *
 * Secrets (API keys, database passwords) are encrypted with \core\encryption before they are stored and are never
 * sent back to the browser: forms show an empty field and keep the stored value unless a new one is typed.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class connections {
    /** @var string Table. */
    public const TABLE = 'local_privateai_conns';

    /** @var string[] Config keys stored encrypted. */
    public const SECRETS = ['apikey', 'password'];

    /** @var array Drivers per kind. */
    public const DRIVERS = ['backend' => ['ollama', 'openai'], 'source' => ['rest', 'sql', 'oaipmh'],
        'ocr' => ['tesseract_http', 'vision'], 'media' => ['openai_audio', 'video_worker', 'comfyui'],
        engine::KIND => [engine::KIND]];

    /** @var string Driver of a research library. Teachers approve its papers per course, so nothing is indexed on its own. */
    public const LIBRARY = 'oaipmh';

    /**
     * Load a connection with decoded config and decrypted secrets.
     *
     * @param int $id Connection id.
     * @return \stdClass|null
     */
    public static function get(int $id): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id]);
        return $record ? self::decode($record) : null;
    }

    /**
     * All connections of a kind.
     *
     * @param string $kind backend, source, ocr, media or engine.
     * @param bool $enabledonly Only enabled ones.
     * @return \stdClass[] Keyed by id.
     */
    public static function get_all(string $kind, bool $enabledonly = false): array {
        global $DB;
        $conditions = ['kind' => $kind];
        if ($enabledonly) {
            $conditions['enabled'] = 1;
        }
        $result = [];
        foreach ($DB->get_records(self::TABLE, $conditions, 'name') as $record) {
            $result[(int)$record->id] = self::decode($record);
        }
        return $result;
    }

    /**
     * Whether a changed connection leads to another server.
     *
     * @param \stdClass $existing Stored connection.
     * @param array $config New configuration.
     * @return bool
     */
    public static function moves(\stdClass $existing, array $config): bool {
        return self::server_of($existing->config) !== self::server_of($config);
    }

    /**
     * Server of a configuration.
     *
     * @param array $config Configuration.
     * @return string
     */
    private static function server_of(array $config): string {
        $url = trim((string)(($config['endpoint'] ?? '') ?: ($config['url'] ?? '')));
        if ($url === '') {
            return \core_text::strtolower(trim((string)($config['host'] ?? ''))) . ':' . (int)($config['port'] ?? 0);
        }
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        return $scheme . '://' . strtolower($parts['host'] ?? '') . ':' . ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }

    /**
     * Create or update a connection.
     *
     * @param \stdClass $data Fields: id (optional), name, kind, driver, enabled, allowremote, config (array),
     *                        mapping (array, sources only).
     * @return int Connection id.
     */
    public static function save(\stdClass $data): int {
        global $DB;
        if (!isset(self::DRIVERS[$data->kind]) || !in_array($data->driver, self::DRIVERS[$data->kind], true)) {
            throw new \coding_exception('Unknown connection kind or driver.');
        }
        $existing = !empty($data->id) ? self::get((int)$data->id) : null;
        $config = (array)$data->config;
        foreach (self::SECRETS as $secret) {
            // An empty secret in a form submission keeps the stored one, but only for the server it was entered for.
            if (($config[$secret] ?? '') === '' && $existing && !self::moves($existing, $config)) {
                $config[$secret] = $existing->config[$secret] ?? '';
            }
            if (($config[$secret] ?? '') !== '') {
                $config[$secret] = 'enc:' . \core\encryption::encrypt((string)$config[$secret]);
            }
        }
        if (
            $existing && ($config['headers'] ?? '') !== '' && $config['headers'] === ($existing->config['headers'] ?? '')
                && self::moves($existing, $config)
        ) {
            // Headers can hold a key as well, so they do not follow to another server either.
            $config['headers'] = '';
        }
        $record = (object)[
            'name' => trim((string)$data->name),
            'kind' => $data->kind,
            'driver' => $data->driver,
            'enabled' => empty($data->enabled) ? 0 : 1,
            'allowremote' => empty($data->allowremote) ? 0 : 1,
            'config' => json_encode($config),
            'mapping' => isset($data->mapping) ? json_encode($data->mapping) : null,
            'usermodified' => helper::actor(),
            'timemodified' => time(),
        ];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record(self::TABLE, $record);
            $id = (int)$existing->id;
        } else {
            $record->timecreated = $record->timemodified;
            $record->lastsync = 0;
            $id = (int)$DB->insert_record(self::TABLE, $record);
        }
        self::trigger_updated($id, $record, $existing ? 'update' : 'create');
        if ($existing && $data->driver === self::LIBRARY && $existing->enabled !== $record->enabled) {
            \local_privateai\library\papers::reindex($id);
        }
        return $id;
    }

    /**
     * Delete a connection and, for sources, its indexed content.
     *
     * @param int $id Connection id.
     */
    public static function delete(int $id): void {
        global $DB;
        $record = self::get($id);
        if (!$record) {
            return;
        }
        if ($record->kind === 'source') {
            \local_privateai\db_manager::get_store()->delete_where(['sourcetype' => self::sourcetype($id)]);
        }
        \local_privateai\library\papers::forget_connection($id);
        index_build::forget_connection($id);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        foreach (['chat', 'vision'] as $purpose) {
            if ((int)\local_privateai\config::get('route_' . $purpose, 0) === $id) {
                set_config('route_' . $purpose, 0, 'local_privateai');
            }
        }
        self::trigger_updated($id, $record, 'delete');
    }

    /**
     * Record the outcome of a sync or test.
     *
     * @param int $id Connection id.
     * @param string $status Status text.
     * @param bool $synced Whether to update the last sync time.
     */
    public static function set_status(int $id, string $status, bool $synced = false): void {
        global $DB;
        $update = (object)['id' => $id, 'laststatus' => \core_text::substr($status, 0, 2000)];
        if ($synced) {
            $update->lastsync = time();
        }
        $DB->update_record(self::TABLE, $update);
    }

    /**
     * Choose the model a backend uses for a purpose.
     *
     * @param int $id Connection id.
     * @param string $purpose chat, embed or vision.
     * @param string $model Model.
     */
    public static function set_model(int $id, string $purpose, string $model): void {
        global $DB;
        // Only the model changes, so the stored secrets stay as they are.
        $record = $DB->get_record(self::TABLE, ['id' => $id, 'kind' => 'backend']);
        if (!$record) {
            throw new \moodle_exception('error:connectiongone', 'local_privateai');
        }
        $config = json_decode((string)$record->config, true) ?: [];
        if (($config[$purpose . 'model'] ?? '') === $model) {
            return;
        }
        $config[$purpose . 'model'] = $model;
        $DB->update_record(self::TABLE, (object)['id' => $id, 'config' => json_encode($config),
            'usermodified' => helper::actor(), 'timemodified' => time()]);
        self::trigger_updated($id, $record, 'update');
    }

    /**
     * Let the next regular run sync a knowledge source, whatever its interval says.
     *
     * @param int $id Connection id.
     */
    public static function set_due(int $id): void {
        global $DB;
        $DB->set_field(self::TABLE, 'lastsync', 0, ['id' => $id]);
    }

    /**
     * Keep the progress of a library import, or what an engine offers.
     *
     * @param int $id Connection id.
     * @param array $state Progress, see \local_privateai\library\harvester, or status of the engine.
     */
    public static function set_state(int $id, array $state): void {
        global $DB;
        $DB->set_field(self::TABLE, 'state', json_encode($state), ['id' => $id]);
    }

    /**
     * Log a change.
     *
     * @param int $id Connection id.
     * @param \stdClass $record Record with kind and driver.
     * @param string $action create, update or delete.
     */
    private static function trigger_updated(int $id, \stdClass $record, string $action): void {
        ocr::reset();
        media::reset();
        engine::reset();
        \local_privateai\event\connection_updated::create([
            'objectid' => $id,
            'context' => \context_system::instance(),
            'userid' => helper::actor(),
            'other' => ['kind' => $record->kind, 'driver' => $record->driver, 'action' => $action],
        ])->trigger();
    }

    /**
     * Source type used for chunks of a knowledge source.
     *
     * @param int $id Connection id.
     * @return string
     */
    public static function sourcetype(int $id): string {
        return 'conn_' . $id;
    }

    /**
     * Source types that only the sync of their connection refreshes: REST and SQL sources that are switched on.
     *
     * Indexing a course must not remove their passages. Papers of research libraries are indexed with the course.
     *
     * @return string[]
     */
    public static function synced_types(): array {
        global $DB;
        $select = 'kind = :kind AND enabled = 1 AND driver <> :library';
        $ids = $DB->get_fieldset_select(self::TABLE, 'id', $select, ['kind' => 'source', 'library' => self::LIBRARY]);
        return array_map(static fn($id): string => self::sourcetype((int)$id), $ids);
    }

    /**
     * Decode a record.
     *
     * @param \stdClass $record DB record.
     * @return \stdClass
     */
    private static function decode(\stdClass $record): \stdClass {
        $record->id = (int)$record->id;
        $record->enabled = (int)$record->enabled;
        $record->allowremote = (int)$record->allowremote;
        $record->lastsync = (int)$record->lastsync;
        $config = json_decode((string)$record->config, true) ?: [];
        foreach (self::SECRETS as $secret) {
            if (isset($config[$secret]) && str_starts_with((string)$config[$secret], 'enc:')) {
                try {
                    $config[$secret] = \core\encryption::decrypt(substr((string)$config[$secret], 4));
                } catch (\Throwable $e) {
                    $config[$secret] = '';
                }
            }
        }
        $record->config = $config;
        $record->mapping = $record->mapping ? (json_decode((string)$record->mapping, true) ?: []) : [];
        $record->state = json_decode((string)($record->state ?? ''), true) ?: [];
        return $record;
    }
}
