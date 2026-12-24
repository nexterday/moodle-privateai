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

use local_privateai\local\teacher_questions;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Answer of a teacher. Custom data: questions (rows with id, name, question and userid), audiences (names by number) and names
 * (learners who must not be named in a shared answer).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher_answer_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        foreach (['courseid' => PARAM_INT, 'id' => PARAM_INT, 'questions' => PARAM_SEQUENCE] as $name => $type) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }
        foreach ($this->_customdata['questions'] as $i => $row) {
            // Similar is not the same, so every question is shown and can be left out.
            $mform->addElement('advcheckbox', 'use' . $row->id, $i ? '' : get_string('asked:for', $c), s($row->name) . ': '
                . s($row->question));
            $mform->setDefault('use' . $row->id, 1);
        }
        $mform->addElement('textarea', 'answer', get_string('asked:answer', $c), ['rows' => 8, 'cols' => 80,
            'maxlength' => teacher_questions::MAX_ANSWER]);
        $mform->setType('answer', PARAM_RAW);
        $mform->addRule('answer', null, 'required', null, 'client');
        $mform->addHelpButton('answer', 'asked:answer', $c);

        $mform->addElement('select', 'audience', get_string('asked:audience', $c), $this->_customdata['audiences']);
        $mform->addHelpButton('audience', 'asked:audience', $c);
        $mform->addElement('static', 'warning', '', \html_writer::div(
            get_string('asked:sharewarning', $c),
            'alert alert-warning mb-0'
        ));
        $mform->hideIf('warning', 'audience', 'eq', teacher_questions::ASKERS);
        $mform->addElement('textarea', 'question', get_string('asked:sharedquestion', $c), ['rows' => 2, 'cols' => 80]);
        $mform->setType('question', PARAM_TEXT);
        $mform->addHelpButton('question', 'asked:sharedquestion', $c);
        $mform->hideIf('question', 'audience', 'eq', teacher_questions::ASKERS);
        $mform->addElement('date_selector', 'timeend', get_string('asked:timeend', $c), ['optional' => true]);
        $mform->addHelpButton('timeend', 'asked:timeend', $c);
        $mform->hideIf('timeend', 'audience', 'eq', teacher_questions::ASKERS);
        $mform->addElement('advcheckbox', 'namesok', '', get_string('asked:namesok', $c));
        $mform->hideIf('namesok', 'audience', 'eq', teacher_questions::ASKERS);
        $this->add_action_buttons(true, get_string('asked:save', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $c = 'local_privateai';
        $answer = trim((string)$data['answer']);
        if ($answer === '') {
            $errors['answer'] = get_string('required');
        } else if (\core_text::strlen($answer) > teacher_questions::MAX_ANSWER) {
            $errors['answer'] = get_string('asked:toolong', $c, teacher_questions::MAX_ANSWER);
        }
        $rows = $this->_customdata['questions'];
        if ($rows && !array_filter($rows, static fn(\stdClass $row): bool => !empty($data['use' . $row->id]))) {
            $errors['use' . reset($rows)->id] = get_string('asked:chooseone', $c);
        }
        if ((int)$data['audience'] === teacher_questions::ASKERS) {
            return $errors;
        }
        if (trim((string)$data['question']) === '') {
            $errors['question'] = get_string('required');
        }
        if (!empty($data['timeend']) && $data['timeend'] <= time()) {
            $errors['timeend'] = get_string('asked:timeendpast', $c);
        }
        $names = teacher_questions::names_in($data['question'] . "\n" . $answer, $this->_customdata['names']);
        if ($names && empty($data['namesok'])) {
            $errors['namesok'] = get_string('asked:hasnames', $c, s(implode(', ', $names)));
        }
        return $errors;
    }
}
