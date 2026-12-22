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

use local_privateai\local\policy;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Options for switching a breaker on. Custom data: state from policy::get().
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class breaker_form extends \moodleform {
    #[\Override]
    protected function get_form_identifier() {
        // The page shows one form per breaker.
        return parent::get_form_identifier() . '_' . $this->_customdata['state']['breaker'];
    }

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $state = $this->_customdata['state'];
        $mform->addElement('hidden', 'breaker', $state['breaker']);
        $mform->setType('breaker', PARAM_ALPHA);

        if ($state['breaker'] === policy::LOCKDOWN) {
            $mform->addElement('select', 'scope', get_string('breaker:scope', $c), [
                policy::SCOPE_SITE => get_string('breaker:scope_site', $c),
                policy::SCOPE_EXAMS => get_string('breaker:scope_exams', $c),
            ]);
            $mform->addHelpButton('scope', 'breaker:scope', $c);
            $mform->setDefault('scope', $state['scope']);
            $mform->addElement(
                'autocomplete',
                'categories',
                get_string('breaker:categories', $c),
                \core_course_category::make_categories_list(),
                ['multiple' => true]
            );
            $mform->hideIf('categories', 'scope', 'neq', policy::SCOPE_EXAMS);
            $mform->setDefault('categories', $state['categories']);
            $mform->addElement('advcheckbox', 'teachers', get_string('breaker:teachers', $c));
            $mform->addHelpButton('teachers', 'breaker:teachers', $c);
            $mform->setDefault('teachers', (int)$state['teachers']);
            $mform->addElement('date_time_selector', 'from', get_string('breaker:from', $c), ['optional' => true]);
            $mform->setDefault('from', $state['on'] ? $state['from'] : 0);
        }
        $mform->addElement('date_time_selector', 'until', get_string('breaker:until', $c), ['optional' => true]);
        $mform->addHelpButton('until', 'breaker:until', $c);
        $mform->setDefault('until', $state['on'] ? $state['until'] : 0);
        $mform->addElement('text', 'reason', get_string('breaker:reason', $c), ['size' => 50, 'maxlength' => policy::MAX_REASON]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addHelpButton('reason', 'breaker:reason', $c);
        $mform->setDefault('reason', $state['reason']);

        $this->add_action_buttons(false, get_string($state['on'] ? 'savechanges' : 'breaker:turnon', $state['on'] ? '' : $c));
    }

    /**
     * Check that dates and categories fit together.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (policy::validate($data) as $field => $key) {
            $errors[$field] = get_string($key, 'local_privateai');
        }
        return $errors;
    }
}
