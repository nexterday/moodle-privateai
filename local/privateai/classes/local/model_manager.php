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
use local_privateai\event\model_action_requested;
use local_privateai\helper;
use local_privateai\ollama_client;
use local_privateai\server_exception;

/**
 * Downloads, removes and chooses models on the Ollama servers this site uses.
 *
 * Downloads run in the background, see task\model_pull. The table local_privateai_modelops holds their progress, so
 * the page can be closed and opened again at any time.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_manager {
    /** @var int Waiting for the background task. */
    public const QUEUED = 0;

    /** @var int In progress. */
    public const RUNNING = 1;

    /** @var int Finished. */
    public const DONE = 2;

    /** @var int Failed. */
    public const FAILED = 3;

    /** @var int Stopped by an administrator. */
    public const CANCELLED = 4;

    /** @var string Table. */
    private const TABLE = 'local_privateai_modelops';

    /** @var int Seconds without progress after which the worker must have stopped. */
    private const STALE = 15 * MINSECS;

    /** @var int Seconds after which a waiting download means that cron does not run. */
    private const CRON_DELAY = 3 * MINSECS;

    /** @var int Seconds a finished operation stays on the page. */
    private const RECENT = 10 * MINSECS;

    /**
     * Ollama servers.
     *
     * @return string[] Name by connection id, 0 for the main AI server.
     */
    public static function servers(): array {
        $servers = [0 => get_string('conn:builtin', 'local_privateai')];
        foreach (connections::get_all('backend', true) as $id => $connection) {
            if ($connection->driver === 'ollama') {
                $servers[$id] = format_string($connection->name);
            }
        }
        return $servers;
    }

    /**
     * Client of a server.
     *
     * @param int $connectionid Connection, 0 for the main AI server.
     * @return ollama_client
     */
    public static function client(int $connectionid): ollama_client {
        $client = isset(self::servers()[$connectionid]) ? factory::get($connectionid) : null;
        if (!$client instanceof ollama_client) {
            throw new \moodle_exception('error:connectiongone', 'local_privateai');
        }
        return $client;
    }

    /**
     * Name without the default tag, as people write it.
     *
     * @param string $model Model.
     * @return string
     */
    public static function short_name(string $model): string {
        return preg_replace('/:latest$/', '', trim($model));
    }

    /**
     * Whether two names mean the same model.
     *
     * @param string $a Model.
     * @param string $b Model.
     * @return bool
     */
    public static function same(string $a, string $b): bool {
        return self::short_name($a) === self::short_name($b);
    }

    /**
     * Queue a download.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @return int Operation id. An unfinished download of the same model is used again.
     */
    public static function pull(string $model, int $connectionid = 0): int {
        global $DB;
        $model = self::clean_name($model);
        self::client($connectionid);
        foreach (self::operations($connectionid) as $operation) {
            if (self::is_active($operation) && $operation->action === 'pull' && self::same($operation->model, $model)) {
                return (int)$operation->id;
            }
        }
        $id = $DB->insert_record(self::TABLE, self::record($model, $connectionid, 'pull', self::QUEUED));
        $task = new \local_privateai\task\model_pull();
        $task->set_component('local_privateai');
        // An administrator asked for the download, so it does not wait for Night-Shift.
        $task->set_custom_data(['id' => $id, 'runnow' => true]);
        \core\task\manager::queue_adhoc_task($task);
        self::log($model, $connectionid, 'pull');
        return $id;
    }

    /**
     * Remove a model from a server.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     */
    public static function delete(string $model, int $connectionid = 0): void {
        global $DB;
        $model = self::clean_name($model);
        $client = self::client($connectionid);
        if (self::is_needed($model, $connectionid)) {
            throw new \moodle_exception('error:modelinuse', 'local_privateai', '', $model);
        }
        $client->delete($model);
        $DB->insert_record(self::TABLE, self::record($model, $connectionid, 'delete', self::DONE));
        \cache::make('local_privateai', 'models')->purge();
        self::log($model, $connectionid, 'delete');
    }

    /**
     * Stop a download.
     *
     * @param int $id Operation id.
     */
    public static function cancel(int $id): void {
        global $DB;
        $operation = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (self::is_active($operation)) {
            // The background task reads the status between two pieces of the download.
            self::update($id, ['status' => self::CANCELLED]);
            self::log($operation->model, (int)$operation->connectionid, 'cancel');
        }
    }

    /**
     * Use a model for a purpose, on this server.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @param string $purpose chat, embed or vision.
     * @return bool True when a new search index is prepared first.
     */
    public static function use_for(string $model, int $connectionid, string $purpose): bool {
        $model = self::clean_name($model);
        if (!in_array($purpose, factory::PURPOSES, true)) {
            throw new \invalid_parameter_exception('Unknown purpose.');
        }
        self::require_installed(self::client($connectionid), $model);
        $building = false;
        if ($purpose === 'embed') {
            $building = index_build::change_model($model, $connectionid);
        } else {
            self::set_route($model, $connectionid, $purpose);
        }
        self::log($model, $connectionid, 'use', $purpose);
        return $building;
    }

    /**
     * Refuse a model that is not on its server.
     *
     * @param ollama_client $client Server.
     * @param string $model Model.
     */
    public static function require_installed(ollama_client $client, string $model): void {
        if (!array_filter($client->list_models(), fn(string $name): bool => self::same($name, $model))) {
            throw new \moodle_exception('error:modelnotinstalled', 'local_privateai', '', $model);
        }
    }

    /**
     * Send the calls for a purpose to a model.
     *
     * @param string $model Model, which the caller has checked.
     * @param int $connectionid Server.
     * @param string $purpose chat or vision.
     */
    public static function set_route(string $model, int $connectionid, string $purpose): void {
        // Both or none: a setting that is fixed in config.php stops the change before it begins.
        config::require_not_forced('route_' . $purpose);
        if ($connectionid) {
            connections::set_model($connectionid, $purpose, $model);
        } else {
            self::set_config($purpose . 'model', $model);
        }
        self::set_config('route_' . $purpose, (string)$connectionid);
        factory::reset();
    }

    /**
     * What a model is used for right now.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @return string[] Purposes.
     */
    public static function uses(string $model, int $connectionid): array {
        return array_values(array_filter(factory::PURPOSES, fn(string $purpose): bool =>
            (int)config::get('route_' . $purpose, 0) === $connectionid
                && self::same(factory::get($connectionid)->get_model($purpose), $model)));
    }

    /**
     * Whether something would stop working without a model.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @return bool
     */
    public static function is_needed(string $model, int $connectionid): bool {
        $build = index_build::pending();
        if ($build && $build['connectionid'] === $connectionid && self::same($build['model'], $model)) {
            return true;
        }
        // Connected plugins can choose a server themselves, so its chat and image models count even without a site route.
        $client = factory::get($connectionid);
        return self::uses($model, $connectionid) || model_change::keeps($model, $connectionid)
            || self::same($client->get_model('chat'), $model)
            || self::same($client->get_model('vision'), $model);
    }

    /**
     * Unfinished operations of a server and those that ended a short while ago, newest first.
     *
     * @param int $connectionid Server.
     * @return \stdClass[]
     */
    public static function operations(int $connectionid): array {
        global $DB;
        // A worker that was killed cannot say so itself.
        $DB->execute(
            'UPDATE {' . self::TABLE . '} SET status = :failed, error = :error WHERE status = :running AND timemodified < :time',
            ['failed' => self::FAILED, 'error' => 'stopped', 'running' => self::RUNNING, 'time' => time() - self::STALE]
        );
        return array_values($DB->get_records_select(
            self::TABLE,
            'connectionid = :connectionid AND (status IN (:queued, :running) OR timemodified > :time)',
            ['connectionid' => $connectionid, 'queued' => self::QUEUED, 'running' => self::RUNNING,
                'time' => time() - self::RECENT],
            'id DESC',
            '*',
            0,
            20
        ));
    }

    /**
     * Whether an operation is not finished yet.
     *
     * @param \stdClass $operation Record.
     * @return bool
     */
    public static function is_active(\stdClass $operation): bool {
        return in_array((int)$operation->status, [self::QUEUED, self::RUNNING], true);
    }

    /**
     * An operation in plain language.
     *
     * @param \stdClass $operation Record.
     * @return array Keys: id, model, action, active, failed, percent, message.
     */
    public static function export(\stdClass $operation): array {
        $c = 'local_privateai';
        $status = (int)$operation->status;
        $sizes = ['done' => display_size((int)$operation->bytesdone), 'total' => display_size((int)$operation->bytestotal)];
        $message = match ($status) {
            self::QUEUED => get_string((int)$operation->timecreated < time() - self::CRON_DELAY ? 'modelop:nocron'
                : 'modelop:queued', $c),
            self::RUNNING => (int)$operation->bytestotal ? get_string('modelop:running', $c, $sizes)
                : get_string('modelop:starting', $c),
            self::DONE => get_string($operation->action === 'delete' ? 'modelop:deleted' : 'modelop:done', $c),
            self::CANCELLED => get_string('modelop:cancelled', $c),
            default => get_string('modelop:failed', $c, diagnostics::explain_code((string)$operation->error)),
        };
        return [
            'id' => (int)$operation->id,
            'model' => self::short_name($operation->model),
            'action' => $operation->action,
            'active' => self::is_active($operation),
            'failed' => $status === self::FAILED,
            'percent' => (int)$operation->progress,
            'message' => $message,
        ];
    }

    /**
     * Do the work of a queued download.
     *
     * @param int $id Operation id.
     */
    public static function run(int $id): void {
        global $DB;
        $operation = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$operation || !self::is_active($operation)) {
            return;
        }
        $connectionid = (int)$operation->connectionid;
        self::update($id, ['status' => self::RUNNING]);
        try {
            if (!self::client($connectionid)->pull($operation->model, self::progress($id))) {
                return;
            }
        } catch (\Throwable $e) {
            mtrace('local_privateai: ' . $operation->model . ' could not be downloaded: ' . server_exception::detail_of($e));
            self::update($id, ['status' => self::FAILED, 'error' => diagnostics::code($e)], true);
            return;
        }
        self::update($id, ['status' => self::DONE, 'progress' => 100, 'error' => null]);
        \cache::make('local_privateai', 'models')->purge();
        index_build::resume($operation->model, $connectionid);
    }

    /**
     * Saves the progress of a download, at most once a second, and stops it when it was cancelled.
     *
     * @param int $id Operation id.
     * @return \Closure See ollama_client::pull().
     */
    private static function progress(int $id): \Closure {
        $percent = 0;
        $saved = 0;
        return function (int $done, int $total) use ($id, &$percent, &$saved): bool {
            global $DB;
            if (time() === $saved) {
                return true;
            }
            $saved = time();
            if ((int)$DB->get_field(self::TABLE, 'status', ['id' => $id]) === self::CANCELLED) {
                return false;
            }
            // The total grows when the server starts on another file, but a bar that goes back looks broken.
            $percent = max($percent, $total ? min(99, (int)floor($done * 100 / $total)) : 0);
            self::update($id, ['progress' => $percent, 'bytesdone' => $done, 'bytestotal' => $total]);
            return true;
        };
    }

    /**
     * Check a name that somebody typed.
     *
     * @param string $model Model.
     * @return string
     */
    private static function clean_name(string $model): string {
        $model = trim($model);
        if (!preg_match('~^[a-z0-9][a-z0-9._:/-]{0,99}$~i', $model)) {
            throw new \moodle_exception('error:modelname', 'local_privateai');
        }
        return $model;
    }

    /**
     * New operation.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @param string $action pull or delete.
     * @param int $status Status.
     * @return \stdClass
     */
    private static function record(string $model, int $connectionid, string $action, int $status): \stdClass {
        return (object)['connectionid' => $connectionid, 'model' => $model, 'action' => $action, 'status' => $status,
            'progress' => 0, 'bytesdone' => 0, 'bytestotal' => 0, 'userid' => helper::actor(), 'timecreated' => time(),
            'timemodified' => time()];
    }

    /**
     * Change an operation.
     *
     * @param int $id Operation id.
     * @param array $values Fields.
     * @param bool $unlesscancelled Keep the status when it was cancelled meanwhile.
     */
    private static function update(int $id, array $values, bool $unlesscancelled = false): void {
        global $DB;
        if ($unlesscancelled && (int)$DB->get_field(self::TABLE, 'status', ['id' => $id]) === self::CANCELLED) {
            return;
        }
        $DB->update_record(self::TABLE, (object)(['id' => $id, 'timemodified' => time()] + $values));
    }

    /**
     * Save a setting and record the change in the configuration log.
     *
     * @param string $name Setting.
     * @param string $value Value.
     */
    private static function set_config(string $name, string $value): void {
        $before = (string)config::get($name, '');
        if ($before === $value || ($before === '' && $value === '0')) {
            return;
        }
        config::require_not_forced($name);
        set_config($name, $value, 'local_privateai');
        add_to_config_log($name, $before, $value, 'local_privateai');
    }

    /**
     * Log what somebody asked for.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @param string $action pull, delete, cancel, use, or a step of model_change.
     * @param string $purpose Purpose, for use.
     */
    public static function log(string $model, int $connectionid, string $action, string $purpose = ''): void {
        model_action_requested::create([
            'context' => \context_system::instance(),
            'userid' => helper::actor(),
            'other' => ['action' => $action, 'model' => $model, 'connectionid' => $connectionid, 'purpose' => $purpose],
        ])->trigger();
    }
}
