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

namespace local_aivideo\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_aivideo\local\captions;
use local_aivideo\local\dialogues;
use local_aivideo\local\practices;

/**
 * The speaking exercises of a course with the dialogues of the user.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class practices_page implements renderable, templatable {
    /** @var int Earlier dialogues shown for an exercise. */
    private const MAX_SHOWN = 5;

    /**
     * Constructor.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @param bool $canstart Whether a dialogue can begin now.
     */
    public function __construct(
        /** @var \context_course Course. */
        private readonly \context_course $context,
        /** @var int User. */
        private readonly int $userid,
        /** @var bool Whether a dialogue can begin now. */
        private readonly bool $canstart,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $courseid = (int)$this->context->instanceid;
        $canmanage = practices::can_manage($this->context, $this->userid);
        $canpractise = practices::can_practise($this->context, $this->userid);
        $learners = $canmanage ? practices::learners($this->context, $this->userid) : [];
        $dialogues = [];
        foreach ($canpractise ? dialogues::of_user($courseid, $this->userid) : [] as $dialogue) {
            $dialogues[$dialogue->practiceid][] = $dialogue;
        }
        $rows = [];
        foreach (practices::in_course($courseid, $canmanage) as $practice) {
            $own = $dialogues[$practice->id] ?? [];
            $isopen = in_array(dialogues::OPEN, array_column($own, 'status'), true);
            $rows[] = [
                'id' => $practice->id,
                'title' => format_string($practice->title, true, ['context' => $this->context]),
                'situation' => $practice->situation !== '' ? $practice->situation : $practice->role,
                'language' => captions::language_name($practice->language),
                'level' => $practice->level,
                'hidden' => !$practice->visible,
                'learners' => $canmanage
                    ? get_string('practice:learners', 'local_aivideo', $learners[$practice->id] ?? 0) : '',
                'canstart' => $this->canstart && $canpractise,
                'startlabel' => get_string($isopen ? 'practice:continue' : 'practice:start', 'local_aivideo'),
                'hasdialogues' => (bool)$own,
                'dialogues' => array_map($this->dialogue(...), array_slice($own, 0, self::MAX_SHOWN)),
                'editurl' => (new \moodle_url('/local/aivideo/practice_edit.php', ['courseid' => $courseid,
                    'id' => $practice->id]))->out(false),
            ];
        }
        return [
            'actionurl' => (new \moodle_url('/local/aivideo/practice.php', ['courseid' => $courseid]))->out(false),
            'newurl' => (new \moodle_url('/local/aivideo/practice_edit.php', ['courseid' => $courseid]))->out(false),
            'sesskey' => sesskey(),
            'canmanage' => $canmanage,
            'haspractices' => (bool)$rows,
            'practices' => $rows,
            'privacy' => get_string('practice:privacy', 'local_aivideo', (int)(dialogues::KEEP / DAYSECS)),
        ];
    }

    /**
     * An earlier dialogue of the user.
     *
     * @param \stdClass $dialogue Dialogue.
     * @return array
     */
    private function dialogue(\stdClass $dialogue): array {
        return [
            'url' => (new \moodle_url('/local/aivideo/dialogue.php', ['id' => $dialogue->id]))->out(false),
            'date' => userdate($dialogue->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'finished' => $dialogue->status === dialogues::FINISHED,
        ];
    }
}
