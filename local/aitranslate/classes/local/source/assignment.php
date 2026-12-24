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

namespace local_aitranslate\local\source;

use local_aitranslate\local\material;

/**
 * Descriptions of assignments. Activity instructions stay out, because they can be secret until a learner starts.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assignment implements source {
    #[\Override]
    public function materials(\cm_info $cm): array {
        global $DB;
        $assign = $DB->get_record('assign', ['id' => $cm->instance], 'id, name, intro, introformat', MUST_EXIST);
        return [new material(
            $cm,
            0,
            $assign->name,
            (string)$assign->intro,
            (int)$assign->introformat,
            ['mod_assign', 'intro', null],
            new \moodle_url('/mod/assign/view.php', ['id' => $cm->id])
        )];
    }

    #[\Override]
    public function can_read(material $material): bool {
        global $CFG, $DB, $USER;
        $context = $material->cm->context;
        if (!has_capability('mod/assign:view', $context)) {
            return false;
        }
        // The same rule as in the assignment: a description can wait for the day submissions open.
        if (
            $DB->get_field('assign', 'alwaysshowdescription', ['id' => $material->cm->instance])
                || has_capability('mod/assign:grade', $context)
        ) {
            return true;
        }
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($context, $material->cm, $material->cm->get_course());
        // Some learners and groups begin on another day.
        $assign->update_effective_access((int)$USER->id);
        return time() > $assign->get_instance((int)$USER->id)->allowsubmissionsfromdate;
    }
}
