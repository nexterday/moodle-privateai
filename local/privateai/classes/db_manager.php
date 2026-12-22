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

namespace local_privateai;

use local_privateai\store\moodle_store;
use local_privateai\store\pgvector_store;
use local_privateai\store\store_interface;

/**
 * Picks and connects the storage backend.
 *
 * With the "external" backend the plugin connects to a standalone PostgreSQL database with pgvector and creates its
 * table there on first use. If that database cannot be reached, search falls back to the portable store in the
 * Moodle database so the assistant keeps working (with whatever the portable store holds) and the diagnostics page
 * reports the problem.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class db_manager {
    /** @var store_interface|null Store for this request. */
    private static ?store_interface $store = null;

    /** @var \moodle_database|null External connection for this request. */
    private static ?\moodle_database $external = null;

    /** @var string|null Last connection error, for diagnostics. */
    private static ?string $lasterror = null;

    /**
     * The store that answers questions.
     *
     * @return store_interface
     */
    public static function get_store(): store_interface {
        if (self::$store !== null) {
            return self::$store;
        }
        if (config::backend() === 'external') {
            try {
                $store = new pgvector_store(self::get_external_db(), config::generation());
                // Provision once per configuration rather than on every request.
                $signature = self::signature();
                if (config::get('ext_provisioned') !== $signature) {
                    $store->provision(config::embedding_dims(), (string)config::get('tsconfig', 'simple'));
                    set_config('ext_provisioned', $signature, config::COMPONENT);
                }
                return self::$store = $store;
            } catch (\Throwable $e) {
                self::$lasterror = $e->getMessage();
                debugging('local_privateai: external vector database unavailable, using the Moodle database: '
                    . $e->getMessage(), DEBUG_NORMAL);
            }
        }
        return self::$store = new moodle_store(config::generation());
    }

    /**
     * The store of an index build that is being prepared. Unlike get_store() it never falls back to another database,
     * because a build must end up where it is going to be searched.
     *
     * @param int $generation Build.
     * @param int $dims Vector dimensions of its model.
     * @return store_interface
     * @throws \moodle_exception When the external database cannot be reached.
     */
    public static function get_build_store(int $generation, int $dims): store_interface {
        if (config::backend() !== 'external') {
            return new moodle_store($generation);
        }
        $store = new pgvector_store(self::get_external_db(), $generation);
        $store->provision($dims, (string)config::get('tsconfig', 'simple'));
        return $store;
    }

    /**
     * Delete index builds that are no longer needed.
     *
     * @param int[] $keep Builds that stay.
     */
    public static function drop_generations_except(array $keep): void {
        (new moodle_store())->drop_generations_except($keep);
        if (config::backend() === 'external') {
            (new pgvector_store(self::get_external_db()))->drop_generations_except($keep);
        }
    }

    /**
     * Fingerprint of the settings that shape the external table.
     *
     * @return string
     */
    public static function signature(): string {
        return sha1(json_encode([config::get('ext_host'), config::get('ext_port'), config::get('ext_dbname'),
            config::get('ext_prefix'), config::embedding_dims(), config::get('tsconfig', 'simple'), config::generation()]));
    }

    /**
     * Connect to the external PostgreSQL database.
     *
     * @return \moodle_database
     * @throws \moodle_exception When the connection fails.
     */
    public static function get_external_db(): \moodle_database {
        if (self::$external !== null) {
            return self::$external;
        }
        $db = \moodle_database::get_driver_instance('pgsql', 'native', true);
        if (!$db->driver_installed()) {
            throw new \moodle_exception('error:pgsqlmissing', 'local_privateai');
        }
        $prefix = preg_replace('/[^a-z0-9_]/', '', strtolower((string)config::get('ext_prefix', 'mdl_')));
        $db->connect(
            (string)config::get('ext_host', '127.0.0.1'),
            (string)config::get('ext_user', ''),
            (string)config::get('ext_pass', ''),
            (string)config::get('ext_dbname', 'moodle_vectors'),
            $prefix,
            ['dbport' => (int)config::get('ext_port', 5432), 'connecttimeout' => 5],
        );
        // Better recall when results are filtered by course after the approximate index scan.
        try {
            $db->execute('SET hnsw.ef_search = 200');
            $db->execute('SET hnsw.iterative_scan = relaxed_order');
        } catch (\dml_exception $e) {
            // Older pgvector versions do not know iterative scans; the default behaviour is fine.
            unset($e);
        }
        return self::$external = $db;
    }

    /**
     * Last external connection error.
     *
     * @return string|null
     */
    public static function get_last_error(): ?string {
        return self::$lasterror;
    }

    /**
     * Forget cached connections, after settings change and in tests.
     */
    public static function reset(): void {
        if (self::$external !== null) {
            self::$external->dispose();
        }
        self::$store = null;
        self::$external = null;
        self::$lasterror = null;
    }

    /**
     * Use a specific store for the rest of the request (tests and CLI tools).
     *
     * @param store_interface|null $store Store, or null to reset.
     */
    public static function set_store(?store_interface $store): void {
        self::$store = $store;
    }

    /**
     * Drop the external tables on uninstall.
     */
    public static function drop_external_storage(): void {
        if (config::backend() !== 'external' || !config::get('ext_user')) {
            return;
        }
        (new pgvector_store(self::get_external_db()))->drop_generations_except([]);
        self::reset();
    }

    /**
     * Check the external database and return a report for the diagnostics page.
     *
     * @return array Keys: ok (bool), message (string), dims (int).
     */
    public static function check_external(): array {
        try {
            $store = new pgvector_store(self::get_external_db(), config::generation());
            $store->provision(config::embedding_dims(), (string)config::get('tsconfig', 'simple'));
            set_config('ext_provisioned', self::signature(), config::COMPONENT);
            $dims = $store->get_table_dims();
            if ($dims !== config::embedding_dims()) {
                return ['ok' => false, 'dims' => $dims,
                    'message' => get_string('diag:dimsmismatch', 'local_privateai', ['table' => $dims,
                        'setting' => config::embedding_dims()])];
            }
            return ['ok' => true, 'dims' => $dims, 'message' => get_string('diag:externalok', 'local_privateai')];
        } catch (\Throwable $e) {
            return ['ok' => false, 'dims' => 0, 'message' => $e->getMessage()];
        }
    }
}
