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

namespace block_privateai\form;

use block_privateai\local\gate;
use block_privateai\local\tickets;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Questions of an exit ticket.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ticket_form extends \moodleform {
    /** @var int[] How long a ticket can stay open, in seconds. */
    private const TIMES = [900, 3600, DAYSECS, WEEKSECS];

    #[\Override]
    protected function definition(): void {
        global $OUTPUT;
        $c = gate::COMPONENT;
        $form = $this->_form;
        $data = $this->_customdata;
        $form->addElement('text', 'title', get_string('ticket:title', $c), ['size' => 50]);
        $form->setType('title', PARAM_TEXT);
        $form->addRule('title', null, 'required', null, 'client');
        $form->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $today = userdate(time(), get_string('strftimedateshort', 'langconfig'));
        $form->setDefault('title', get_string('ticket:default', $c, $today));
        if (count($data['groups']) > 1) {
            $form->addElement('select', 'groupid', get_string('ticket:group', $c), $data['groups']);
        } else {
            $form->addElement('hidden', 'groupid', array_key_first($data['groups']));
        }
        $form->setType('groupid', PARAM_INT);
        $times = [];
        foreach (self::TIMES as $seconds) {
            $times[$seconds] = format_time($seconds);
        }
        $form->addElement('select', 'seconds', get_string('ticket:seconds', $c), $times);
        $form->setDefault('seconds', 3600);

        $activities = [];
        foreach ($data['activities'] as $id => $name) {
            $activities[] = ['id' => $id, 'name' => $name];
        }
        $form->addElement('html', $OUTPUT->render_from_template('block_privateai/draft', ['courseid' => $data['courseid'],
            'activities' => $activities, 'hasactivities' => (bool)$activities] + $data['obstacle']));
        for ($i = 0; $i < tickets::QUESTIONS; $i++) {
            $form->addElement('header', "head$i", get_string('ticket:question', $c, $i + 1));
            $form->setExpanded("head$i", true);
            $form->addElement('textarea', "text[$i]", get_string('ticket:text', $c), ['rows' => 2, 'cols' => 60]);
            $form->setType("text[$i]", PARAM_TEXT);
            $right = [];
            for ($j = 0; $j < tickets::OPTIONS; $j++) {
                $right[$j] = get_string('ticket:option', $c, $j + 1);
                $form->addElement('text', "option[$i][$j]", $right[$j], ['size' => 50, 'maxlength' => 255]);
                $form->setType("option[$i][$j]", PARAM_TEXT);
            }
            $form->addElement('select', "right[$i]", get_string('ticket:right', $c), $right);
        }
        $this->add_action_buttons(true, get_string('ticket:open', $c));
    }

    /**
     * Questions that were written.
     *
     * @param \stdClass $data Data of the form.
     * @return array[] See tickets::open().
     */
    public function get_questions(\stdClass $data): array {
        $questions = [];
        for ($i = 0; $i < tickets::QUESTIONS; $i++) {
            $text = trim($data->text[$i]);
            if ($text === '') {
                continue;
            }
            $options = array_filter(array_map('trim', $data->option[$i]), static fn(string $option): bool => $option !== '');
            // Empty fields between two answers are left out, so the right one can move up.
            $questions[] = ['text' => $text, 'options' => array_values($options),
                'right' => (int)array_search((int)$data->right[$i], array_keys($options), true)];
        }
        return $questions;
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $isempty = true;
        for ($i = 0; $i < tickets::QUESTIONS; $i++) {
            $options = array_filter(array_map('trim', $data['option'][$i]), static fn(string $option): bool => $option !== '');
            $text = trim($data['text'][$i]);
            if ($text === '') {
                if ($options) {
                    $errors["text[$i]"] = get_string('required');
                }
                continue;
            }
            $isempty = false;
            if (\core_text::strlen($text) > 2000) {
                $errors["text[$i]"] = get_string('maximumchars', '', 2000);
            }
            if (count($options) < 2 || count(array_unique($options)) < count($options)) {
                $errors["option[$i][0]"] = get_string('ticket:options', gate::COMPONENT);
            }
            if (!isset($options[(int)$data['right'][$i]])) {
                $errors["right[$i]"] = get_string('ticket:norightoption', gate::COMPONENT);
            }
        }
        if ($isempty) {
            $errors['text[0]'] = get_string('required');
        }
        return $errors;
    }
}
