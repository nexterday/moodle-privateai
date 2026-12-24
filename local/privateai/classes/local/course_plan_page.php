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
 * Data for the pages of the course builder.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_plan_page {
    /**
     * Address of the course builder.
     *
     * @param int $courseid Course.
     * @param array $params More parameters.
     * @return \moodle_url
     */
    public static function url(int $courseid, array $params = []): \moodle_url {
        return new \moodle_url('/local/privateai/coursebuilder.php', ['courseid' => $courseid] + $params);
    }

    /**
     * Plans of the current user in a course, for local_privateai/course_plans.
     *
     * @param int $courseid Course.
     * @return array
     */
    public static function export_list(int $courseid): array {
        $plans = [];
        foreach (course_plan::mine($courseid) as $plan) {
            $isready = $plan->status === course_plan::REVIEW;
            $plans[] = [
                'name' => $plan->name,
                'url' => self::url($courseid, ['id' => $plan->id])->out(false),
                'changed' => userdate((int)$plan->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                'state' => get_string($isready ? 'builder:ready' : 'builder:planning', 'local_privateai'),
                'isready' => $isready,
            ];
        }
        return ['plans' => $plans, 'hasplans' => (bool)$plans];
    }

    /**
     * A plan, for local_privateai/course_plan.
     *
     * @param \stdClass $plan Plan.
     * @param \stdClass $course Course.
     * @return array
     */
    public static function export(\stdClass $plan, \stdClass $course): array {
        $isready = $plan->status === course_plan::REVIEW;
        $failure = course_plan::failure($plan);
        return [
            'planid' => $plan->id,
            'courseid' => $plan->courseid,
            'name' => $plan->name,
            'actionurl' => self::url($plan->courseid)->out(false),
            'backurl' => self::url($plan->courseid)->out(false),
            'sesskey' => sesskey(),
            'failure' => (string)$failure,
            'progress' => $isready || $failure !== null ? '' : course_planner::progress($plan),
            'board' => $isready ? self::export_board($plan, $course) : null,
        ];
    }

    /**
     * The board with sections and activities.
     *
     * @param \stdClass $plan Plan.
     * @param \stdClass $course Course.
     * @return array
     */
    private static function export_board(\stdClass $plan, \stdClass $course): array {
        $types = course_builder::types($course, $plan->userid);
        $untitled = get_string('builder:untitled', 'local_privateai');
        $items = [];
        $sections = [];
        $number = 0;
        foreach ($plan->data['sections'] as $i => $section) {
            $cards = [];
            foreach ($section['cards'] as $card) {
                // The site can have lost an activity type since the plan was made.
                $card['type'] = in_array($card['type'], $types, true) ? $card['type'] : $types[0];
                $key = 'card' . ++$number;
                $items[$key] = $card;
                $cards[] = ['key' => $key, 'name' => $card['title'] ?: $untitled, 'type' => self::type_name($card['type'])];
            }
            $key = 'section' . ($i + 1);
            $items[$key] = ['title' => $section['title'], 'summary' => $section['summary']];
            $sections[] = ['key' => $key, 'name' => $section['title'] ?: $untitled, 'cards' => $cards];
        }
        $unread = array_map(static fn(string $name): array => ['name' => $name], $plan->data['unread'] ?? []);
        return [
            'version' => $plan->version,
            'items' => json_encode($items),
            'sections' => $sections,
            'types' => array_map(
                static fn(string $type): array => ['type' => $type, 'name' => self::type_name($type)],
                $types
            ),
            'unread' => $unread,
            'hasunread' => (bool)$unread,
            'iscut' => !empty($plan->data['cut']),
            'canbuild' => course_builder::has_sections($course),
            'maxsections' => course_plan::MAX_SECTIONS,
            'maxcards' => course_plan::MAX_CARDS,
            'maxname' => course_plan::MAX['name'],
            'maxtitle' => course_plan::MAX['title'],
            'maxsummary' => course_plan::MAX['summary'],
            'maxdescription' => course_plan::MAX['description'],
        ];
    }

    /**
     * Name of an activity type.
     *
     * @param string $type Type.
     * @return string
     */
    private static function type_name(string $type): string {
        return $type === 'h5pactivity' ? get_string('builder:flashcards', 'local_privateai') : get_string('modulename', $type);
    }
}
