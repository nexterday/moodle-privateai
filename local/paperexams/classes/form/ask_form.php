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
use local_paperexams\local\reviews;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A learner asks for a second look.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $c = exam::COMPONENT;
        $form = $this->_form;
        $form->addElement('text', 'part', get_string('reviews:part', $c), ['size' => 40, 'maxlength' => 255]);
        $form->setType('part', PARAM_TEXT);
        $form->addRule('part', null, 'required');
        $form->addElement('textarea', 'reason', get_string('reviews:reason', $c), ['rows' => 5, 'cols' => 60,
            'maxlength' => reviews::LONGEST]);
        $form->setType('reason', PARAM_TEXT);
        $form->addRule('reason', null, 'required');
        $this->add_action_buttons(false, get_string('reviews:ask', $c));
    }
}
