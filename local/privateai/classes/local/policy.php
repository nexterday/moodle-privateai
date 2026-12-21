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

use local_privateai\config;
use local_privateai\context_collector;
use local_privateai\event\breaker_changed;
use local_privateai\helper;
use local_privateai\policy_exception;

/**
 * Site-wide breakers: Pause All AI, Exam Lockdown and the Grounded-Only Lock.
 *
 * Breakers live in the plugin configuration, so checking them on every request costs no query while they are off.
 * They end by themselves at their end time, because the time is compared on every read.
 *
 * Order of evaluation: pause, lockdown, grounded-only, then the course and activity rules in context_settings.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy {
    /** @var string Breaker: no AI at all, including background work. */
    public const PAUSE = 'pause';

    /** @var string Breaker: no AI for people while exams take place. */
    public const LOCKDOWN = 'lockdown';

    /** @var string Breaker: answers only from course material. */
    public const GROUNDED = 'grounded';

    /** @var string[] All breakers in order of evaluation. */
    public const BREAKERS = [self::PAUSE, self::LOCKDOWN, self::GROUNDED];

    /** @var string Lockdown scope: the whole site. */
    public const SCOPE_SITE = 'site';

    /** @var string Lockdown scope: chosen course categories, and everyone with an open quiz attempt in them. */
    public const SCOPE_EXAMS = 'exams';

    /** @var int Longest reason in characters. */
    public const MAX_REASON = 255;

    /** @var int Seconds until deferred background work checks again. */
    public const DEFER_DELAY = 5 * MINSECS;

    /**
     * Stored state of a breaker.
     *
     * @param string $breaker Breaker.
     * @return array Keys: breaker, on (switched on and not ended), active (on and started), by, since, from, until,
     *               reason, scope, categories (int[]), teachers (bool). The last three matter for the lockdown only.
     */
    public static function get(string $breaker): array {
        self::require_known($breaker);
        $now = time();
        $key = 'breaker_' . $breaker;
        $from = (int)config::get($key . '_from', 0);
        $until = (int)config::get($key . '_until', 0);
        $on = (bool)config::get($key, 0) && (!$until || $until > $now);
        return [
            'breaker' => $breaker,
            'on' => $on,
            'active' => $on && $from <= $now,
            'by' => (int)config::get($key . '_by', 0),
            'since' => (int)config::get($key . '_since', 0),
            'from' => $from,
            'until' => $until,
            'reason' => (string)config::get($key . '_reason', ''),
            'scope' => config::get($key . '_scope', self::SCOPE_SITE) === self::SCOPE_EXAMS ? self::SCOPE_EXAMS : self::SCOPE_SITE,
            'categories' => array_values(array_filter(array_map(
                'intval',
                explode(',', (string)config::get($key . '_categories', ''))
            ))),
            'teachers' => (bool)config::get($key . '_teachers', 0),
        ];
    }

    /**
     * Switch a breaker on or off. The caller checks local/privateai:breakers.
     *
     * @param string $breaker Breaker.
     * @param bool $on New state.
     * @param array $options Keys: reason, until, and for the lockdown from, scope, categories, teachers. Ignored when
     *                       switching off, so the last settings are offered again next time.
     * @throws \moodle_exception When the options do not fit together.
     */
    public static function set(string $breaker, bool $on, array $options = []): void {
        $before = self::get($breaker);
        $after = ['on' => $on, 'by' => helper::actor(), 'since' => time()] + $before;
        if ($on) {
            $after['reason'] = \core_text::substr(trim((string)($options['reason'] ?? '')), 0, self::MAX_REASON);
            $after['until'] = max(0, (int)($options['until'] ?? 0));
            if ($breaker === self::LOCKDOWN) {
                $after['from'] = max(0, (int)($options['from'] ?? 0));
                $after['scope'] = ($options['scope'] ?? '') === self::SCOPE_EXAMS ? self::SCOPE_EXAMS : self::SCOPE_SITE;
                $after['categories'] = array_values(array_unique(array_filter(array_map(
                    'intval',
                    (array)($options['categories'] ?? [])
                ))));
                $after['teachers'] = !empty($options['teachers']);
            }
            $errors = self::validate($after);
            if ($errors) {
                throw new \moodle_exception(reset($errors), 'local_privateai');
            }
        }
        self::store($breaker, $after);
        set_config('breaker_' . $breaker . '_previous', json_encode($before), 'local_privateai');
        self::changed($breaker, $on);
    }

    /**
     * Check breaker options.
     *
     * @param array $options Keys: from, until, scope, categories.
     * @return string[] Error string keys by option.
     */
    public static function validate(array $options): array {
        $errors = [];
        $until = (int)($options['until'] ?? 0);
        if ($until && $until <= max(time(), (int)($options['from'] ?? 0))) {
            $errors['until'] = 'error:breakeruntil';
        }
        if (($options['scope'] ?? '') === self::SCOPE_EXAMS && empty($options['categories'])) {
            $errors['categories'] = 'error:breakercategories';
        }
        return $errors;
    }

    /**
     * Whether the last change of a breaker can be taken back.
     *
     * @param string $breaker Breaker.
     * @return bool
     */
    public static function can_undo(string $breaker): bool {
        $previous = self::previous($breaker);
        return $previous !== null && self::is_on($previous) !== self::get($breaker)['on'];
    }

    /**
     * Take back the last change of a breaker. Undoing twice restores the change.
     *
     * @param string $breaker Breaker.
     */
    public static function undo(string $breaker): void {
        if (!self::can_undo($breaker)) {
            return;
        }
        $previous = self::previous($breaker);
        $before = self::get($breaker);
        self::store($breaker, $previous);
        set_config('breaker_' . $breaker . '_previous', json_encode($before), 'local_privateai');
        self::changed($breaker, self::is_on($previous));
    }

    /**
     * Why AI rests for a user in a context right now.
     *
     * @param int $userid User, 0 for automatic work, which only the pause stops.
     * @param \context|null $context Where the request happens, null when unknown.
     * @return array|null Null when AI may answer, otherwise breaker, until (0 when unknown) and returns (a sentence).
     */
    public static function get_block(int $userid, ?\context $context = null): ?array {
        $pause = self::get(self::PAUSE);
        if ($pause['active']) {
            return self::block($pause);
        }
        if ($userid <= 0) {
            return null;
        }
        $lockdown = self::get(self::LOCKDOWN);
        if (!$lockdown['on'] || ($lockdown['teachers'] && self::is_teacher($userid, $context))) {
            return null;
        }
        if ($lockdown['scope'] === self::SCOPE_SITE) {
            return $lockdown['active'] ? self::block($lockdown) : null;
        }
        if ($lockdown['active'] && self::is_in_categories($userid, $context, $lockdown['categories'])) {
            return self::block($lockdown);
        }
        if (self::has_exam_attempt($userid, $lockdown['categories'])) {
            return ['breaker' => self::LOCKDOWN, 'until' => 0, 'returns' => get_string('breaker:afterattempt', 'local_privateai')];
        }
        return null;
    }

    /**
     * Throw when AI rests for a user in a context.
     *
     * @param int $userid User, 0 for automatic work.
     * @param \context|null $context Context.
     * @throws policy_exception
     */
    public static function require_open(int $userid, ?\context $context = null): void {
        $block = self::get_block($userid, $context);
        if ($block) {
            throw new policy_exception($block);
        }
    }

    /**
     * Whether all AI is paused.
     *
     * @return bool
     */
    public static function is_paused(): bool {
        return self::get(self::PAUSE)['active'];
    }

    /**
     * Whether all AI is paused, read past the configuration cache. For long background runs that started earlier.
     *
     * @return bool
     */
    public static function is_paused_now(): bool {
        global $DB;
        $values = $DB->get_records_select_menu(
            'config_plugins',
            "plugin = :plugin AND name IN ('breaker_pause', 'breaker_pause_until')",
            ['plugin' => 'local_privateai'],
            '',
            'name, value'
        );
        $until = (int)($values['breaker_pause_until'] ?? 0);
        return !empty($values['breaker_pause']) && (!$until || $until > time());
    }

    /**
     * Whether answers may only use course material.
     *
     * @return bool
     */
    public static function is_grounded_only(): bool {
        return self::get(self::GROUNDED)['active'];
    }

    /**
     * State for user interfaces.
     *
     * @param int $userid User.
     * @param \context|null $context Context.
     * @return array Keys: resting (bool), breaker, message (for the user), until, groundedonly (bool).
     */
    public static function get_state(int $userid, ?\context $context = null): array {
        $block = self::get_block($userid, $context);
        return [
            'resting' => $block !== null,
            'breaker' => $block['breaker'] ?? '',
            'message' => $block ? (new policy_exception($block))->getMessage() : '',
            'until' => $block['until'] ?? 0,
            'groundedonly' => self::is_grounded_only(),
        ];
    }

    /**
     * Queue a copy of an ad hoc task for later while all AI is paused.
     *
     * @param \core\task\adhoc_task $task Running task.
     * @return bool True when the task was deferred and must stop now.
     */
    public static function defer_when_paused(\core\task\adhoc_task $task): bool {
        if (!self::is_paused()) {
            return false;
        }
        self::defer($task);
        return true;
    }

    /**
     * Queue a copy of an ad hoc task for later.
     *
     * @param \core\task\adhoc_task $task Running task.
     */
    public static function defer(\core\task\adhoc_task $task): void {
        $class = get_class($task);
        $copy = new $class();
        $copy->set_custom_data($task->get_custom_data() ?? []);
        $copy->set_component('local_privateai');
        $copy->set_next_run_time(time() + self::DEFER_DELAY);
        if ($task->get_userid()) {
            $copy->set_userid($task->get_userid());
        }
        \core\task\manager::queue_adhoc_task($copy);
        mtrace('local_privateai: AI is resting; task queued again for later.');
    }

    /**
     * Switch off breakers whose end time has passed, so the log shows when they ended.
     */
    public static function close_ended(): void {
        foreach (self::BREAKERS as $breaker) {
            if (config::get('breaker_' . $breaker, 0) && !self::get($breaker)['on']) {
                set_config('breaker_' . $breaker, 0, 'local_privateai');
                self::changed($breaker, false, true);
            }
        }
    }

    /**
     * Whether a user teaches where the request happens. Without a course, everywhere they use the assistant, so nobody
     * gets around the lockdown of a course they learn in by asking from the Dashboard.
     *
     * @param int $userid User.
     * @param \context|null $context Context.
     * @return bool
     */
    private static function is_teacher(int $userid, ?\context $context): bool {
        $capability = 'local/privateai:useteachertools';
        if (self::course_id($context)) {
            return has_capability($capability, $context, $userid);
        }
        if (has_capability($capability, \context_system::instance(), $userid)) {
            return true;
        }
        $courseids = context_collector::get_accessible_course_ids($userid);
        foreach ($courseids as $courseid) {
            if (!has_capability($capability, \context_course::instance($courseid), $userid)) {
                return false;
            }
        }
        return (bool)$courseids;
    }

    /**
     * Whether a request belongs to the chosen categories. Without a course, any course of the user counts.
     *
     * @param int $userid User.
     * @param \context|null $context Context.
     * @param int[] $categories Category ids; their subcategories count too.
     * @return bool
     */
    private static function is_in_categories(int $userid, ?\context $context, array $categories): bool {
        global $DB;
        $courseid = self::course_id($context);
        $courseids = $courseid ? [$courseid] : context_collector::get_accessible_course_ids($userid);
        if (!$courseids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        [$catsql, $catparams] = self::category_sql($categories);
        return $DB->record_exists_sql("SELECT 1
                                         FROM {course} c
                                         JOIN {course_categories} cc ON cc.id = c.category
                                        WHERE c.id $insql AND $catsql", $params + $catparams);
    }

    /**
     * Whether a user has a running quiz attempt in the chosen categories. The rules match
     * assistant::has_open_quiz_attempt(), so a forgotten attempt cannot lock anyone out for good.
     *
     * @param int $userid User.
     * @param int[] $categories Category ids; their subcategories count too.
     * @return bool
     */
    private static function has_exam_attempt(int $userid, array $categories): bool {
        global $DB;
        $now = time();
        [$catsql, $params] = self::category_sql($categories);
        $params += ['userid' => $userid, 'state' => 'inprogress', 'now1' => $now, 'now2' => $now, 'recent' => $now - 4 * HOURSECS];
        return $DB->record_exists_sql("SELECT 1
                                         FROM {quiz_attempts} qa
                                         JOIN {quiz} q ON q.id = qa.quiz
                                         JOIN {course} c ON c.id = q.course
                                         JOIN {course_categories} cc ON cc.id = c.category
                                        WHERE qa.userid = :userid AND qa.state = :state AND qa.preview = 0
                                              AND (q.timeclose = 0 OR q.timeclose > :now1)
                                              AND (qa.timestart > :recent
                                                   OR (q.timelimit > 0 AND qa.timestart + q.timelimit > :now2))
                                              AND $catsql", $params);
    }

    /**
     * SQL condition on course_categories cc for categories and everything below them.
     *
     * @param int[] $categories Category ids.
     * @return array SQL and parameters.
     */
    private static function category_sql(array $categories): array {
        global $DB;
        $conditions = ['1 = 0'];
        $params = [];
        $path = $DB->sql_concat('cc.path', "'/'");
        foreach (array_values($categories) as $i => $id) {
            $conditions[] = $DB->sql_like($path, ':cat' . $i);
            $params['cat' . $i] = '%/' . (int)$id . '/%';
        }
        return ['(' . implode(' OR ', $conditions) . ')', $params];
    }

    /**
     * Course of a context.
     *
     * @param \context|null $context Context.
     * @return int Course id, 0 for none or the site course.
     */
    private static function course_id(?\context $context): int {
        $coursecontext = $context?->get_course_context(false);
        $courseid = $coursecontext ? (int)$coursecontext->instanceid : 0;
        return $courseid === (int)SITEID ? 0 : $courseid;
    }

    /**
     * Block result of an active breaker.
     *
     * @param array $state State from get().
     * @return array
     */
    private static function block(array $state): array {
        return [
            'breaker' => $state['breaker'],
            'until' => $state['until'],
            'returns' => $state['until']
                ? get_string('breaker:returnsat', 'local_privateai', userdate($state['until']))
                : get_string('breaker:returnslater', 'local_privateai'),
        ];
    }

    /**
     * Write a state to the configuration.
     *
     * @param string $breaker Breaker.
     * @param array $state State with the keys of get().
     */
    private static function store(string $breaker, array $state): void {
        $key = 'breaker_' . $breaker;
        $values = ['_by' => $state['by'], '_since' => $state['since'], '_until' => $state['until'], '_reason' => $state['reason']];
        if ($breaker === self::LOCKDOWN) {
            $values += ['_from' => $state['from'], '_scope' => $state['scope'],
                '_categories' => implode(',', $state['categories']), '_teachers' => (int)$state['teachers']];
        }
        foreach ($values as $suffix => $value) {
            set_config($key . $suffix, $value, 'local_privateai');
        }
        // The switch comes last, so no request sees a breaker that is on with the options of an earlier use.
        set_config($key, (int)$state['on'], 'local_privateai');
    }

    /**
     * State before the last change.
     *
     * @param string $breaker Breaker.
     * @return array|null
     */
    private static function previous(string $breaker): ?array {
        self::require_known($breaker);
        $previous = json_decode((string)config::get('breaker_' . $breaker . '_previous', ''), true);
        return is_array($previous) ? $previous : null;
    }

    /**
     * Whether a remembered state would still be on.
     *
     * @param array $state State.
     * @return bool
     */
    private static function is_on(array $state): bool {
        return $state['on'] && (!$state['until'] || $state['until'] > time());
    }

    /**
     * Forget resolved settings and log a change.
     *
     * @param string $breaker Breaker.
     * @param bool $on New state.
     * @param bool $automatic Whether the end time switched it off.
     */
    private static function changed(string $breaker, bool $on, bool $automatic = false): void {
        context_settings::reset();
        $other = ['breaker' => $breaker, 'active' => (int)$on];
        breaker_changed::create([
            'context' => \context_system::instance(),
            'userid' => $automatic ? 0 : helper::actor(),
            'other' => $automatic ? $other + ['automatic' => true] : $other,
        ])->trigger();
    }

    /**
     * Refuse unknown breakers.
     *
     * @param string $breaker Breaker.
     */
    private static function require_known(string $breaker): void {
        if (!in_array($breaker, self::BREAKERS, true)) {
            throw new \invalid_parameter_exception('Unknown breaker.');
        }
    }
}
