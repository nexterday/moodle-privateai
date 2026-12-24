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

namespace local_paperexams\form;

use local_paperexams\local\exam;
use local_paperexams\local\suggestions;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A teacher compares what a model read with the scan, before points are suggested.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $c = exam::COMPONENT;
        $form = $this->_form;
        $form->addElement('textarea', 'answer', get_string('check:text', $c), ['rows' => 16, 'maxlength' => suggestions::LONGEST]);
        $form->setType('answer', PARAM_RAW);
        $form->setDefault('answer', $this->_customdata['text']);
        $form->addElement('checkbox', 'compared', '', get_string('check:compared', $c));
        if ($this->_customdata['outside']) {
            $form->addElement('checkbox', 'allowed', '', get_string('upload:allowed', $c));
        }
        $form->addGroup([$form->createElement('submit', 'startnext', get_string('check:startnext', $c)),
            $form->createElement('submit', 'start', get_string('check:start', $c))], 'buttons', '', [' '], false);
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $c = exam::COMPONENT;
        $text = trim($data['answer']);
        if ($text === '' || \core_text::strlen($text) > suggestions::LONGEST) {
            $errors['answer'] = get_string('check:length', $c, suggestions::LONGEST);
        }
        if (empty($data['compared'])) {
            $errors['compared'] = get_string('check:needed', $c);
        }
        if ($this->_customdata['outside'] && empty($data['allowed'])) {
            $errors['allowed'] = get_string('check:needed', $c);
        }
        return $errors;
    }
}
