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

namespace tool_privateai_gateway\form;

use tool_privateai_gateway\local\keys;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form for an access key.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class key_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $c = keys::COMPONENT;
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $form->addElement('text', 'name', get_string('key:name', $c), ['size' => 50, 'maxlength' => 255]);
        $form->setType('name', PARAM_TEXT);
        $form->addRule('name', null, 'required', null, 'client');
        $form->addHelpButton('name', 'key:name', $c);
        $form->addElement('advcheckbox', 'enabled', get_string('key:enabled', $c));
        $form->setDefault('enabled', 1);
        $form->addElement('advcheckbox', 'maychat', get_string('key:maychat', $c));
        $form->setDefault('maychat', 1);
        $form->addElement('advcheckbox', 'mayembed', get_string('key:mayembed', $c));
        $form->addHelpButton('mayembed', 'key:mayembed', $c);
        $form->addElement('date_selector', 'timeexpires', get_string('key:timeexpires', $c), ['optional' => true]);
        $form->setDefault('timeexpires', time() + YEARSECS);

        $form->addElement('header', 'limits', get_string('key:limits', $c));
        $form->setExpanded('limits');
        foreach (['dailyrequests' => 1000, 'dailytokens' => 500000] as $name => $default) {
            $form->addElement('text', $name, get_string("key:$name", $c), ['size' => 12]);
            $form->setType($name, PARAM_INT);
            $form->setDefault($name, $default);
            $form->addHelpButton($name, "key:$name", $c);
        }
        $form->addElement('select', 'maxparallel', get_string('key:parallel', $c), array_combine(
            range(1, keys::MAX_PARALLEL),
            range(1, keys::MAX_PARALLEL)
        ));
        $form->setDefault('maxparallel', 2);
        $form->addHelpButton('maxparallel', 'key:parallel', $c);

        $form->addElement('header', 'safety', get_string('key:safety', $c));
        $form->setExpanded('safety');
        $form->addElement('textarea', 'addresses', get_string('key:addresses', $c), ['rows' => 3, 'cols' => 50]);
        $form->setType('addresses', PARAM_TEXT);
        $form->addHelpButton('addresses', 'key:addresses', $c);
        $form->addElement('advcheckbox', 'restsinexams', get_string('key:restsinexams', $c));
        $form->setDefault('restsinexams', 1);
        $form->addHelpButton('restsinexams', 'key:restsinexams', $c);
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $c = keys::COMPONENT;
        foreach (['dailyrequests', 'dailytokens'] as $name) {
            if ((int)$data[$name] < 0 || (int)$data[$name] > 2000000000) {
                $errors[$name] = get_string('error:number', $c);
            }
        }
        $wrong = array_filter(keys::split((string)$data['addresses']), static fn(string $text): bool => !keys::is_address($text));
        if ($wrong) {
            $errors['addresses'] = get_string('error:addresses', $c, s(implode(', ', $wrong)));
        }
        if (empty($data['maychat']) && empty($data['mayembed'])) {
            $errors['maychat'] = get_string('error:nothing', $c);
        }
        return $errors;
    }
}
