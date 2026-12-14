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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_privateai\quiz_tools;

/**
 * Options for generating draft questions from course material.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizgen_form extends \moodleform {
    /**
     * Definition. Custom data: courseid, activities (cmid => name).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('text', 'topic', get_string('quizgen:topic', $c), ['size' => 50, 'maxlength' => 200]);
        $mform->setType('topic', PARAM_TEXT);
        $mform->addHelpButton('topic', 'quizgen:topic', $c);

        $mform->addElement(
            'select',
            'cmid',
            get_string('quizgen:source', $c),
            [0 => get_string('quizgen:wholecourse', $c)] + $this->_customdata['activities']
        );
        $mform->addHelpButton('cmid', 'quizgen:source', $c);

        $mform->addElement('select', 'count', get_string('quizgen:count', $c), array_combine(range(1, 30), range(1, 30)));
        $mform->setDefault('count', 10);

        $types = [];
        foreach (quiz_tools::TYPES as $type) {
            $types[] = $mform->createElement('advcheckbox', $type, '', get_string('pluginname', 'qtype_' . $type));
        }
        $mform->addGroup($types, 'types', get_string('quizgen:types', $c), ' ', true);
        $mform->setDefault('types[multichoice]', 1);

        $mform->addElement('select', 'difficulty', get_string('quizgen:difficulty', $c), [
            'easy' => get_string('quizgen:easy', $c),
            'medium' => get_string('quizgen:medium', $c),
            'hard' => get_string('quizgen:hard', $c),
        ]);
        $mform->setDefault('difficulty', 'medium');

        $mform->addElement('text', 'category', get_string('quizgen:category', $c), ['size' => 40]);
        $mform->setType('category', PARAM_TEXT);
        $mform->setDefault('category', get_string('quizgen:defaultcategory', $c));
        $mform->addHelpButton('category', 'quizgen:category', $c);

        $this->add_action_buttons(false, get_string('quizgen:generate', $c));
    }

    /**
     * At least one question type.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_filter((array)($data['types'] ?? []))) {
            $errors['types'] = get_string('quizgen:notypes', 'local_privateai');
        }
        return $errors;
    }
}
