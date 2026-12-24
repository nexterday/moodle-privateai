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

/**
 * Prepares a trace for the timeline and the web services.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class trace_view {
    /** @var string[] Purposes with their own name; anything else is shown as stored. */
    public const PURPOSES = ['chat', 'clip', 'embed', 'evaluate', 'explain', 'flashcards', 'practice', 'questions', 'render',
        'replay', 'search', 'speak', 'structured', 'summary', 'task', 'text', 'transcribe', 'vision'];

    /**
     * Context for the local_privateai/xray_timeline template and the web services.
     *
     * @param \stdClass $trace Trace from tracer::get().
     * @return array
     */
    public static function export(\stdClass $trace): array {
        $total = max(1, $trace->totalms);
        $spans = [];
        foreach ($trace->spans as $span) {
            $stage = in_array($span['stage'] ?? '', tracer::STAGES, true) ? $span['stage'] : 'access';
            $outcome = self::outcome((string)($span['outcome'] ?? ''));
            $left = min(99.0, max(0.0, round((int)$span['start'] * 100 / $total, 1)));
            $spans[] = [
                'stage' => $stage,
                'name' => get_string('xray:stage_' . $stage, 'local_privateai'),
                'about' => get_string('xray:stage_' . $stage . '_about', 'local_privateai'),
                'outcome' => $outcome,
                'outcomename' => get_string('xray:outcome_' . $outcome, 'local_privateai'),
                'start' => (int)$span['start'],
                'ms' => (int)$span['ms'],
                'left' => $left,
                'width' => max(1.0, min(100.0 - $left, round((int)$span['ms'] * 100 / $total, 1))),
                'details' => self::details((array)($span['counts'] ?? [])),
            ];
        }
        return [
            'traceid' => $trace->traceid,
            'component' => $trace->component,
            'purpose' => self::purpose_name($trace->purpose),
            'status' => $trace->status,
            'statusname' => self::status_options()[$trace->status] ?? $trace->status,
            'errorcode' => $trace->errorcode,
            'explanation' => $trace->errorcode === '' ? '' : diagnostics::explain_code($trace->errorcode),
            'totalms' => $trace->totalms,
            'timecreated' => $trace->timecreated,
            'spans' => $spans,
        ];
    }

    /**
     * Status names.
     *
     * @return string[]
     */
    public static function status_options(): array {
        $options = [];
        foreach (tracer::STATUSES as $status) {
            $options[$status] = get_string('xray:outcome_' . $status, 'local_privateai');
        }
        return $options;
    }

    /**
     * Name of a purpose.
     *
     * @param string $purpose Purpose.
     * @return string
     */
    public static function purpose_name(string $purpose): string {
        return in_array($purpose, self::PURPOSES, true) ? get_string('xray:purpose_' . $purpose, 'local_privateai') : $purpose;
    }

    /**
     * A known outcome.
     *
     * @param string $outcome Stored outcome.
     * @return string
     */
    private static function outcome(string $outcome): string {
        return in_array($outcome, [tracer::OK, tracer::EMPTY, tracer::REFUSED], true) ? $outcome : tracer::FAILED;
    }

    /**
     * Counts of a stage as a sentence fragment.
     *
     * @param array $counts Counts.
     * @return string
     */
    private static function details(array $counts): string {
        $parts = [];
        foreach (tracer::COUNTS as $name) {
            if (isset($counts[$name])) {
                $parts[] = get_string('xray:count_' . $name, 'local_privateai', (int)$counts[$name]);
            }
        }
        return implode(', ', $parts);
    }
}
