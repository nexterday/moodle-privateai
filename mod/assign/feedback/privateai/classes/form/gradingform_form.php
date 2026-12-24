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

namespace assignfeedback_privateai\form;

use assignfeedback_privateai\local\criterion;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * What a rubric or marking guide should look like. Custom data: method.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'assignfeedback_privateai';
        $mform->addElement('textarea', 'notes', get_string('form:notes', $c), ['rows' => 5, 'cols' => 60]);
        $mform->setType('notes', PARAM_TEXT);
        $mform->addHelpButton('notes', 'form:notes', $c);
        $mform->addElement('select', 'criteria', get_string('form:criteria', $c), array_combine(range(2, 8), range(2, 8)));
        $mform->setDefault('criteria', 4);
        if ($this->_customdata['method'] === criterion::RUBRIC) {
            $mform->addElement('select', 'levels', get_string('form:levels', $c), array_combine(range(2, 6), range(2, 6)));
            $mform->setDefault('levels', 4);
        }
        $this->add_action_buttons(true, get_string('form:start', $c));
    }
}
