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

namespace tool_privateai_checkup\local\check;

use local_privateai\api;
use local_privateai\helper;
use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Rules in the texts that contradict each other or the settings, found with the Private AI Engine and a model.
 *
 * The model is often wrong, so these findings are hints.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class contradictions {
    /** @var string Task of the engine. */
    public const TASK = 'find_contradictions';

    /** @var int Texts and facts the engine takes. */
    private const MAX_TEXTS = 200;

    /** @var int Characters of one text. */
    private const MAX_LENGTH = 20000;

    /**
     * Compare the rules of a course.
     *
     * @param course_scan $scan Course.
     * @param int $userid Who asked for it.
     * @return array Findings, and whether the course has more rules than were compared.
     * @throws \moodle_exception When the engine or the model cannot be used.
     */
    public static function run(course_scan $scan, int $userid): array {
        $texts = self::texts($scan, $userid);
        if (!$texts) {
            return [[], false];
        }
        $facts = self::facts($scan);
        $result = api::run_task(self::TASK, [
            'facts' => array_map(static fn(array $fact): array => array_intersect_key(
                $fact,
                ['thing' => 1, 'meaning' => 1, 'value' => 1]
            ), $facts),
            'texts' => array_map(static fn(array $text): array => ['name' => $text['name'], 'text' => $text['plain']], $texts),
        ], ['component' => checkup::COMPONENT, 'userid' => $userid, 'context' => \context_course::instance($scan->course->id)]);
        $found = [];
        foreach (is_array($result['contradictions'] ?? null) ? $result['contradictions'] : [] as $entry) {
            $first = self::side($entry['first'] ?? null, $facts, $texts);
            $second = self::side($entry['second'] ?? null, $facts, $texts);
            if ($first && $second) {
                $about = \core_text::substr(clean_param((string)($entry['about'] ?? ''), PARAM_TEXT), 0, 80);
                $found[] = new finding(finding::CONTRADICTION, $second['fix'], ['about' => $about,
                    'first' => $first, 'second' => $second], $second['cmid'], $second['sectionid']);
            }
        }
        return [$found, count($texts) >= self::MAX_TEXTS || !empty($result['cut'])];
    }

    /**
     * One side of a contradiction. A quotation has to be in the text it is said to come from.
     *
     * @param mixed $side Answer of the engine.
     * @param array[] $facts Facts.
     * @param array[] $texts Texts.
     * @return array|null Null when it cannot be used.
     */
    private static function side(mixed $side, array $facts, array $texts): ?array {
        if (!is_array($side)) {
            return null;
        }
        $fact = $facts[(int)($side['fact'] ?? 0) - 1] ?? null;
        if ($fact) {
            return array_intersect_key($fact, ['cmid' => 1, 'fix' => 1, 'meaning' => 1, 'value' => 1, 'time' => 1])
                + ['sectionid' => 0];
        }
        $text = $texts[(int)($side['text'] ?? 0) - 1] ?? null;
        $quote = trim((string)($side['quote'] ?? ''));
        $flat = static fn(string $value): string => preg_replace('/\s+/u', ' ', $value);
        if (!$text || $quote === '' || !str_contains($flat($text['plain']), $flat($quote))) {
            return null;
        }
        return array_intersect_key($text, ['cmid' => 1, 'sectionid' => 1, 'part' => 1, 'fix' => 1]) + ['quote' => $quote];
    }

    /**
     * Texts of the course and of its documents.
     *
     * @param course_scan $scan Course.
     * @param int $userid Who asked for it.
     * @return array[] Texts with name and plain.
     */
    private static function texts(course_scan $scan, int $userid): array {
        $texts = $scan->texts();
        foreach ($scan->activities() as $cm) {
            if ($cm->modname !== 'resource') {
                continue;
            }
            try {
                foreach (api::read_activity($cm->context, $userid) as $document) {
                    $texts[] = ['html' => '', 'plain' => $document['text'], 'cmid' => (int)$cm->id, 'sectionid' => 0, 'part' => '',
                        'fix' => '/course/modedit.php?update=' . $cm->id];
                }
            } catch (\moodle_exception $e) {
                // The teacher cannot open it, or AI is switched off there.
                continue;
            }
        }
        $context = \context_course::instance($scan->course->id);
        $named = [];
        foreach ($texts as $text) {
            $cm = $text['cmid'] ? $scan->modinfo->get_cm($text['cmid']) : null;
            if ($cm && !api::is_enabled_for($cm->context)) {
                continue;
            }
            $name = $cm ? $cm->name : ($text['sectionid'] ? get_section_name(
                $scan->course,
                $scan->modinfo->get_section_info_by_id($text['sectionid'])
            ) : format_string($scan->course->fullname, true, ['context' => $context]));
            $plain = trim($text['plain'] ?? helper::plain_text($text['html']));
            // Without a number there is nothing to compare. Twice and the like do not count alone.
            if ($plain !== '') {
                $named[] = ['name' => \core_text::substr(trim($name . ' ' . $text['part']) ?: '-', 0, 200),
                    'plain' => \core_text::substr($plain, 0, self::MAX_LENGTH)] + $text;
            }
        }
        return array_slice($named, 0, self::MAX_TEXTS);
    }

    /**
     * What the settings of the activities say.
     *
     * @param course_scan $scan Course.
     * @return array[] List of thing, meaning, value, time (for dates), cmid and fix.
     */
    private static function facts(course_scan $scan): array {
        $facts = [];
        $zone = \core_date::get_server_timezone_object();
        foreach ($scan->activities() as $cm) {
            $instance = $scan->instance($cm);
            $closes = $scan->dates($cm)[1];
            $day = (new \DateTimeImmutable('@' . $closes))->setTimezone($zone);
            // At midnight, people write the day before as often as the day after.
            $values = $closes && $day->format('H:i') !== '00:00' ? [['deadline', $day->format('Y-m-d'), $closes]] : [];
            if ($cm->modname === 'quiz') {
                $values[] = ['attempts allowed', (int)$instance->attempts];
                $values[] = ['how long it takes', intdiv((int)$instance->timelimit, MINSECS)];
            }
            if ($cm->modname === 'assign') {
                $values[] = ['highest points', max(0, (int)$instance->grade)];
            }
            foreach (array_filter($values, static fn(array $value): bool => (bool)$value[1]) as $value) {
                $facts[] = ['thing' => \core_text::substr($cm->name, 0, 80), 'meaning' => $value[0],
                    'value' => $value[0] === 'how long it takes' ? "$value[1] minutes" : (string)$value[1],
                    'time' => $value[2] ?? 0, 'cmid' => (int)$cm->id, 'fix' => '/course/modedit.php?update=' . $cm->id];
            }
        }
        return array_slice($facts, 0, self::MAX_TEXTS);
    }
}
