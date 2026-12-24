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
 * Settings of a gradebook that are worth a look, because learners often ask about their effect. None of them is a mistake as such.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gradebook_review {
    /**
     * Look through the gradebook of a course.
     *
     * @param int $courseid Course.
     * @return string[] What to look at, in plain text.
     */
    public static function of(int $courseid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $context = \context_course::instance($courseid);
        $say = static fn(string $key, mixed $a = null): string => get_string('review:' . $key, 'local_privateai', $a);
        $categories = \grade_category::fetch_all(['courseid' => $courseid]) ?: [];
        $items = array_filter(\grade_item::fetch_all(['courseid' => $courseid]) ?: [], static fn(\grade_item $item): bool
            => !in_array((int)$item->gradetype, [GRADE_TYPE_NONE, GRADE_TYPE_TEXT], true));
        $parent = static fn(\grade_item $item): int => $item->is_category_item()
            ? (int)$categories[$item->iteminstance]->parent : (int)$item->categoryid;
        $name = static fn(\grade_item $item): string => format_string((string)$item->get_name(), true, ['context' => $context]);
        $notes = [];
        foreach ($categories as $category) {
            $parts = array_filter($items, static fn(\grade_item $item): bool
                => !$item->is_course_item() && $parent($item) === (int)$category->id);
            $title = $category->is_course_category() ? $say('course')
                : format_string($category->get_name(), true, ['context' => $context]);
            if ((int)$category->aggregation === GRADE_AGGREGATE_WEIGHTED_MEAN && $parts) {
                $sum = array_sum(array_map(static fn(\grade_item $item): float => (float)$item->aggregationcoef, $parts));
                if (abs($sum - 100) > 0.01 && abs($sum - 1) > 0.0001) {
                    $notes[] = $say('weights', (object)['name' => $title, 'sum' => format_float($sum, 2, true, true)]);
                }
                $without = array_filter($parts, static fn(\grade_item $item): bool => (float)$item->aggregationcoef == 0);
                if ($without) {
                    $notes[] = $say('noweight', implode(', ', array_map($name, $without)));
                }
            }
            $loose = array_filter($parts, static fn(\grade_item $item): bool => !$item->is_category_item());
            if ($category->is_course_category() && count($categories) > 1 && $loose) {
                $notes[] = $say('loose', implode(', ', array_map($name, $loose)));
            }
        }
        $totals = array_filter($items, static fn(\grade_item $item): bool => $item->is_course_item() || $item->is_category_item());
        if ($locked = array_filter($totals, static fn(\grade_item $item): bool => (bool)$item->is_locked())) {
            $notes[] = $say('locked', implode(', ', array_map($name, $locked)));
        }
        if ($hidden = array_filter($items, static fn(\grade_item $item): bool => (bool)$item->is_hidden())) {
            $notes[] = $say('hidden', implode(', ', array_map($name, $hidden)));
        }
        if ($formulas = array_filter($items, static fn(\grade_item $item): bool => (bool)$item->is_calculated())) {
            $notes[] = $say('formula', implode(', ', array_map($name, $formulas)));
        }
        $fixed = $DB->count_records_select(
            'grade_grades',
            'itemid = ? AND overridden > 0',
            [\grade_item::fetch_course_item($courseid)->id]
        );
        if ($fixed) {
            $notes[] = $say('fixed', $fixed);
        }
        return $notes;
    }
}
