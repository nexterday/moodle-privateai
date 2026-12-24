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

use local_privateai\policy_exception;

/**
 * Records the stages of an AI request with their duration, outcome and counts (X-ray).
 *
 * One request makes one trace: when a feature calls another part of the hub, the inner call adds its stages to the
 * trace that is already open. Notes are limited to the names in COUNTS and cast to whole numbers, so the text of a
 * question, a source or an answer cannot end up in a trace.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tracer {
    /** @var string Trace table. */
    public const TABLE = 'local_privateai_traces';

    /** @var string[] Pipeline stages. */
    public const STAGES = ['access', 'breakers', 'retrieve', 'build', 'engine', 'scrub', 'infer', 'tools', 'validate', 'restore',
        'record'];

    /** @var string[] Numbers a stage may note. */
    public const COUNTS = ['found', 'allowed', 'used', 'messages', 'toolcalls', 'prompttokens', 'completiontokens', 'scrubbed',
        'restored'];

    /** @var string Outcome and status: done. */
    public const OK = 'ok';
    /** @var string Outcome: done, but there was nothing to work with. */
    public const EMPTY = 'empty';
    /** @var string Outcome and status: a rule said no, as intended. */
    public const REFUSED = 'refused';
    /** @var string Outcome and status: broken. */
    public const FAILED = 'failed';

    /** @var string[] Trace statuses. */
    public const STATUSES = [self::OK, self::REFUSED, self::FAILED];

    /** @var string[] Stages that check rules. They appear once per trace unless they stop the request. */
    private const GUARDS = ['access', 'breakers'];

    /** @var string[] Error codes that mean a rule said no, wherever they are raised. */
    private const REFUSALS = ['error:nocourseaccess', 'nopermissions', 'error:answerstopped'];

    /** @var tracer|null Open trace. */
    private static ?tracer $current = null;

    /** @var string Id of the trace that was saved last in this process. */
    private static string $lastid = '';

    /** @var string Public id of the trace. */
    public readonly string $id;

    /** @var float Start in milliseconds. */
    private readonly float $start;

    /** @var array[] Recorded stages. */
    private array $spans = [];

    /** @var int[] Keys of the stages that are running, innermost last. */
    private array $open = [];

    /**
     * Constructor.
     *
     * @param string $component Calling component.
     * @param string $purpose Purpose of the request.
     * @param int $userid User the request is made for, 0 for automatic work.
     * @param int $contextid Context.
     */
    private function __construct(
        /** @var string Calling component. */
        private readonly string $component,
        /** @var string Purpose of the request. */
        private readonly string $purpose,
        /** @var int User. */
        private readonly int $userid,
        /** @var int Context. */
        private readonly int $contextid,
    ) {
        $this->id = bin2hex(random_bytes(16));
        $this->start = self::now();
    }

    /**
     * Run a request inside a trace. Joins the open trace when there is one.
     *
     * @param string $component Calling component.
     * @param string $purpose Purpose of the request.
     * @param int $userid User the request is made for, 0 for automatic work.
     * @param \context|null $context Context, null for the whole site.
     * @param callable $work Receives the tracer; its result is returned.
     * @return mixed
     * @throws \Throwable Whatever the work throws.
     */
    public static function run(string $component, string $purpose, int $userid, ?\context $context, callable $work): mixed {
        if (self::$current) {
            return $work(self::$current);
        }
        $contextid = (int)($context ?? \context_system::instance())->id;
        $trace = self::$current = new self($component, $purpose, $userid, $contextid);
        $error = null;
        try {
            return $work($trace);
        } catch (\Throwable $e) {
            $error = $e;
            throw $e;
        } finally {
            self::$current = null;
            $trace->save($error);
        }
    }

    /**
     * Run one stage.
     *
     * @param string $stage Stage, see STAGES.
     * @param callable $work Work; its result is returned.
     * @return mixed
     * @throws \Throwable Whatever the work throws.
     */
    public function span(string $stage, callable $work): mixed {
        if (!in_array($stage, self::STAGES, true)) {
            throw new \coding_exception('Unknown stage: ' . $stage);
        }
        $start = self::now();
        $this->spans[] = ['stage' => $stage, 'start' => (int)round($start - $this->start), 'ms' => 0, 'outcome' => self::OK,
            'counts' => []];
        $key = array_key_last($this->spans);
        $this->open[] = $key;
        try {
            return $work();
        } catch (\Throwable $e) {
            $this->spans[$key]['outcome'] = self::is_refusal($e, $stage) ? self::REFUSED : self::FAILED;
            throw $e;
        } finally {
            array_pop($this->open);
            $this->spans[$key]['ms'] = (int)round(self::now() - $start);
            $this->drop_repeated_guard($key);
        }
    }

    /**
     * Add numbers to the running stage of the open trace. Does nothing outside a trace.
     *
     * @param array $counts Numbers by name, see COUNTS. Repeated names add up.
     * @param string|null $outcome Outcome, when it is not "ok".
     */
    public static function note(array $counts, ?string $outcome = null): void {
        $trace = self::$current;
        if (!$trace || !$trace->open) {
            return;
        }
        $key = end($trace->open);
        foreach (array_intersect_key($counts, array_flip(self::COUNTS)) as $name => $value) {
            $trace->spans[$key]['counts'][$name] = ($trace->spans[$key]['counts'][$name] ?? 0) + (int)$value;
        }
        if ($outcome === self::EMPTY) {
            $trace->spans[$key]['outcome'] = self::EMPTY;
        }
    }

    /**
     * Id of the trace saved last in this process, for callers whose request failed.
     *
     * @return string Empty when nothing was traced yet.
     */
    public static function last_id(): string {
        return self::$lastid;
    }

    /**
     * Load a trace.
     *
     * @param string $traceid Trace id.
     * @return \stdClass|null Record with whole numbers and decoded spans.
     */
    public static function get(string $traceid): ?\stdClass {
        global $DB;
        $trace = $DB->get_record(self::TABLE, ['traceid' => $traceid]);
        if (!$trace) {
            return null;
        }
        foreach (['id', 'userid', 'contextid', 'totalms', 'timecreated'] as $field) {
            $trace->$field = (int)$trace->$field;
        }
        $trace->errorcode = (string)$trace->errorcode;
        $trace->spans = json_decode((string)$trace->spans, true) ?: [];
        return $trace;
    }

    /**
     * Whether an error means that a rule said no, rather than that something is broken.
     *
     * @param \Throwable $e Error.
     * @param string $stage Stage that raised it.
     * @return bool
     */
    private static function is_refusal(\Throwable $e, string $stage): bool {
        return in_array($stage, self::GUARDS, true) || $e instanceof policy_exception
            || in_array(diagnostics::code($e), self::REFUSALS, true);
    }

    /**
     * Features check the rules and then call the API, which checks them again. Keep the first check only.
     *
     * @param int $key Key of the stage that just ended.
     */
    private function drop_repeated_guard(int $key): void {
        $span = $this->spans[$key];
        if (!in_array($span['stage'], self::GUARDS, true) || $span['outcome'] !== self::OK) {
            return;
        }
        foreach ($this->spans as $other => $earlier) {
            if ($other < $key && $earlier['stage'] === $span['stage']) {
                unset($this->spans[$key]);
                return;
            }
        }
    }

    /**
     * Status of the whole request.
     *
     * @param \Throwable|null $error Error that ended the request.
     * @return string
     */
    private function status(?\Throwable $error): string {
        if (!$error) {
            return self::OK;
        }
        $last = $this->spans ? end($this->spans) : null;
        if ($last && $last['outcome'] === self::REFUSED) {
            return self::REFUSED;
        }
        return self::is_refusal($error, '') ? self::REFUSED : self::FAILED;
    }

    /**
     * Store the trace. A trace that cannot be stored never breaks the request it describes.
     *
     * @param \Throwable|null $error Error that ended the request.
     */
    private function save(?\Throwable $error): void {
        global $DB;
        try {
            $DB->insert_record(self::TABLE, (object)[
                'traceid' => $this->id,
                'component' => \core_text::substr($this->component, 0, 100),
                'purpose' => \core_text::substr($this->purpose, 0, 40),
                'userid' => $this->userid,
                'contextid' => $this->contextid,
                'status' => $this->status($error),
                'errorcode' => $error ? diagnostics::code($error) : null,
                'totalms' => (int)round(self::now() - $this->start),
                'spans' => json_encode(array_values($this->spans)),
                'timecreated' => time(),
            ]);
            self::$lastid = $this->id;
        } catch (\dml_exception $e) {
            debugging('local_privateai: the request trace could not be stored: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Monotonic time.
     *
     * @return float Milliseconds.
     */
    private static function now(): float {
        return hrtime(true) / 1e6;
    }
}
