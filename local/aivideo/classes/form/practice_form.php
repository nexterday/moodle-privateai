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

namespace local_aivideo\form;

use local_aivideo\local\practices;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A speaking exercise.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class practice_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_aivideo';
        foreach (['courseid', 'id'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('text', 'title', get_string('practice:name', $c), ['size' => 60,
            'maxlength' => practices::MAX['title'], 'placeholder' => get_string('practice:name_example', $c)]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', get_string('required'), 'required');

        $languages = array_filter(
            get_string_manager()->get_list_of_languages(),
            static fn(string|int $code): bool => strlen((string)$code) === 2,
            ARRAY_FILTER_USE_KEY
        );
        $mform->addElement('select', 'language', get_string('practice:language', $c), $languages);
        $levels = [];
        foreach (practices::LEVELS as $level) {
            $levels[$level] = get_string('practice:level_' . strtolower($level), $c);
        }
        $mform->addElement('select', 'level', get_string('practice:level', $c), $levels);
        $mform->setDefault('level', 'A2');
        $mform->addHelpButton('level', 'practice:level', $c);

        foreach (['role', 'situation', 'goals'] as $name) {
            $mform->addElement('textarea', $name, get_string('practice:' . $name, $c), ['rows' => 3, 'cols' => 60,
                'maxlength' => practices::MAX[$name], 'placeholder' => get_string("practice:{$name}_example", $c)]);
            $mform->setType($name, PARAM_TEXT);
        }
        $mform->addRule('role', get_string('required'), 'required');
        $mform->addElement(
            'select',
            'maxturns',
            get_string('practice:turns', $c),
            array_combine(practices::TURNS, practices::TURNS)
        );
        $mform->setDefault('maxturns', 8);
        $mform->addHelpButton('maxturns', 'practice:turns', $c);
        $mform->addElement('advcheckbox', 'visible', get_string('practice:visible', $c), get_string('practice:visible_label', $c));
        $mform->setDefault('visible', 1);
        $this->add_action_buttons();
    }
}
