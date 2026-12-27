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
use local_privateai\backend\openai_compatible;
use local_privateai\config;
use local_privateai\context_collector;
use local_privateai\db_manager;
use local_privateai\event\evaluation_run_changed;
use local_privateai\helper;
use local_privateai\prompt_builder;
use local_privateai\server_exception;

/**
 * Test runs: ask a model the test questions of a course and score the answers, before it replaces the current one.
 *
 * A run follows the way of a learner's question (search, teacher settings, privacy filter) with three differences: live
 * tools stay out, the model is chosen for the run, and only material that everybody in the course may read is used,
 * because results are shown to everyone who manages Private AI. Nothing is added to a conversation.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluation {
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

    /** @var string Runs. */
    public const TABLE = 'local_privateai_evalruns';

    /** @var string Answers. */
    public const RESULTS = 'local_privateai_evalres';

    /** @var int Runs listed per course. */
    private const LISTED = 20;

    /** @var int Seconds after which a waiting run means that cron does not run. */
    private const CRON_DELAY = 5 * MINSECS;

    /**
     * Models that can be tested, on every AI server.
     *
     * @return array Label by key; a key is the connection id, a bar and the model.
     */
    public static function candidates(): array {
        $servers = [0 => get_string('conn:builtin', 'local_privateai')];
        foreach (connections::get_all('backend', true) as $id => $connection) {
            $servers[$id] = helper::name($connection->name);
        }
        $candidates = [];
        foreach ($servers as $id => $name) {
            foreach (self::chat_models((int)$id) as $model) {
                $candidates[$id . '|' . $model] = count($servers) > 1 ? $model . ' (' . $name . ')' : $model;
            }
        }
        return $candidates;
    }

    /**
     * Key of the model that answers now.
     *
     * @return string
     */
    public static function current(): string {
        $id = (int)config::get('route_chat', 0);
        return $id . '|' . model_manager::short_name(factory::get($id)->get_model('chat'));
    }

    /**
     * Chat models of a server.
     *
     * @param int $connectionid Connection, 0 for the main AI server.
     * @return string[]
     */
    private static function chat_models(int $connectionid): array {
        $backend = factory::get($connectionid);
        $models = [$backend->get_model('chat')];
        if (!$backend instanceof openai_compatible) {
            try {
                $models = array_merge($models, array_filter($backend->list_models(), fn(string $model): bool =>
                    in_array('chat', model_catalogue::purposes($model), true)
                        && !model_manager::same($model, $backend->get_model('embed'))));
            } catch (\Throwable $e) {
                // The server does not answer right now. Its configured model stays in the list.
                debugging('local_privateai: models could not be listed: ' . server_exception::detail_of($e), DEBUG_DEVELOPER);
            }
        }
        return array_values(array_unique(array_filter(array_map([model_manager::class, 'short_name'], $models))));
    }

    /**
     * Queue a run.
     *
     * @param int $courseid Course.
     * @param string $candidate Key from candidates().
     * @return int Run id.
     */
    public static function start(int $courseid, string $candidate): int {
        global $DB;
        if (!config::is_enabled()) {
            throw new \moodle_exception('error:disabled', 'local_privateai');
        }
        if (!isset(self::candidates()[$candidate])) {
            throw new \moodle_exception('error:evalmodel', 'local_privateai');
        }
        $questions = golden_set::get_all($courseid);
        if (!$questions) {
            throw new \moodle_exception('error:evalnoquestions', 'local_privateai');
        }
        if (!db_manager::get_store()->course_index_times([$courseid])) {
            throw new \moodle_exception('error:evalnotindexed', 'local_privateai');
        }
        [$connectionid, $model] = explode('|', $candidate, 2);
        $transaction = $DB->start_delegated_transaction();
        $run = (object)['courseid' => $courseid, 'connectionid' => (int)$connectionid, 'model' => $model,
            'sethash' => golden_set::hash($questions), 'status' => self::QUEUED, 'total' => count($questions),
            'userid' => helper::actor(), 'timecreated' => time(), 'timemodified' => time()];
        $run->id = (int)$DB->insert_record(self::TABLE, $run);
        foreach ($questions as $question) {
            $DB->insert_record(self::RESULTS, (object)['runid' => $run->id, 'question' => $question->question,
                'cmid' => (int)$question->cmid]);
        }
        $task = new \local_privateai\task\evaluation_run();
        $task->set_component('local_privateai');
        $task->set_custom_data(['runid' => $run->id]);
        \core\task\manager::queue_adhoc_task($task);
        $transaction->allow_commit();
        self::log($run, 'requested');
        return $run->id;
    }

    /**
     * A run.
     *
     * @param int $id Run id.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Stop a run. The background task reads the status between two questions.
     *
     * @param int $id Run id.
     */
    public static function cancel(int $id): void {
        $run = self::get($id);
        if (self::is_active($run) && self::update($id, ['status' => self::CANCELLED])) {
            self::log($run, 'cancelled');
        }
    }

    /**
     * Delete a run and its answers.
     *
     * @param int $id Run id.
     */
    public static function delete(int $id): void {
        global $DB;
        $run = self::get($id);
        $DB->delete_records(self::RESULTS, ['runid' => $id]);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        self::log($run, 'deleted');
    }

    /**
     * Delete the runs of a course, or runs older than a time.
     *
     * @param string $select SQL condition on the runs.
     * @param array $params Named parameters.
     */
    public static function delete_where(string $select, array $params): void {
        global $DB;
        $DB->delete_records_select(
            self::RESULTS,
            'runid IN (SELECT id FROM {' . self::TABLE . '} WHERE ' . $select . ')',
            $params
        );
        $DB->delete_records_select(self::TABLE, $select, $params);
    }

    /**
     * Whether a run is not finished yet.
     *
     * @param \stdClass $run Run.
     * @return bool
     */
    public static function is_active(\stdClass $run): bool {
        return in_array((int)$run->status, [self::QUEUED, self::RUNNING], true);
    }

    /**
     * Ask the questions that are left. Called by the background task, also to go on after an interruption.
     *
     * @param int $id Run id.
     */
    public static function run(int $id): void {
        global $DB;
        $run = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$run || !self::update($id, ['status' => self::RUNNING])) {
            return;
        }
        self::update($id, ['version' => model_change::version((int)$run->connectionid, $run->model)]);
        try {
            foreach ($DB->get_records(self::RESULTS, ['runid' => $id, 'scored' => 0], 'id') as $question) {
                $result = self::ask($run, $question->question, (int)$question->cmid);
                unset($result['passages']);
                $DB->update_record(self::RESULTS, (object)(['id' => $question->id, 'scored' => 1] + $result));
                if (!self::update($id, self::averages($id))) {
                    mtrace('local_privateai: this test run was cancelled.');
                    return;
                }
            }
        } catch (\Throwable $e) {
            mtrace('local_privateai: the test run failed: ' . server_exception::detail_of($e));
            if (self::update($id, ['status' => self::FAILED, 'error' => diagnostics::code($e)])) {
                self::log($run, 'failed', true);
            }
            return;
        }
        if (self::update($id, ['status' => self::DONE] + self::averages($id))) {
            self::log($run, 'completed', true);
        }
    }

    /**
     * Try a question with a change that nobody else sees.
     *
     * @param int $courseid Course.
     * @param int $userid Teacher.
     * @param string $question Question.
     * @param array $change Keys, all optional: candidate (key from candidates()), instructions, answer (of the teacher), cmid.
     * @return array Keys: answer, sources, grounded, citations, durationms, passages (list of name and text).
     */
    public static function try_out(int $courseid, int $userid, string $question, array $change = []): array {
        if (!config::is_enabled()) {
            throw new \moodle_exception('error:disabled', 'local_privateai');
        }
        $candidate = $change['candidate'] ?? self::current();
        if (isset($change['candidate']) && !isset(self::candidates()[$candidate])) {
            throw new \moodle_exception('error:evalmodel', 'local_privateai');
        }
        [$connectionid, $model] = explode('|', $candidate, 2);
        $run = (object)['courseid' => $courseid, 'userid' => $userid, 'connectionid' => (int)$connectionid, 'model' => $model];
        return self::ask($run, $question, (int)($change['cmid'] ?? 0), $change);
    }

    /**
     * Ask one question and score the answer.
     *
     * @param \stdClass $run Run.
     * @param string $question Question.
     * @param int $cmid Activity the answer has to cite, 0 for any.
     * @param array $change What to change for this question, see try_out().
     * @return array Keys: answer, sources, grounded, citations, durationms, passages.
     */
    private static function ask(\stdClass $run, string $question, int $cmid, array $change = []): array {
        $context = \context_course::instance((int)$run->courseid);
        $userid = (int)$run->userid;
        return tracer::run('local_privateai', 'evaluate', $userid, $context, function (tracer $trace) use (
            $run,
            $question,
            $cmid,
            $context,
            $userid,
            $change
        ): array {
            // Like indexing, a test run is work of the site, so the exam lockdown does not stop it.
            $trace->span('breakers', fn() => policy::require_open(0, $context));
            $settings = array_intersect_key($change, ['instructions' => 1]) + context_settings::resolve($context);
            $trace->span('access', function () use ($settings): void {
                if (!$settings['available']) {
                    throw new \moodle_exception('error:notavailablehere', 'local_privateai');
                }
            });
            $chunks = $trace->span('retrieve', fn(): array => self::shared_chunks($question, $userid, (int)$run->courseid));
            if (isset($change['answer'])) {
                // The search finds an answer to the same question first.
                $label = get_string('asked:sourcelabel', 'local_privateai', helper::shorten($question, 120));
                array_unshift($chunks, (object)['sourcelabel' => $label, 'chunktext' => $question . "\n" . $change['answer'],
                    'cmid' => 0]);
            }
            $passages = array_map(static fn(\stdClass $chunk): array
                => ['name' => $chunk->sourcelabel, 'text' => $chunk->chunktext], $chunks);
            if (!$chunks && policy::is_grounded_only()) {
                // Learners get the same without a question to the model.
                return ['answer' => get_string('notincourse', 'local_privateai'), 'sources' => '[]', 'durationms' => 0,
                    'grounded' => 0, 'citations' => 0, 'passages' => []];
            }
            $messages = $trace->span('build', fn(): array => [
                ['role' => 'system', 'content' => prompt_builder::system('tutor', $settings, $chunks)],
                ['role' => 'user', 'content' => $question],
            ]);
            $scrubber = scrubber::is_enabled() ? $trace->span('scrub', function () use (&$messages, $userid, $context): scrubber {
                $scrubber = scrubber::for_request($userid, $context);
                $messages = $scrubber->scrub_messages($messages);
                tracer::note(['scrubbed' => $scrubber->replaced()]);
                return $scrubber;
            }) : null;
            [$result, $ms] = self::infer($run, $messages, $trace, $context);
            $answer = trim((string)($result['content'] ?? ''));
            $answer = $scrubber ? $scrubber->restore($answer) : $answer;
            return ['answer' => $answer, 'sources' => json_encode(array_column($chunks, 'sourcelabel')), 'durationms' => $ms,
                'passages' => $passages] + answer_score::score($answer, $chunks, $cmid);
        });
    }

    /**
     * Let the tested model answer.
     *
     * @param \stdClass $run Run.
     * @param array $messages Messages.
     * @param tracer $trace Trace.
     * @param \context $context Course context.
     * @return array Result of the backend and the time in milliseconds.
     */
    private static function infer(\stdClass $run, array $messages, tracer $trace, \context $context): array {
        $connectionid = (int)$run->connectionid;
        if ($connectionid && !connections::get($connectionid)?->enabled) {
            throw new \moodle_exception('error:connectiongone', 'local_privateai');
        }
        $backend = factory::get($connectionid);
        // Waiting comes before the clock starts, and the request is not given up: its time is part of the result.
        (new right_of_way())->wait();
        $start = microtime(true);
        $result = [];
        try {
            $result = $trace->span('infer', function () use ($backend, $messages, $run): array {
                $result = $backend->chat($messages, ['model' => $run->model]);
                tracer::note($result);
                return $result;
            });
            return [$result, (int)round((microtime(true) - $start) * 1000)];
        } finally {
            clients::log(
                'local_privateai',
                'evaluate',
                (int)$run->userid,
                (int)$context->id,
                $backend->get_id(),
                $run->model,
                $result,
                $start,
                (bool)$result
            );
        }
    }

    /**
     * Passages for a question that everybody in the course may read.
     *
     * @param string $question Question.
     * @param int $userid User who asked for the run.
     * @param int $courseid Course.
     * @return \stdClass[]
     */
    private static function shared_chunks(string $question, int $userid, int $courseid): array {
        $limit = config::context_chunks();
        $chunks = (new context_collector())->collect($question, $userid, $courseid, 0, $limit * 2);
        $cms = get_fast_modinfo($courseid)->get_cms();
        $shared = array_filter($chunks, fn(\stdClass $chunk): bool => !(int)$chunk->isprivate && (int)$chunk->groupid <= 0
            && (!(int)$chunk->cmid || !empty($cms[(int)$chunk->cmid]->visible)));
        return array_slice(array_values($shared), 0, $limit);
    }

    /**
     * Progress and average scores so far.
     *
     * @param int $id Run id.
     * @return array Fields of the run.
     */
    private static function averages(int $id): array {
        global $DB;
        $row = $DB->get_record_sql('SELECT COUNT(id) AS done, AVG(grounded) AS grounded, AVG(citations) AS citations,
                                           AVG(durationms) AS avgms
                                      FROM {' . self::RESULTS . '}
                                     WHERE runid = :id AND scored = 1', ['id' => $id]);
        return array_map(fn($value): int => (int)round((float)$value), (array)$row);
    }

    /**
     * Change a run that is not finished.
     *
     * @param int $id Run id.
     * @param array $values Fields.
     * @return bool False when it is finished, cancelled or deleted.
     */
    private static function update(int $id, array $values): bool {
        global $DB;
        $status = $DB->get_field(self::TABLE, 'status', ['id' => $id]);
        if ($status === false || !in_array((int)$status, [self::QUEUED, self::RUNNING], true)) {
            return false;
        }
        $DB->update_record(self::TABLE, (object)(['id' => $id, 'timemodified' => time()] + $values));
        return true;
    }

    /**
     * Runs of a course for the comparison, newest first.
     *
     * @param int $courseid Course.
     * @return array Context of local_privateai/evaluation_runs.
     */
    public static function export_runs(int $courseid): array {
        global $DB;
        $hash = golden_set::hash(golden_set::get_all($courseid));
        $runs = array_values(array_map(fn($run): array => self::export($run, $hash), $DB->get_records(
            self::TABLE,
            ['courseid' => $courseid],
            'id DESC',
            '*',
            0,
            self::LISTED
        )));
        // The server may have got another version of a model under the same name. Only the newest one counts.
        $versions = [];
        foreach ($runs as &$run) {
            if ($run['version'] !== '') {
                $versions[$run['key']] ??= $run['version'];
                $run['otherversion'] = $versions[$run['key']] !== $run['version'];
                $run['comparable'] = $run['comparable'] && !$run['otherversion'];
            }
        }
        unset($run);
        // The best result among finished runs with the current questions. One run alone is no comparison.
        $scores = array_column(array_filter($runs, fn(array $run): bool => $run['comparable']), 'score');
        $best = count($scores) > 1 ? max($scores) : null;
        foreach ($runs as &$run) {
            $run['best'] = $run['comparable'] && $run['score'] === $best;
        }
        return ['courseid' => $courseid, 'runs' => $runs, 'hasruns' => (bool)$runs,
            'active' => (bool)array_filter(array_column($runs, 'active')), 'sesskey' => sesskey(),
            'actionurl' => (new \moodle_url('/local/privateai/evaluation.php', ['courseid' => $courseid]))->out(false)];
    }

    /**
     * A run in plain language.
     *
     * @param \stdClass $run Run.
     * @param string $hash Hash of the current questions.
     * @return array
     */
    public static function export(\stdClass $run, string $hash): array {
        $c = 'local_privateai';
        $status = (int)$run->status;
        $message = match ($status) {
            self::QUEUED => get_string((int)$run->timecreated < time() - self::CRON_DELAY ? 'eval:nocron' : 'eval:queued', $c),
            self::RUNNING => get_string('eval:running', $c, ['done' => (int)$run->done, 'total' => (int)$run->total]),
            self::DONE => get_string('eval:done', $c),
            self::CANCELLED => get_string('eval:cancelled', $c),
            default => get_string('modelop:failed', $c, diagnostics::explain_code((string)$run->error)),
        };
        return [
            'id' => (int)$run->id,
            'key' => $run->connectionid . '|' . $run->model,
            'model' => (string)$run->model,
            'version' => (string)$run->version,
            'otherversion' => false,
            'current' => self::current() === $run->connectionid . '|' . $run->model,
            'time' => userdate((int)$run->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'active' => self::is_active($run),
            'failed' => $status === self::FAILED,
            'message' => $message,
            'percent' => $run->total ? (int)floor(100 * $run->done / $run->total) : 0,
            'hasscores' => (int)$run->done > 0,
            'questions' => (int)$run->total,
            'grounded' => (int)$run->grounded,
            'citations' => (int)$run->citations,
            'avgms' => (int)$run->avgms,
            'seconds' => format_float($run->avgms / 1000, 1),
            'score' => (int)$run->grounded + (int)$run->citations,
            'otherset' => $run->sethash !== $hash,
            'comparable' => $status === self::DONE && $run->sethash === $hash,
            'url' => (new \moodle_url('/local/privateai/evaluation.php', ['runid' => $run->id]))->out(false),
        ];
    }

    /**
     * Answers of a run.
     *
     * @param \stdClass $run Run.
     * @return array Context of local_privateai/evaluation_run.
     */
    public static function export_run(\stdClass $run): array {
        global $DB;
        $context = \context_course::instance((int)$run->courseid);
        $cms = get_fast_modinfo((int)$run->courseid)->get_cms();
        $results = [];
        foreach ($DB->get_records(self::RESULTS, ['runid' => $run->id], 'id') as $result) {
            $labels = json_decode((string)$result->sources, true) ?: [];
            $cm = $cms[(int)$result->cmid] ?? null;
            $results[] = [
                'question' => $result->question,
                'expected' => $cm ? $cm->get_formatted_name(['escape' => false]) : '',
                'scored' => (bool)$result->scored,
                'answerhtml' => answer_html::render((string)$result->answer, $context),
                'grounded' => (int)$result->grounded,
                'citations' => (int)$result->citations,
                'seconds' => format_float($result->durationms / 1000, 1),
                'sources' => array_map(
                    fn(int $i, string $label): array => ['index' => $i + 1, 'label' => helper::source_label($label)],
                    array_keys($labels),
                    $labels
                ),
                'hassources' => (bool)$labels,
            ];
        }
        return ['run' => self::export($run, golden_set::hash(golden_set::get_all((int)$run->courseid))), 'results' => $results,
            'course' => helper::name(get_course((int)$run->courseid)->fullname, $context),
            'backurl' => (new \moodle_url('/local/privateai/evaluation.php', ['courseid' => $run->courseid]))->out(false)];
    }

    /**
     * Log a step of a run.
     *
     * @param \stdClass $run Run.
     * @param string $action requested, cancelled, deleted, completed or failed.
     * @param bool $automatic Whether the background task did it.
     */
    private static function log(\stdClass $run, string $action, bool $automatic = false): void {
        evaluation_run_changed::create(['objectid' => (int)$run->id, 'context' => \context_course::instance((int)$run->courseid),
            'userid' => $automatic ? 0 : helper::actor(),
            'other' => ['action' => $action, 'model' => $run->model] + ($automatic ? ['automatic' => true] : [])])->trigger();
    }
}
