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
 * A test question. Custom data: courseid, activities (name by course module id).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class golden_question_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        foreach (['courseid' => $this->_customdata['courseid'], 'id' => 0] as $name => $value) {
            $mform->addElement('hidden', $name, $value);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('textarea', 'question', get_string('golden:question', $c), ['rows' => 2, 'cols' => 60,
            'maxlength' => config::max_question_length()]);
        $mform->setType('question', PARAM_TEXT);
        $mform->addRule('question', null, 'required', null, 'client');
        $mform->addHelpButton('question', 'golden:question', $c);
        $mform->addElement('select', 'cmid', get_string('golden:cmid', $c), [0 => get_string('golden:any', $c)]
            + $this->_customdata['activities']);
        $mform->addHelpButton('cmid', 'golden:cmid', $c);
        $this->add_action_buttons(!empty($this->_customdata['editing']), get_string('golden:save', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string)$data['question']) === '') {
            $errors['question'] = get_string('required');
        } else if (\core_text::strlen($data['question']) > config::max_question_length()) {
            $errors['question'] = get_string('error:toolong', 'local_privateai', config::max_question_length());
        }
        return $errors;
    }
}
