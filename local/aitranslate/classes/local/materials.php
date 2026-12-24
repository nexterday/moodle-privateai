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

/**
 * Finds the texts of a course that can be translated.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class materials {
    /**
     * @var string[] Classes by kind of activity. Quiz questions are left out, because a small error can change the right answer.
     */
    private const SOURCES = ['page' => source\page::class, 'book' => source\book::class, 'assign' => source\assignment::class];

    /**
     * Texts of a course the current user may translate, in the order of the course.
     *
     * @param \stdClass $course Course.
     * @return material[]
     */
    public static function of_course(\stdClass $course): array {
        $found = [];
        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->get_sections() as $cmids) {
            foreach ($cmids as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if (
                    isset(self::SOURCES[$cm->modname]) && $cm->uservisible && !$cm->deletioninprogress
                        && has_capability(translations::CAPABILITY, $cm->context)
                ) {
                    $found = array_merge($found, self::source($cm)->materials($cm));
                }
            }
        }
        return $found;
    }

    /**
     * One text.
     *
     * @param \cm_info $cm Activity.
     * @param int $partid Chapter, 0 when the activity has one text.
     * @return material|null Null when it is gone.
     */
    public static function get(\cm_info $cm, int $partid): ?material {
        foreach (isset(self::SOURCES[$cm->modname]) ? self::source($cm)->materials($cm) : [] as $material) {
            if ($material->partid === $partid) {
                return $material;
            }
        }
        return null;
    }

    /**
     * Whether the current user may read the original. They must be able to enter the activity.
     *
     * @param \cm_info $cm Activity.
     * @param int $partid Chapter.
     * @return bool
     */
    public static function can_read(\cm_info $cm, int $partid): bool {
        $material = self::get($cm, $partid);
        return $material && self::source($cm)->can_read($material);
    }

    /**
     * Texts of an activity the current user may read.
     *
     * @param \cm_info $cm Activity.
     * @return material[]
     */
    public static function readable(\cm_info $cm): array {
        $source = self::source($cm);
        return array_values(array_filter($source->materials($cm), [$source, 'can_read']));
    }

    /**
     * Source for an activity.
     *
     * @param \cm_info $cm Activity.
     * @return source\source
     */
    private static function source(\cm_info $cm): source\source {
        $class = self::SOURCES[$cm->modname];
        return new $class();
    }
}
