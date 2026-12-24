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

use assignfeedback_privateai\local\ai_log;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A learner says how they used AI.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class log_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'assignfeedback_privateai';
        $mform->addElement('text', 'tool', get_string('log:tool', $c), ['size' => 40, 'maxlength' => 255]);
        $mform->setType('tool', PARAM_TEXT);
        $mform->addRule('tool', null, 'required', null, 'client');
        $mform->addHelpButton('tool', 'log:tool', $c);
        $purposes = array_combine(ai_log::PURPOSES, array_map(
            static fn(string $purpose): string => get_string('purpose:' . $purpose, $c),
            ai_log::PURPOSES
        ));
        $mform->addElement('select', 'purpose', get_string('log:purpose', $c), $purposes);
        $mform->addElement('textarea', 'note', get_string('log:note', $c), ['rows' => 4, 'cols' => 60, 'maxlength' => 2000]);
        $mform->setType('note', PARAM_TEXT);
        $mform->addRule('note', null, 'required', null, 'client');
        $mform->addHelpButton('note', 'log:note', $c);
        $this->add_action_buttons(false, get_string('log:add', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (['tool', 'note'] as $field) {
            if (trim($data[$field]) === '') {
                $errors[$field] = get_string('required');
            }
        }
        return $errors;
    }
}
