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

namespace tool_privateai_tune\local;

use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\engine\client;
use local_privateai\local\connections;
use local_privateai\local\engine;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;
use local_privateai\server_exception;
use tool_privateai_tune\event\run_changed;

/**
 * Trainings: ordered here, done by the engine, put on the AI server by the administrator.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class runs {
    /** @var string Table. */
    public const TABLE = 'tool_privateai_tune_run';

    /** @var string Capability to train models. */
    public const CAPABILITY = 'tool/privateai_tune:manage';

    /** @var string[] States in which the engine still works. */
    private const OPEN = ['queued', 'working'];

    /** @var string[] Errors after which a training is tried again five minutes later. */
    private const TEMPORARY = ['error:engineunreachable', 'error:enginebusy', 'error:noengine', 'error:locked'];

    /** @var int Longest instruction, as in the engine. */
    public const MAX_INSTRUCTION = 2000;

    /**
     * Page of the studio.
     *
     * @param array $params Parameters.
     * @return \moodle_url
     */
    public static function url(array $params = []): \moodle_url {
        return new \moodle_url('/admin/tool/privateai_tune/index.php', $params);
    }

    /**
     * All trainings, the newest first.
     *
     * @return \stdClass[]
     */
    public static function get_all(): array {
        global $DB;
        return $DB->get_records(self::TABLE, null, 'timecreated DESC, id DESC');
    }

    /**
     * A training.
     *
     * @param int $id Training.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Whether a text can be the name of a model. It becomes part of a command.
     *
     * @param string $name Text.
     * @return bool
     */
    public static function is_name(string $name): bool {
        return (bool)preg_match('/^[a-z0-9][a-z0-9._-]{1,59}$/D', $name);
    }

    /**
     * Order a training. The task starts it, so it can wait for the night.
     *
     * @param string $name Name of the new model.
     * @param string $base Model of the engine it starts from.
     * @param int[] $courseids Courses with examples.
     * @param string $instruction What the model is told before each question.
     * @return int Id.
     */
    public static function order(string $name, string $base, array $courseids, string $instruction = ''): int {
        global $DB, $USER;
        require_capability(self::CAPABILITY, \context_system::instance());
        $courseids = array_values(array_intersect(array_map('intval', $courseids), array_keys(pairs::counts())));
        $isused = $DB->record_exists(self::TABLE, ['name' => $name]);
        if (!self::is_name($name) || $isused || !in_array($base, engine::tuning()['bases'], true) || !$courseids) {
            throw new \invalid_parameter_exception('Name, model or courses are wrong.');
        }
        $id = (int)$DB->insert_record(self::TABLE, (object)[
            'name' => $name,
            'base' => $base,
            'courses' => json_encode($courseids),
            'instruction' => \core_text::substr(trim($instruction), 0, self::MAX_INSTRUCTION),
            'connectionid' => (int)engine::connection()->id,
            'status' => 'waiting',
            'usermodified' => (int)$USER->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        self::log($id, 'order');
        return $id;
    }

    /**
     * Start waiting trainings when heavy work may run, and ask how far the others are.
     */
    public static function follow_all(): void {
        global $DB;
        if (!node_guard::is_allowed_worker()) {
            return;
        }
        $maystart = config::is_enabled() && !policy::is_paused() && schedule_guard::is_open();
        foreach ($DB->get_records_list(self::TABLE, 'status', ['waiting', ...self::OPEN], 'timecreated, id') as $run) {
            try {
                if ($run->status !== 'waiting') {
                    self::follow($run);
                } else if ($maystart) {
                    self::with_lock((int)$run->id, static fn() => self::start((int)$run->id));
                }
            } catch (\Throwable $e) {
                // An engine that does not answer now may do so in five minutes. A refusal is final.
                mtrace('tool_privateai_tune: ' . get_class($e) . ' ' . ($e->errorcode ?? ''));
                $istemporary = in_array($e->errorcode ?? '', self::TEMPORARY, true);
                if ($run->status === 'waiting' && !$istemporary) {
                    self::update($run, ['status' => 'failed', 'error' => server_exception::detail_of($e)]);
                }
            }
        }
    }

    /**
     * Send the examples to the engine. Whether this is still wanted and allowed is looked up again.
     *
     * @param int $id Training.
     */
    private static function start(int $id): void {
        global $DB;
        $run = $DB->get_record(self::TABLE, ['id' => $id, 'status' => 'waiting']);
        if (!$run) {
            return;
        }
        if (!has_capability(self::CAPABILITY, \context_system::instance(), (int)$run->usermodified)) {
            self::update($run, ['status' => 'failed', 'error' => get_string('error:noright', pairs::COMPONENT)]);
            return;
        }
        if (empty(connections::get((int)$run->connectionid)?->enabled)) {
            throw new \moodle_exception('error:noengine', 'local_privateai');
        }
        [$list, $skipped] = pairs::for_training((array)json_decode($run->courses, true));
        $limits = engine::tuning();
        if (count($list) < $limits['least']) {
            $error = get_string('error:toofew', pairs::COMPONENT, ['least' => $limits['least'], 'found' => count($list)]);
            self::update($run, ['status' => 'failed', 'skipped' => $skipped, 'error' => $error]);
            return;
        }
        if (count($list) > $limits['most']) {
            $error = get_string('error:toomuch', pairs::COMPONENT, ['most' => $limits['most'], 'found' => count($list)]);
            self::update($run, ['status' => 'failed', 'skipped' => $skipped, 'error' => $error]);
            return;
        }
        if (!$run->engineid) {
            // Known before the request: when the answer gets lost, the next try does not order a second training.
            $run->engineid = bin2hex(random_bytes(16));
            self::update($run, ['engineid' => $run->engineid]);
        }
        self::client($run)->start_training(['id' => $run->engineid, 'base' => $run->base, 'pairs' => $list,
            'instruction' => (string)$run->instruction]);
        self::update($run, ['status' => 'queued', 'skipped' => $skipped]);
    }

    /**
     * Do something while nobody else starts or deletes the same training.
     *
     * @param int $id Training.
     * @param callable $do What to do.
     */
    private static function with_lock(int $id, callable $do): void {
        $lock = \core\lock\lock_config::get_lock_factory(pairs::COMPONENT)->get_lock("run$id", 5);
        if (!$lock) {
            throw new \moodle_exception('error:locked', pairs::COMPONENT);
        }
        try {
            $do();
        } finally {
            $lock->release();
        }
    }

    /**
     * Ask the engine how far a training is.
     *
     * @param \stdClass $run Training.
     */
    private static function follow(\stdClass $run): void {
        $state = self::client($run)->training((string)$run->engineid);
        if (!$state) {
            self::update($run, ['status' => 'failed', 'error' => get_string('error:enginetraining', 'local_privateai')]);
            return;
        }
        self::update($run, ['status' => $state['status'], 'progress' => $state['progress'], 'error' => $state['error'],
            'folder' => $state['folder'], 'report' => json_encode($state['report'])]);
    }

    /**
     * Look for a finished model on the AI server.
     *
     * @param int $id Training.
     * @return bool Whether it is there.
     */
    public static function find_model(int $id): bool {
        $run = self::get($id);
        if (!in_array($run->status, ['done', 'ready'], true)) {
            return false;
        }
        $models = factory::for_purpose('chat')->list_models();
        $isthere = (bool)array_intersect([$run->name, $run->name . ':latest'], $models);
        self::update($run, ['status' => $isthere ? 'ready' : 'done']);
        return $isthere;
    }

    /**
     * Delete a training and its model on the engine. A copy on the AI server stays there.
     *
     * @param int $id Training.
     */
    public static function delete(int $id): void {
        require_capability(self::CAPABILITY, \context_system::instance());
        self::with_lock($id, static function () use ($id): void {
            global $DB;
            $run = self::get($id);
            if ($run->engineid && connections::get((int)$run->connectionid)) {
                // When the engine does not answer, the record stays, so that nobody believes the model is gone.
                self::client($run)->delete_training($run->engineid);
            }
            $DB->delete_records(self::TABLE, ['id' => $run->id]);
        });
        self::log($id, 'delete');
    }

    /**
     * Client for the engine that does a training.
     *
     * @param \stdClass $run Training.
     * @return client
     */
    private static function client(\stdClass $run): client {
        $connection = connections::get((int)$run->connectionid);
        return $connection ? engine::client($connection) : throw new \moodle_exception('error:noengine', 'local_privateai');
    }

    /**
     * Change a training.
     *
     * @param \stdClass $run Training.
     * @param array $fields New values.
     */
    private static function update(\stdClass $run, array $fields): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)(['id' => $run->id, 'timemodified' => time()] + $fields));
    }

    /**
     * Log a change.
     *
     * @param int $id Training.
     * @param string $action order or delete.
     */
    private static function log(int $id, string $action): void {
        $context = \context_system::instance();
        run_changed::create(['context' => $context, 'objectid' => $id, 'other' => ['action' => $action]])->trigger();
    }
}
