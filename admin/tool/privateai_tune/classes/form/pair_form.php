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

namespace tool_privateai_tune\form;

use tool_privateai_tune\local\pairs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form for one example. Custom data: context (course).
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pair_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $c = pairs::COMPONENT;
        $form->addElement('hidden', 'edit');
        $form->setType('edit', PARAM_INT);
        $form->addElement('textarea', 'question', get_string('question', $c), ['rows' => 3, 'cols' => 70]);
        $form->setType('question', PARAM_RAW);
        $form->addRule('question', null, 'required', null, 'client');
        $form->addElement('textarea', 'answer', get_string('answer', $c), ['rows' => 8, 'cols' => 70]);
        $form->setType('answer', PARAM_RAW);
        $form->addRule('answer', null, 'required', null, 'client');
        $form->addHelpButton('answer', 'answer', $c);
        $form->addElement('checkbox', 'checked', get_string('checked', $c));
        $form->addRule('checked', null, 'required', null, 'client');
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        return parent::validation($data, $files)
            + pairs::problems($this->_customdata['context'], (string)$data['question'], (string)$data['answer']);
    }
}
