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

namespace tool_privateai_workflows\form;

use tool_privateai_workflows\local\recipe;

/**
 * Fills in the blanks of a recipe.
 *
 * Custom data: recipe, courseid.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recipe_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = recipe::COMPONENT;
        $recipe = $this->_customdata['recipe'];
        foreach (array_keys($recipe->blanks) as $name) {
            if ($name === 'quiz') {
                $mform->addElement('select', 'quiz', get_string('blank:quiz', $c), $this->quizzes());
            } else {
                $mform->addElement('text', $name, get_string('blank:' . $name, $c), ['size' => 4, 'inputmode' => 'numeric']);
            }
            $mform->setType($name, PARAM_INT);
            $mform->addHelpButton($name, 'blank:' . $name, $c);
        }
        $mform->addGroup([
            $mform->createElement('submit', 'previewbutton', get_string('preview', $c), null, null, [
                'customclassoverride' => 'btn-secondary']),
            $mform->createElement('submit', 'submitbutton', get_string('switchon', $c)),
            $mform->createElement('cancel'),
        ], 'buttons', '', ' ', false);
        $mform->closeHeaderBefore('buttons');
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach ($this->_customdata['recipe']->blanks as $name => [, $least, $most]) {
            if ($name !== 'quiz' && ($data[$name] < $least || $data[$name] > $most)) {
                $errors[$name] = get_string('error:range', recipe::COMPONENT, ['least' => $least, 'most' => $most]);
            }
        }
        return $errors;
    }

    /**
     * Quizzes of the course the teacher can see.
     *
     * @return string[] Names by id.
     */
    private function quizzes(): array {
        $names = [0 => get_string('allquizzes', recipe::COMPONENT)];
        foreach (get_fast_modinfo($this->_customdata['courseid'])->get_instances_of('quiz') as $cm) {
            if ($cm->uservisible) {
                $names[(int)$cm->instance] = $cm->get_formatted_name();
            }
        }
        return $names;
    }
}
