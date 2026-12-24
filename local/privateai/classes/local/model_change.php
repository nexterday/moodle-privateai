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
use local_privateai\ollama_client;
use local_privateai\task\tell_trial;

/**
 * Changing the chat model without a surprise: choose, compare on test questions, let a few courses try it, switch, go back.
 *
 * One change at a time. Until it is finished, both models stay on their servers and the way back is stored. The search model
 * is not part of it, because changing that means building the index again.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_change {
    /** @var string Setting with the change in progress. */
    private const SETTING = 'modelchange';

    /** @var string Setting with the version of the chat model seen last. */
    private const VERSION = 'chatversion';

    /** @var string Setting with the time at which the server changed the chat model under the same name. */
    private const NOTICE = 'chatversionchanged';

    /** @var int With fewer test questions, chance decides more than the model. */
    public const FEW = 20;

    /** @var int Courses that can try a model at the same time. */
    public const MAX_COURSES = 50;

    /** @var int Answers shown next to each other. The rest is on the pages of the test runs. */
    private const SHOWN = 5;

    /** @var int Points by which an average has to fall to be called worse. */
    private const WORSE = 5;

    /**
     * The change in progress.
     *
     * @return \stdClass|null Fields: connectionid, model, version, courses (ids), previous (null before the switch).
     */
    public static function get(): ?\stdClass {
        $change = json_decode((string)config::get(self::SETTING, ''));
        if (!$change instanceof \stdClass) {
            return null;
        }
        // Somebody may have chosen another model elsewhere in the meantime. Then there is nothing left to finish.
        $iscurrent = evaluation::current() === self::key($change);
        return $iscurrent === ($change->previous !== null) ? $change : null;
    }

    /**
     * Start a change. Nothing is different for anybody yet.
     *
     * @param string $candidate Key from evaluation::candidates().
     */
    public static function choose(string $candidate): void {
        self::require_step(self::get() === null);
        if (!isset(evaluation::candidates()[$candidate]) || $candidate === evaluation::current()) {
            throw new \moodle_exception('error:evalmodel', 'local_privateai');
        }
        [$connectionid, $model] = explode('|', $candidate, 2);
        self::save((object)['connectionid' => (int)$connectionid, 'model' => $model,
            'version' => self::version((int)$connectionid, $model), 'courses' => [], 'previous' => null]);
        model_manager::log($model, (int)$connectionid, 'changestart', 'chat');
    }

    /**
     * Ask both models the test questions of a course, unless there is a result already.
     *
     * @param int $courseid Course.
     */
    public static function test(int $courseid): void {
        $change = self::get();
        self::require_step($change !== null);
        $runs = evaluation::export_runs($courseid)['runs'];
        foreach ([evaluation::current(), self::key($change)] as $candidate) {
            $usable = array_filter($runs, fn(array $run): bool => $run['key'] === $candidate
                && ($run['comparable'] || ($run['active'] && !$run['otherset'])));
            if (!$usable) {
                evaluation::start($courseid, $candidate);
            }
        }
    }

    /**
     * Let the new model answer in some courses. Their teachers get a message.
     *
     * @param int[] $courseids Courses.
     * @param bool $outside Whether the person confirmed that questions leave the network, if they do.
     */
    public static function share(array $courseids, bool $outside = false): void {
        global $DB;
        $change = self::get();
        self::require_step($change !== null && $change->previous === null);
        self::require_confirmed($change, $outside);
        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids), fn(int $id): bool
            => $id !== (int)SITEID && $DB->record_exists('course', ['id' => $id]))));
        if (!$courseids || count($courseids) > self::MAX_COURSES) {
            throw new \moodle_exception('error:changecourses', 'local_privateai', '', self::MAX_COURSES);
        }
        self::require_available($change);
        $before = $change->courses;
        $change->courses = $courseids;
        self::save($change);
        model_manager::log($change->model, $change->connectionid, 'changetry', 'chat');
        tell_trial::queue(array_diff($courseids, $before), true, $change->model);
        tell_trial::queue(array_diff($before, $courseids), false, $change->model);
    }

    /**
     * Use the new model everywhere. The old one stays ready.
     *
     * @param bool $outside Whether the person confirmed that questions leave the network, if they do.
     */
    public static function switch_all(bool $outside = false): void {
        $change = self::get();
        self::require_step($change !== null && $change->previous === null);
        self::require_confirmed($change, $outside);
        self::require_available($change);
        [$connectionid, $model] = explode('|', evaluation::current(), 2);
        $courses = $change->courses;
        $change->previous = ['connectionid' => (int)$connectionid, 'model' => $model,
            'version' => self::version((int)$connectionid, $model),
            // What the server of the new model used before, which other plugins may rely on.
            'replaced' => factory::get($change->connectionid)->get_model('chat')];
        $change->courses = [];
        $change->switched = time();
        model_manager::set_route($change->model, $change->connectionid, 'chat');
        self::save($change);
        model_manager::log($change->model, $change->connectionid, 'use', 'chat');
        tell_trial::queue($courses, false, $change->model);
    }

    /**
     * Use the old model again, everywhere.
     */
    public static function go_back(): void {
        $change = self::get();
        self::require_step($change !== null && $change->previous !== null);
        $previous = $change->previous;
        self::require_available($previous);
        if ($previous->connectionid !== $change->connectionid && $previous->replaced !== '') {
            model_manager::set_route($previous->replaced, $change->connectionid, 'chat');
        }
        model_manager::set_route($previous->model, $previous->connectionid, 'chat');
        self::save(null);
        model_manager::log($previous->model, $previous->connectionid, 'changeback', 'chat');
    }

    /**
     * Finish: keep the new model after the switch, or drop the change before it.
     */
    public static function finish(): void {
        $change = self::get();
        self::require_step($change !== null);
        self::save(null);
        model_manager::log($change->model, $change->connectionid, $change->previous ? 'changekeep' : 'changestop', 'chat');
        tell_trial::queue($change->courses, false, $change->model);
    }

    /**
     * Server for a course that tries the new model.
     *
     * @param int $courseid Course.
     * @param int $connectionid Server that would answer otherwise. Plugins with a server of their own keep it.
     * @return backend_interface|null Null when the course is not part of a trial.
     */
    public static function backend_for(int $courseid, int $connectionid): ?backend_interface {
        $change = $courseid && config::get(self::SETTING, '') ? self::get() : null;
        $trying = $change && !$change->previous && in_array($courseid, $change->courses, true);
        if (!$trying || $connectionid !== (int)config::get('route_chat', 0) || !self::is_available($change)) {
            return null;
        }
        return factory::with_chat_model($change->connectionid, $change->model);
    }

    /**
     * Whether a model must stay on its server until the change is finished.
     *
     * @param string $model Model.
     * @param int $connectionid Server.
     * @return bool
     */
    public static function keeps(string $model, int $connectionid): bool {
        $change = self::get();
        return (bool)array_filter([$change, $change->previous ?? null], fn(?\stdClass $side): bool => $side
            && $side->connectionid === $connectionid && model_manager::same($side->model, $model));
    }

    /**
     * Whether some courses get answers from a server outside the network because of the change.
     *
     * @return bool
     */
    public static function sends_outside(): bool {
        $change = config::get(self::SETTING, '') ? self::get() : null;
        return $change && $change->courses && !factory::get($change->connectionid)->is_local();
    }

    /**
     * Exact version of a model, where the server tells it.
     *
     * @param int $connectionid Server.
     * @param string $model Model.
     * @return string Empty when unknown.
     */
    public static function version(int $connectionid, string $model): string {
        $backend = factory::get($connectionid);
        if (!$backend instanceof ollama_client) {
            return '';
        }
        try {
            foreach ($backend->installed_models() as $installed) {
                if (model_manager::same($installed['name'], $model)) {
                    return $installed['digest'];
                }
            }
        } catch (\moodle_exception $e) {
            debugging('local_privateai: the version of a model could not be read.', DEBUG_DEVELOPER);
        }
        return '';
    }

    /**
     * Notice when the server has another version of the chat model under the same name.
     */
    public static function watch(): void {
        $key = evaluation::current();
        [$connectionid, $model] = explode('|', $key, 2);
        $version = self::version((int)$connectionid, $model);
        if ($version === '') {
            return;
        }
        $seen = json_decode((string)config::get(self::VERSION, ''), true) ?: [];
        if (($seen['key'] ?? '') === $key && $seen['version'] !== $version) {
            set_config(self::NOTICE, json_encode(['key' => $key, 'time' => time()]), 'local_privateai');
        }
        set_config(self::VERSION, json_encode(['key' => $key, 'version' => $version]), 'local_privateai');
    }

    /**
     * The notice about another version of the chat model.
     *
     * @return string Empty when there is none.
     */
    public static function notice(): string {
        $notice = json_decode((string)config::get(self::NOTICE, ''), true);
        if (!$notice || $notice['key'] !== evaluation::current()) {
            return '';
        }
        return get_string('change:otherversion', 'local_privateai', ['model' => explode('|', $notice['key'], 2)[1],
            'date' => userdate($notice['time'], get_string('strftimedate', 'langconfig'))]);
    }

    /**
     * Take the notice away.
     */
    public static function dismiss_notice(): void {
        unset_config(self::NOTICE, 'local_privateai');
    }

    /**
     * Compare the newest results of both models.
     *
     * @param int $courseid Course.
     * @return array|null Null while one of them is missing. Keys: before, after (runs), warnings, rows, more (rows left out).
     */
    public static function compare(int $courseid): ?array {
        $change = self::get();
        $before = $change && $change->previous ? $change->previous->connectionid . '|' . $change->previous->model
            : evaluation::current();
        $sides = [];
        foreach (evaluation::export_runs($courseid)['runs'] as $run) {
            if ($change && $run['comparable'] && in_array($run['key'], [$before, self::key($change)], true)) {
                $sides[$run['key']] ??= $run;
            }
        }
        if (count($sides) < 2) {
            return null;
        }
        [$old, $new] = [$sides[$before], $sides[self::key($change)]];
        $rows = [];
        $answers = evaluation::export_run(evaluation::get($new['id']))['results'];
        foreach (evaluation::export_run(evaluation::get($old['id']))['results'] as $i => $answer) {
            $score = fn(array $a): int => $a['grounded'] + $a['citations'];
            $rows[] = ['question' => $answer['question'], 'expected' => $answer['expected'], 'before' => $answer,
                'after' => $answers[$i], 'difference' => $score($answers[$i]) - $score($answer)];
        }
        // Answers that differ most first, and among those the ones that got worse.
        usort($rows, fn(array $a, array $b): int => [abs($b['difference']), $a['difference']]
            <=> [abs($a['difference']), $b['difference']]);
        return ['before' => $old, 'after' => $new, 'warnings' => self::warnings($old, $new),
            'rows' => array_slice($rows, 0, self::SHOWN),
            'more' => max(0, count($rows) - self::SHOWN)];
    }

    /**
     * What speaks against the new model, or against trusting the numbers.
     *
     * @param array $old Run of the model in use.
     * @param array $new Run of the new model.
     * @return string[]
     */
    private static function warnings(array $old, array $new): array {
        $c = 'local_privateai';
        $warnings = [];
        if ($new['questions'] < self::FEW) {
            $warnings[] = get_string('change:few', $c, ['questions' => $new['questions'], 'few' => self::FEW]);
        }
        foreach (['grounded', 'citations'] as $score) {
            if ($new[$score] <= $old[$score] - self::WORSE) {
                $warnings[] = get_string('change:worse_' . $score, $c, ['before' => $old[$score], 'after' => $new[$score]]);
            }
        }
        if ($new['avgms'] > 1.5 * $old['avgms'] && $new['avgms'] - $old['avgms'] > 1000) {
            $warnings[] = get_string('change:slower', $c, ['before' => $old['seconds'], 'after' => $new['seconds']]);
        }
        return $warnings;
    }

    /**
     * Key of a model, as evaluation::candidates() writes it.
     *
     * @param \stdClass $side Record with connectionid and model.
     * @return string
     */
    private static function key(\stdClass $side): string {
        return $side->connectionid . '|' . $side->model;
    }

    /**
     * Whether the connection of a model still exists and is on.
     *
     * @param \stdClass $side Record with connectionid.
     * @return bool
     */
    private static function is_available(\stdClass $side): bool {
        return !$side->connectionid || !empty(connections::get($side->connectionid)->enabled);
    }

    /**
     * Refuse a model whose server is gone, or that was removed from it.
     *
     * @param \stdClass $side Record with connectionid and model.
     */
    private static function require_available(\stdClass $side): void {
        if (!self::is_available($side)) {
            throw new \moodle_exception('error:connectiongone', 'local_privateai');
        }
        $backend = factory::get($side->connectionid);
        if ($backend instanceof ollama_client) {
            model_manager::require_installed($backend, $side->model);
        }
    }

    /**
     * Refuse a server outside the network without a tick for it.
     *
     * @param \stdClass $change Change.
     * @param bool $outside Whether it was confirmed.
     */
    private static function require_confirmed(\stdClass $change, bool $outside): void {
        if (!$outside && self::is_available($change) && !factory::get($change->connectionid)->is_local()) {
            throw new \moodle_exception('error:changeoutside', 'local_privateai');
        }
    }

    /**
     * Refuse a step that does not fit, for example from an old browser tab.
     *
     * @param bool $fits Whether it fits.
     */
    private static function require_step(bool $fits): void {
        if (!$fits) {
            throw new \moodle_exception('error:changestep', 'local_privateai');
        }
    }

    /**
     * Store the change.
     *
     * @param \stdClass|null $change Change, null when it is finished.
     */
    private static function save(?\stdClass $change): void {
        if ($change) {
            set_config(self::SETTING, json_encode($change), 'local_privateai');
        } else {
            unset_config(self::SETTING, 'local_privateai');
        }
    }
}
