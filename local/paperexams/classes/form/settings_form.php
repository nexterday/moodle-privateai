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
use local_paperexams\local\suggestions;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Settings of an exam on paper.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $c = exam::COMPONENT;
        $form = $this->_form;
        $form->addElement('text', 'length', get_string('settings:length', $c), ['size' => 4]);
        $form->setType('length', PARAM_INT);
        $form->setDefault('length', 4);
        $form->addHelpButton('length', 'settings:length', $c);
        $form->addElement('date_time_selector', 'reviewuntil', get_string('settings:reviewuntil', $c), ['optional' => true]);
        $form->addHelpButton('reviewuntil', 'settings:reviewuntil', $c);
        if (suggestions::is_allowed()) {
            $form->addElement('header', 'suggestheader', get_string('suggest', $c));
            $form->setExpanded('suggestheader');
            $form->addElement('static', 'suggestabout', '', get_string('suggest:exam_about', $c));
            $form->addElement('select', 'suggest', get_string('suggest:exam', $c), [0 => get_string('no'),
                suggestions::COMPARED => get_string('suggest:compared', $c),
                suggestions::SHOWN => get_string('suggest:shown', $c)]);
            $form->addHelpButton('suggest', 'suggest:exam', $c);
            $form->addElement('textarea', 'questions', get_string('suggest:questions', $c), ['rows' => 8,
                'maxlength' => suggestions::QUESTIONS]);
            $form->setType('questions', PARAM_RAW);
            $form->addHelpButton('questions', 'suggest:questions', $c);
            $form->hideIf('questions', 'suggest', 'eq', 0);
        }
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['length'] < 1 || $data['length'] > exam::LONGEST) {
            $errors['length'] = get_string('settings:range', exam::COMPONENT, exam::LONGEST);
        }
        $text = trim($data['questions'] ?? '');
        if (!empty($data['suggest']) && ($text === '' || \core_text::strlen($text) > suggestions::QUESTIONS)) {
            $errors['questions'] = get_string('suggest:questions_needed', exam::COMPONENT, suggestions::QUESTIONS);
        }
        return $errors;
    }
}
