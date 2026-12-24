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

namespace local_aivideo\external;

use local_aivideo\local\dialogues;
use local_aivideo\local\practices;

/**
 * Lets a learner, and nobody else, work on one of their dialogues.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait dialogue_access {
    /**
     * The dialogue of the current user and its exercise, ready to go on. The session is closed: speech and models are slow, and
     * the other tabs of the learner must not wait.
     *
     * @param int $id Dialogue.
     * @return \stdClass[] Exercise and dialogue.
     */
    private static function open_dialogue(int $id): array {
        global $USER;
        $dialogue = dialogues::get($id);
        $practice = $dialogue && $dialogue->userid === (int)$USER->id ? practices::get($dialogue->practiceid) : null;
        if (!$practice) {
            throw new \moodle_exception('error:nodialogue', 'local_aivideo');
        }
        $context = \context_course::instance($practice->courseid);
        self::validate_context($context);
        require_capability('local/aivideo:voicelab', $context);
        if (!$practice->visible && !practices::can_manage($context, (int)$USER->id)) {
            throw new \moodle_exception('error:practicehidden', 'local_aivideo');
        }
        $obstacle = practices::obstacle($context);
        if ($obstacle !== '') {
            throw new \moodle_exception('error:resting', 'local_aivideo', '', $obstacle);
        }
        \core\session\manager::write_close();
        return [$practice, $dialogue];
    }
}
