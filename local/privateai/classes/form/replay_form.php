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

namespace local_privateai\form;

use local_privateai\config;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Question, person and course of the replay sandbox. The page script sends it through the web service.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        // Nothing is saved here, so leaving the page loses nothing.
        $mform->disable_form_change_checker();

        $mform->addElement('autocomplete', 'userid', get_string('replay:user', $c), [], [
            'ajax' => 'core_user/form_user_selector',
            'multiple' => false,
            'noselectionstring' => get_string('replay:nouser', $c),
        ]);
        $mform->addHelpButton('userid', 'replay:user', $c);
        $mform->addElement('course', 'courseid', get_string('course'), ['multiple' => false, 'includefrontpage' => false,
            'noselectionstring' => get_string('replay:allcourses', $c)]);
        $mform->addElement('select', 'mode', get_string('mode', $c), [
            '' => get_string('replay:defaultmode', $c),
            'tutor' => get_string('mode:tutor', $c),
            'socratic' => get_string('mode:socratic', $c),
        ]);
        $mform->addElement('textarea', 'question', get_string('replay:question', $c), ['rows' => 3,
            'maxlength' => config::max_question_length()]);
        $mform->setType('question', PARAM_RAW);
        $mform->addElement('submit', 'submitbutton', get_string('replay:run', $c));
    }
}
