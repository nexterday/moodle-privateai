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

namespace aiprovider_privateai\form;

use core_ai\form\action_settings_form;

/**
 * Settings of a text action: the instruction sent with every request.
 *
 * Models are not chosen here: Private AI routes each request to the model and server set on its own pages,
 * so one place controls what runs where.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class action_form extends action_settings_form {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $config = $this->_customdata['actionconfig']['settings'] ?? [];
        $action = $this->_customdata['action'];
        $mform->addElement('header', 'generalsettingsheader', get_string('general'));
        $mform->addElement('static', 'routinginfo', '', get_string(
            'routinginfo',
            'aiprovider_privateai',
            (new \moodle_url('/local/privateai/clients.php'))->out(false)
        ));
        $mform->addElement(
            'textarea',
            'systeminstruction',
            get_string('systeminstruction', 'aiprovider_privateai'),
            ['rows' => 5, 'cols' => 60]
        );
        $mform->setType('systeminstruction', PARAM_TEXT);
        $mform->addHelpButton('systeminstruction', 'systeminstruction', 'aiprovider_privateai');
        $mform->setDefault('systeminstruction', $config['systeminstruction'] ?? $action::get_system_instruction());

        foreach (
            ['returnurl' => PARAM_LOCALURL, 'action' => PARAM_TEXT, 'provider' => PARAM_TEXT,
            'providerid' => PARAM_INT] as $name => $type
        ) {
            $mform->addElement('hidden', $name, match ($name) {
                'returnurl' => $this->_customdata['returnurl'] ?? '',
                'action' => $this->_customdata['action'],
                'provider' => 'aiprovider_privateai',
                'providerid' => $this->_customdata['providerid'] ?? 0,
            });
            $mform->setType($name, $type);
        }
    }
}
