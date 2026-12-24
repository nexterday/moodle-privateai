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

use local_privateai\local\engine;
use tool_privateai_tune\local\page;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form to order a training.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $c = pairs::COMPONENT;
        $bases = engine::tuning()['bases'];
        $form->addElement('select', 'base', get_string('base', $c), array_combine($bases, $bases));
        $form->addHelpButton('base', 'base', $c);
        $form->addElement('text', 'name', get_string('name', $c), ['size' => 40, 'maxlength' => 60]);
        $form->setType('name', PARAM_RAW_TRIMMED);
        $form->addRule('name', null, 'required', null, 'client');
        $form->addHelpButton('name', 'name', $c);
        $boxes = [];
        foreach (pairs::counts() as $id => $count) {
            $label = get_string('courseof', $c, ['name' => s(page::course($id)), 'count' => $count]);
            $boxes[] = $form->createElement('advcheckbox', $id, '', $label);
        }
        $form->addGroup($boxes, 'courses', get_string('courses', $c), '<br>');
        $form->addElement('textarea', 'instruction', get_string('instruction', $c), ['rows' => 3, 'cols' => 70]);
        $form->setType('instruction', PARAM_RAW_TRIMMED);
        $form->addHelpButton('instruction', 'instruction', $c);
        foreach (['remembers', 'licence'] as $name) {
            $form->addElement('checkbox', $name, get_string("confirm:$name", $c));
            $form->addRule($name, null, 'required', null, 'client');
        }
        $this->add_action_buttons(true, get_string('order', $c));
    }

    #[\Override]
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $c = pairs::COMPONENT;
        $counts = array_intersect_key(pairs::counts(), array_filter((array)($data['courses'] ?? [])));
        $least = engine::tuning()['least'];
        $most = engine::tuning()['most'];
        if (array_sum($counts) > $most) {
            $errors['courses'] = get_string('error:toomuch', $c, ['most' => $most, 'found' => array_sum($counts)]);
        }
        if (array_sum($counts) < $least) {
            $errors['courses'] = get_string('error:toofew', $c, ['least' => $least, 'found' => array_sum($counts)]);
        }
        if (!runs::is_name((string)$data['name'])) {
            $errors['name'] = get_string('error:name', $c);
        } else if ($DB->record_exists(runs::TABLE, ['name' => $data['name']])) {
            $errors['name'] = get_string('error:nameused', $c);
        }
        if (\core_text::strlen((string)$data['instruction']) > runs::MAX_INSTRUCTION) {
            $errors['instruction'] = get_string('error:toolong', $c, runs::MAX_INSTRUCTION);
        }
        return $errors;
    }
}
