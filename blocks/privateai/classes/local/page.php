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

namespace block_privateai\local;

/**
 * What all pages of the block have in common.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /**
     * Open a page in a course.
     *
     * @param \stdClass $course Course the user is logged in to.
     * @param string $script File in the folder of the block.
     * @param string $title Text of the title.
     * @param string[] $capabilities One of these is needed.
     * @param array $params More parameters of the address.
     * @return array Context of the course and the address.
     */
    public static function open(
        \stdClass $course,
        string $script,
        string $title,
        array $capabilities,
        array $params = []
    ): array {
        global $PAGE;
        $context = \context_course::instance($course->id);
        if ((int)$course->id === (int)SITEID) {
            throw new \moodle_exception('invalidcourseid');
        }
        // As an administrator somebody can do everything, but is no learner.
        if (!has_any_capability($capabilities, $context, null, $capabilities !== [gate::PRACTISE])) {
            throw new \required_capability_exception($context, $capabilities[0], 'nopermissions', '');
        }
        $url = new \moodle_url('/blocks/privateai/' . $script, ['courseid' => $course->id] + $params);
        $PAGE->set_url($url);
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title(get_string($title, gate::COMPONENT) . ': '
            . format_string($course->shortname, true, ['context' => $context]));
        $PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
        return [$context, $url];
    }

    /**
     * Share of something in percent.
     *
     * @param int $part Part.
     * @param int $all All.
     * @return int
     */
    public static function percent(int $part, int $all): int {
        return $all ? (int)round(100 * $part / $all) : 0;
    }

    /**
     * Questions a class found difficult, for the template block_privateai/difficult.
     *
     * @param array[] $questions See lesson::difficult().
     * @return array[]
     */
    public static function difficult(array $questions): array {
        return array_map(static fn(array $question): array => $question + [
            'percent' => self::percent($question['count'], $question['of']),
            'short' => shorten_text($question['text'], 300),
        ], $questions);
    }
}
