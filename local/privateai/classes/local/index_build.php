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

use local_privateai\backend\backend_interface;
use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\indexer;
use local_privateai\server_exception;
use local_privateai\store\pgvector_store;
use local_privateai\task\index_drop;
use local_privateai\task\index_rebuild;

/**
 * Prepares a new search index next to the one that answers questions, and swaps them when the new one is complete.
 *
 * Vectors of different models cannot be compared, so a new search model needs a complete new index. Until that is
 * ready, the settings keep the old model and every search reads the old build. The build number (generation), the model,
 * its server and its vector size change together in swap().
 *
 * The state of the build is one JSON setting. It is always read past the cache and written under a lock, because the
 * background task, the web page and the scheduled task all change it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class index_build {
    /** @var string Waiting for the background task. */
    public const QUEUED = 'queued';

    /** @var string Content is being indexed. */
    public const RUNNING = 'running';

    /** @var string The AI server or the vector database does not answer; the task tries again. */
    public const WAITING = 'waiting';

    /** @var string Stopped for good; the old index stays. */
    public const FAILED = 'failed';

    /** @var int Seconds before the old build is deleted, so requests that already read it can finish. */
    private const DROP_DELAY = 5 * MINSECS;

    /** @var string Setting that holds the state. */
    private const STATE = 'indexbuild';

    /**
     * Use another search model.
     *
     * Without indexed content the change applies at once, otherwise a new index is prepared in the background.
     *
     * @param string $model Model.
     * @param int $connectionid Connection that serves it, 0 for the main AI server.
     * @param int $dims Vector dimensions, 0 when unknown. A background build measures them.
     * @return bool True when a new index is being prepared.
     */
    public static function change_model(string $model, int $connectionid = 0, int $dims = 0): bool {
        $dims = model_catalogue::dims($model) ?: $dims;
        $wanted = self::pending();
        if ($wanted && self::matches($wanted, $model, $connectionid)) {
            return true;
        }
        if (self::matches(self::current(), $model, $connectionid) && (!$dims || $dims === config::embedding_dims())) {
            // Back to the model in use: a build for another model is no longer wanted.
            self::cancel();
            return false;
        }
        // An external table needs the size of the vectors, and only a build measures it.
        if (self::has_content() || (!$dims && config::backend() === 'external')) {
            self::start($model, $connectionid);
            return true;
        }
        self::require_changeable($model, $connectionid);
        self::cancel();
        self::apply(self::next_generation(), $model, $connectionid, $dims ?: config::embedding_dims());
        return false;
    }

    /**
     * Use another search model on the main AI server. While a connection serves the search, only the setting changes.
     *
     * @param string $model Model.
     * @param int $dims Vector dimensions, 0 when unknown.
     * @return bool True when a new index is being prepared.
     */
    public static function change_main_model(string $model, int $dims = 0): bool {
        $route = (int)config::get('route_embed', 0);
        $target = self::pending()['connectionid'] ?? $route;
        if ($target && $route) {
            set_config('embedmodel', $model, 'local_privateai');
            return false;
        }
        if ($target && model_manager::same($model, config::embed_model())) {
            // The index is moving to a connection, and nobody asked to stop that.
            return true;
        }
        return self::change_model($model, 0, $dims);
    }

    /**
     * Use another vector size. A build in progress measures the size itself.
     *
     * @param int $dims Vector dimensions.
     */
    public static function change_dims(int $dims): void {
        if (!self::pending()) {
            ['model' => $model, 'connectionid' => $connectionid] = self::current();
            self::change_model($model, $connectionid, $dims);
        }
    }

    /**
     * Let a connection serve the search, or stop it from doing so.
     *
     * @param int $connectionid Connection.
     * @param bool $use Whether it should serve the search.
     * @param string $model Its search model.
     */
    public static function route(int $connectionid, bool $use, string $model): void {
        if ($use) {
            self::change_model($model ?: config::embed_model(), $connectionid);
        } else if ((int)config::get('route_embed', 0) === $connectionid) {
            self::change_model(config::embed_model());
        } else if ((self::pending()['connectionid'] ?? 0) === $connectionid) {
            self::cancel();
        }
    }

    /**
     * Stop using a connection for the search before it is deleted.
     *
     * @param int $connectionid Connection.
     */
    public static function forget_connection(int $connectionid): void {
        if ((self::get()['connectionid'] ?? 0) === $connectionid) {
            self::cancel();
        }
        if ((int)config::get('route_embed', 0) !== $connectionid) {
            return;
        }
        self::require_changeable(config::embed_model(), 0);
        set_config('route_embed', 0, 'local_privateai');
        factory::reset();
        if (self::has_content()) {
            // The main AI server cannot search the vectors of the deleted one.
            self::start();
        }
    }

    /**
     * Prepare a new index. A build that is already going on is replaced.
     *
     * @param string|null $model Model, null for the one in use.
     * @param int $connectionid Connection that serves the model, ignored without a model.
     */
    public static function start(?string $model = null, int $connectionid = 0): void {
        if ($model === null) {
            ['model' => $model, 'connectionid' => $connectionid] = self::current();
        }
        self::require_changeable($model, $connectionid);
        self::locked(fn() => self::write([
            'generation' => self::next_generation(),
            'model' => $model,
            'connectionid' => $connectionid,
            'dims' => 0,
            'storage' => self::storage(),
            'cursor' => 0,
            'done' => 0,
            'total' => 0,
            'skipped' => 0,
            'status' => self::QUEUED,
            'error' => '',
            'started' => time(),
        ]));
        self::ensure_queued();
    }

    /**
     * Stop the build. The index in use stays as it is.
     */
    public static function cancel(): void {
        if (!self::get()) {
            return;
        }
        self::locked(fn() => self::write(null));
        self::queue_drop(0);
    }

    /**
     * State of the build.
     *
     * @return array|null Keys: generation, model, connectionid, dims (0 until measured), storage, cursor, done, total,
     *                    skipped, status, error, started. Null when no build is going on.
     */
    public static function get(): ?array {
        global $DB;
        $value = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_privateai', 'name' => self::STATE]);
        $state = $value ? json_decode($value, true) : null;
        return is_array($state) ? $state : null;
    }

    /**
     * State of a build that did not fail.
     *
     * @return array|null See get().
     */
    public static function pending(): ?array {
        $state = self::get();
        return $state && $state['status'] !== self::FAILED ? $state : null;
    }

    /**
     * Whether the index in use holds anything.
     *
     * @return bool Also true when the external database cannot be asked, so its content is never given up by mistake.
     */
    public static function has_content(): bool {
        $store = db_manager::get_store();
        return (config::backend() === 'external' && !$store instanceof pgvector_store) || !$store->is_empty();
    }

    /**
     * Save progress, unless the build was cancelled or replaced meanwhile.
     *
     * @param int $generation Build the caller works on.
     * @param array $changes Changed keys.
     * @return bool False when the caller has to stop.
     */
    public static function update(int $generation, array $changes): bool {
        return self::locked(function () use ($generation, $changes): bool {
            $state = self::get();
            if (!$state || $state['generation'] !== $generation || $state['status'] === self::FAILED) {
                return false;
            }
            self::write($changes + $state);
            return true;
        });
    }

    /**
     * Search model in use and the connection that serves it.
     *
     * @return array Keys model and connectionid.
     */
    public static function current(): array {
        $connectionid = (int)config::get('route_embed', 0);
        return [
            'model' => factory::for_purpose('embed')->get_model('embed') ?: config::embed_model(),
            'connectionid' => $connectionid,
        ];
    }

    /**
     * Embedding backend of a build.
     *
     * @param array $state State.
     * @return backend_interface
     */
    public static function client(array $state): backend_interface {
        $id = (int)$state['connectionid'];
        $connection = $id ? connections::get($id) : null;
        if ($id && (!$connection || !$connection->enabled)) {
            throw new \moodle_exception('error:connectiongone', 'local_privateai');
        }
        return factory::get($id);
    }

    /**
     * Repeat a change of course content in the build, so it is up to date when it takes over.
     *
     * @param callable $change Receives the indexer of the build.
     */
    public static function mirror(callable $change): void {
        $state = self::get();
        if (!$state || !$state['dims'] || $state['status'] === self::FAILED || $state['storage'] !== self::storage()) {
            return;
        }
        try {
            $change(new indexer(
                db_manager::get_build_store($state['generation'], $state['dims']),
                self::client($state),
                $state['model']
            ));
        } catch (\Throwable $e) {
            // The index in use is up to date, and the next regular run corrects the new one after the swap.
            mtrace('local_privateai: the new index could not be updated: ' . server_exception::detail_of($e));
        }
    }

    /**
     * Let the build answer questions from now on.
     *
     * @param int $generation Build.
     * @return bool False when it was cancelled or replaced meanwhile.
     */
    public static function swap(int $generation): bool {
        $previous = config::generation();
        $state = self::locked(function () use ($generation): ?array {
            $state = self::get();
            if (!$state || $state['generation'] !== $generation || $state['status'] === self::FAILED) {
                return null;
            }
            self::apply($generation, $state['model'], (int)$state['connectionid'], (int)$state['dims'], true);
            return $state;
        });
        if (!$state) {
            return false;
        }
        self::queue_drop(self::DROP_DELAY);
        \local_privateai\event\index_generation_swapped::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'other' => ['automatic' => true, 'generation' => $generation, 'previous' => $previous, 'model' => $state['model']],
        ])->trigger();
        return true;
    }

    /**
     * Queue the background task when a build has none, for example after a worker was restarted.
     */
    public static function ensure_queued(): void {
        $state = self::pending();
        if ($state && !self::tasks($state['generation'])) {
            self::queue($state['generation']);
        }
    }

    /**
     * Go on at once with a build that waits, for example because its model was downloaded.
     *
     * @param string $model Model that is available now.
     * @param int $connectionid Connection that serves it.
     */
    public static function resume(string $model, int $connectionid): void {
        $state = self::pending();
        if ($state && $state['status'] === self::WAITING && self::matches($state, $model, $connectionid)) {
            self::queue($state['generation']);
        }
    }

    /**
     * Delete every build that neither answers questions nor is being prepared.
     */
    public static function drop_old(): void {
        global $DB;
        // Read past the cache: a wrong answer here would delete the index in use.
        $active = (int)$DB->get_field('config_plugins', 'value', ['plugin' => 'local_privateai', 'name' => 'activegeneration']);
        $state = self::get();
        db_manager::drop_generations_except($state ? [$active, (int)$state['generation']] : [$active]);
    }

    /**
     * Fingerprint of the place where the index is stored.
     *
     * @return string
     */
    public static function storage(): string {
        if (config::backend() !== 'external') {
            return 'moodle';
        }
        return sha1(json_encode([config::get('ext_host'), config::get('ext_port'), config::get('ext_dbname'),
            config::get('ext_prefix'), config::get('tsconfig', 'simple')]));
    }

    /**
     * Progress for the pages.
     *
     * @return array Keys: active, failed, percent, title, message.
     */
    public static function export(): array {
        $state = self::get();
        if (!$state) {
            return ['active' => false, 'failed' => false, 'percent' => 0, 'title' => '', 'message' => ''];
        }
        $c = 'local_privateai';
        $failed = $state['status'] === self::FAILED;
        $message = match ($state['status']) {
            self::QUEUED => get_string(config::is_enabled() ? 'build:queued' : 'build:off', $c),
            self::RUNNING => get_string('build:running', $c, ['done' => $state['done'], 'total' => $state['total']]),
            self::WAITING => get_string('build:waiting', $c, diagnostics::explain_code($state['error'])),
            default => get_string('build:failed', $c, diagnostics::explain_code($state['error'])),
        };
        return [
            'active' => !$failed,
            'failed' => $failed,
            // The last step, knowledge sources and the swap, still follows the courses.
            'percent' => $state['total'] ? min(99, (int)floor($state['done'] * 100 / $state['total'])) : 0,
            'title' => get_string('build:title', $c, $state['model']),
            'message' => $message,
        ];
    }

    /**
     * Refuse a change that config.php would undo, which would leave vectors and model out of step.
     *
     * @param string $model Model.
     * @param int $connectionid Connection.
     */
    private static function require_changeable(string $model, int $connectionid): void {
        if (!$connectionid && $model !== config::embed_model()) {
            config::require_not_forced('embedmodel');
        }
        if ($connectionid !== (int)config::get('route_embed', 0)) {
            config::require_not_forced('route_embed');
        }
    }

    /**
     * Whether a build or the index in use has this model of this server.
     *
     * @param array $state Keys model and connectionid.
     * @param string $model Model.
     * @param int $connectionid Connection.
     * @return bool
     */
    private static function matches(array $state, string $model, int $connectionid): bool {
        return $state['connectionid'] === $connectionid && model_manager::same($state['model'], $model);
    }

    /**
     * Number of the next build. Numbers are never used twice, so rows of a cancelled build cannot show up again.
     *
     * @return int
     */
    private static function next_generation(): int {
        global $DB;
        $last = (int)$DB->get_field('config_plugins', 'value', ['plugin' => 'local_privateai', 'name' => 'lastgeneration']);
        $next = max($last, config::generation()) + 1;
        set_config('lastgeneration', $next, 'local_privateai');
        return $next;
    }

    /**
     * Make a build the one in use, together with everything that belongs to it.
     *
     * @param int $generation Build.
     * @param string $model Model.
     * @param int $connectionid Connection.
     * @param int $dims Vector dimensions.
     * @param bool $finish Whether this ends the build in progress.
     */
    private static function apply(int $generation, string $model, int $connectionid, int $dims, bool $finish = false): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        if ($connectionid) {
            connections::set_model($connectionid, 'embed', $model);
        } else {
            set_config('embedmodel', $model, 'local_privateai');
        }
        set_config('route_embed', $connectionid, 'local_privateai');
        set_config('embeddingdims', $dims, 'local_privateai');
        set_config('activegeneration', $generation, 'local_privateai');
        set_config('needsrebuild', 0, 'local_privateai');
        set_config('indexcursor', 0, 'local_privateai');
        if ($finish) {
            self::write(null);
        }
        $transaction->allow_commit();
        // Another request may have cached the old values between the first change and the commit.
        \cache_helper::invalidate_by_definition('core', 'config', [], 'local_privateai');
        \cache_helper::invalidate_by_event('local_privateai_modelchanged', [0]);
        factory::reset();
        db_manager::reset();
    }

    /**
     * Save or clear the state.
     *
     * @param array|null $state State.
     */
    private static function write(?array $state): void {
        if ($state === null) {
            unset_config(self::STATE, 'local_privateai');
            return;
        }
        set_config(self::STATE, json_encode($state), 'local_privateai');
    }

    /**
     * Run a change of the state on its own.
     *
     * @param callable $change Change.
     * @return mixed Its result.
     */
    private static function locked(callable $change): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('indexbuild', 10);
        if (!$lock) {
            throw new \moodle_exception('error:generic', 'local_privateai');
        }
        try {
            return $change();
        } finally {
            $lock->release();
        }
    }

    /**
     * Queue the task that works on the build, unless one is going to start by then anyway.
     *
     * @param int $generation Build.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $generation, int $delay = 0): void {
        $time = time() + $delay;
        // The running task does not count, because it queues the next one just before it ends.
        if (array_filter(self::tasks($generation, true), fn($task): bool => $task->get_next_run_time() <= $time)) {
            return;
        }
        $task = new index_rebuild();
        $task->set_component('local_privateai');
        $task->set_custom_data(['generation' => $generation]);
        if ($delay) {
            // Without a time the task is due at once. The current second would only be due in the next one.
            $task->set_next_run_time($time);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Tasks of a build.
     *
     * @param int $generation Build.
     * @param bool $waitingonly Without those that are running.
     * @return \core\task\adhoc_task[]
     */
    private static function tasks(int $generation, bool $waitingonly = false): array {
        return array_filter(
            \core\task\manager::get_adhoc_tasks(index_rebuild::class, false, $waitingonly),
            fn($task): bool => ($task->get_custom_data()->generation ?? 0) === $generation
        );
    }

    /**
     * Queue the task that deletes old builds.
     *
     * @param int $delay Seconds to wait.
     */
    private static function queue_drop(int $delay): void {
        $task = new index_drop();
        $task->set_component('local_privateai');
        $task->set_next_run_time(time() + $delay);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Refuse vectors that the storage cannot index.
     *
     * @param int $dims Vector dimensions.
     */
    public static function require_storable(int $dims): void {
        if ($dims < 1 || (config::backend() === 'external' && $dims > pgvector_store::MAX_DIMS)) {
            throw new \moodle_exception('error:dimsunsupported', 'local_privateai', '', $dims);
        }
        if ($dims !== config::embedding_dims()) {
            config::require_not_forced('embeddingdims');
        }
    }
}
