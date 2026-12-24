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

namespace local_aitranslate\local;

use local_privateai\api;

/**
 * Has passages translated by the engine and the model.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translator {
    /** @var int Passages in one request. */
    private const MOST = 10;

    /** @var int Characters in one request. Small models lose track in longer ones. */
    private const CHARACTERS = 2500;

    /** @var int Longest passage the engine takes. */
    private const LONGEST = 6000;

    /** @var int Longest name in the glossary that is kept. */
    private const TERM = 100;

    /**
     * Translate everything that is open, and store it after each request.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @param int $until Time to stop at.
     * @return bool Whether everything is done.
     */
    public static function work(\stdClass $item, material $material, int $until): bool {
        $open = translations::open($item, $material);
        foreach ($open as $hash => $text) {
            if (\core_text::strlen($text) > self::LONGEST) {
                translations::store((int)$item->id, $text, '', ['toolong']);
                unset($open[$hash]);
            }
        }
        $terms = self::terms((int)$item->courseid);
        foreach (self::batches(array_values($open)) as $batch) {
            if (time() > $until) {
                return false;
            }
            $result = api::run_task(translations::TASK, [
                'texts' => array_map(static fn(string $text): array => ['text' => $text], $batch),
                'language' => languages::name($item->lang, 'en'),
                'about' => \core_text::substr($material->title, 0, 300),
                'notes' => (string)$item->notes,
                'keep' => $terms,
            ], ['component' => translations::COMPONENT, 'userid' => (int)$item->userid, 'context' => $material->cm->context]);
            foreach ($batch as $i => $text) {
                $found = $result['translations'][$i] ?? [];
                $translation = is_string($found['text'] ?? null) ? $found['text'] : '';
                $problems = array_filter((array)($found['problems'] ?? []), static fn(mixed $problem): bool => is_string($problem)
                    && get_string_manager()->string_exists('problem:' . $problem, translations::COMPONENT));
                $problems = $translation === '' ? ['missing'] : array_values($problems);
                translations::store((int)$item->id, $text, $translation, $problems);
            }
        }
        return true;
    }

    /**
     * Divide passages into requests. Neighbours stay together, because they explain each other.
     *
     * @param string[] $texts Passages.
     * @return string[][]
     */
    private static function batches(array $texts): array {
        $batches = [];
        $size = 0;
        foreach ($texts as $text) {
            $length = \core_text::strlen($text);
            if (!$batches || count(end($batches)) >= self::MOST || $size + $length > self::CHARACTERS) {
                $batches[] = [];
                $size = 0;
            }
            $batches[array_key_last($batches)][] = $text;
            $size += $length;
        }
        return $batches;
    }

    /**
     * Names in the glossaries of a course. They stay in the original, so that Moodle still links them.
     *
     * @param int $courseid Course.
     * @return string[]
     */
    private static function terms(int $courseid): array {
        global $DB;
        $terms = $DB->get_fieldset_sql(
            'SELECT e.concept FROM {glossary_entries} e JOIN {glossary} g ON g.id = e.glossaryid
              WHERE g.course = :courseid AND g.usedynalink = 1 AND e.usedynalink = 1 AND e.approved = 1',
            ['courseid' => $courseid]
        );
        return array_values(array_filter(
            array_unique($terms),
            static fn(string $term): bool => \core_text::strlen($term) <= self::TERM
        ));
    }
}
