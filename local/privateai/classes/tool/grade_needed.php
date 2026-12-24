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

namespace local_privateai\tool;

use local_privateai\local\calculation;
use local_privateai\local\stated_facts;

/**
 * What a learner needs in one task to reach a course total.
 *
 * Only for courses with simple weighting. In every other case it says that it cannot calculate this.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_needed extends calculation_base {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = 'needed';

    #[\Override]
    public function get_name(): string {
        return 'grade_needed';
    }

    #[\Override]
    public function get_description(): string {
        return 'Calculate which grade the user needs in a task to reach a course total. Always use this for "what do I need in the '
            . 'exam to get 60?" instead of calculating yourself.';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => [
                'target' => ['type' => 'number', 'description' => 'Course total the user wants, from the question'],
            ],
            'required' => ['target'],
        ];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return parent::is_available($userid, $courseid) && $courseid > 0 && $courseid !== (int)SITEID
            && has_capability('moodle/grade:view', \context_course::instance($courseid), $userid)
            && (bool)get_course($courseid)->showgrades;
    }

    #[\Override]
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if (!$this->is_available($userid, $courseid)) {
            return $this->impossible(get_string('calc:nogrades', 'local_privateai'));
        }
        $target = is_numeric($arguments['target'] ?? null) ? (float)$arguments['target'] : 0.0;
        if ($unknown = $this->unknown_numbers([$target], $facts)) {
            return $unknown;
        }
        $context = \context_course::instance($courseid);
        $name = static fn(\grade_item $item): string => format_string((string)$item->get_name(), true, ['context' => $context]);
        $category = \grade_category::fetch_course_category($courseid);
        $items = self::items($category, $userid);
        $url = (new \moodle_url('/grade/report/user/index.php', ['id' => $courseid]))->out(false);
        $report = get_string('calc:report', 'local_privateai');
        if ($items === null) {
            return $this->impossible(get_string('calc:hardgrades', 'local_privateai'))->from($report, '', $url);
        }
        $total = $category->load_grade_item();
        $reached = 0.0;
        $weights = array_sum(array_column($items, 'weight'));
        $open = [];
        $top = (float)$total->grademax;
        $rows = [get_string('calc:target', 'local_privateai') => self::number($target) . ' / ' . self::number($top)];
        foreach ($items as $item) {
            if ($item->share === null) {
                $open[] = $item;
                continue;
            }
            $reached += $item->weight * $item->share;
            $rows[$name($item->item)] = get_string('calc:itemgrade', 'local_privateai', (object)[
                'grade' => self::number($item->grade, 2),
                'max' => self::number((float)$item->item->grademax), 'weight' => self::number(100 * $item->weight / $weights, 1),
            ]);
        }
        if (count($open) !== 1) {
            $names = implode(', ', array_map(static fn(\stdClass $item): string => $name($item->item), $open));
            return $this->impossible($open ? get_string('calc:manyopen', 'local_privateai', $names)
                : get_string('calc:noneopen', 'local_privateai'))->from($report, '', $url);
        }
        $task = $open[0];
        if ($target <= 0 || $target > $top) {
            return $this->impossible(get_string('calc:badtarget', 'local_privateai', self::number($top)));
        }
        $max = (float)$task->item->grademax;
        // Rounded up, because a little less is not enough. The small part takes away errors of the machine.
        $needed = ceil(($target / $top * $weights - $reached) / $task->weight * $max * 100 - 0.0001) / 100;
        $rows[$name($task->item)] = get_string('calc:itemopen', 'local_privateai', self::number(100 * $task->weight / $weights, 1));
        $values = (object)['needed' => self::number(max(0.0, $needed), 2), 'max' => self::number($max),
            'task' => $name($task->item),
            'best' => self::number(($reached + $task->weight) / $weights * $top, 2)];
        $key = $needed > $max ? 'calc:outofreach' : ($needed <= 0 ? 'calc:alreadyreached' : 'calc:needed');
        return $this->done(get_string($key, 'local_privateai', $values), $rows)->from($report, '', $url);
    }

    /**
     * Grades of a course with simple weighting.
     *
     * @param \grade_category $category Course category.
     * @param int $userid User.
     * @return \stdClass[]|null Fields: item, weight, grade and share (null without a grade). Null when it is not that simple.
     */
    private static function items(\grade_category $category, int $userid): ?array {
        $aggregation = (int)$category->aggregation;
        $known = [GRADE_AGGREGATE_MEAN, GRADE_AGGREGATE_WEIGHTED_MEAN, GRADE_AGGREGATE_WEIGHTED_MEAN2, GRADE_AGGREGATE_SUM];
        $total = $category->load_grade_item();
        if (
            !in_array($aggregation, $known, true) || $category->droplow || $category->keephigh || $total->is_calculated()
                || (int)$total->gradetype !== GRADE_TYPE_VALUE || $total->is_hidden() || (float)$total->grademin != 0
        ) {
            return null;
        }
        $items = [];
        $modinfo = get_fast_modinfo($category->courseid, $userid);
        foreach (\grade_item::fetch_all(['courseid' => $category->courseid]) ?: [] as $item) {
            if ($item->is_course_item() || (int)$item->gradetype === GRADE_TYPE_NONE || (int)$item->gradetype === GRADE_TYPE_TEXT) {
                continue;
            }
            $cm = $item->itemtype === 'mod' ? ($modinfo->get_instances_of($item->itemmodule)[$item->iteminstance] ?? null) : null;
            if ($cm && !$cm->uservisible && !$cm->availableinfo) {
                // The learner does not know that this activity exists.
                return null;
            }
            $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]) ?: null;
            if (self::is_special($item, $grade, $aggregation)) {
                return null;
            }
            $weight = match ($aggregation) {
                GRADE_AGGREGATE_MEAN => 1.0,
                GRADE_AGGREGATE_WEIGHTED_MEAN => (float)$item->aggregationcoef,
                default => (float)$item->grademax,
            };
            if ($weight <= 0) {
                continue;
            }
            $value = $grade?->finalgrade === null ? null : (float)$grade->finalgrade;
            $items[] = (object)['item' => $item, 'weight' => $weight, 'grade' => $value,
                'share' => $value === null ? null : $value / (float)$item->grademax];
        }
        return $items;
    }

    /**
     * Whether a grade item follows a rule that is not calculated here, or is hidden from the user.
     *
     * @param \grade_item $item Item.
     * @param \grade_grade|null $grade Grade of the user.
     * @param int $aggregation Aggregation of the course.
     * @return bool
     */
    private static function is_special(\grade_item $item, ?\grade_grade $grade, int $aggregation): bool {
        return $item->is_category_item() || (int)$item->gradetype !== GRADE_TYPE_VALUE || $item->is_hidden() || $grade?->is_hidden()
            || $grade?->is_excluded() || $item->is_calculated() || (float)$item->grademin != 0 || (float)$item->grademax <= 0
            || ($aggregation === GRADE_AGGREGATE_SUM && (int)$item->weightoverride)
            // Extra credit. In a weighted mean the same field holds the weight.
            || (in_array($aggregation, [GRADE_AGGREGATE_SUM, GRADE_AGGREGATE_WEIGHTED_MEAN2], true)
                && (float)$item->aggregationcoef != 0);
    }
}
