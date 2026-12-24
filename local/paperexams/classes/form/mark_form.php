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

namespace local_paperexams\form;

use local_paperexams\local\exam;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Points for a booklet.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mark_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $form = $this->_form;
        ['instance' => $instance, 'max' => $max, 'grade' => $grade] = $this->_customdata;
        if ($instance) {
            $form->addElement('hidden', 'advancedgradinginstanceid', $instance->get_id());
            $form->setType('advancedgradinginstanceid', PARAM_INT);
            $form->addElement('grading', 'advancedgrading', get_string('mark:points', exam::COMPONENT), [
                'gradinginstance' => $instance]);
        } else if ($max > 0) {
            $form->addElement('float', 'grade', get_string('mark:pointsof', exam::COMPONENT, $max), ['size' => 6]);
            $form->setDefault('grade', $grade);
        } else {
            $form->addElement('select', 'grade', get_string('mark:points', exam::COMPONENT), [
                -1 => get_string('nograde')] + make_grades_menu($max));
            $form->setDefault('grade', $grade === null ? -1 : (int)$grade);
        }
        $buttons = [$form->createElement('submit', 'savenext', get_string('mark:savenext', exam::COMPONENT)),
            $form->createElement('submit', 'save', get_string('mark:save', exam::COMPONENT))];
        $form->addGroup($buttons, 'buttons', '', [' '], false);
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        ['instance' => $instance, 'max' => $max] = $this->_customdata;
        if ($instance && !$instance->validate_grading_element($data['advancedgrading'])) {
            $errors['advancedgrading'] = $instance->default_validation_error_message();
        } else if (!$instance && $max > 0 && is_numeric($data['grade']) && ($data['grade'] < 0 || $data['grade'] > $max)) {
            $errors['grade'] = get_string('mark:range', exam::COMPONENT);
        }
        return $errors;
    }
}
