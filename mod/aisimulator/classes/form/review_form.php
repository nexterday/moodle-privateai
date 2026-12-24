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

namespace mod_aisimulator\form;

use mod_aisimulator\local\gate;
use mod_aisimulator\local\results;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The result of an attempt, filled in with what the AI suggests. The learner gets what the teacher saves.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_form extends \moodleform {
    /**
     * What the form starts with: the result, or the suggestion as long as there is none.
     *
     * @return array
     */
    private function start(): array {
        return $this->_customdata['attempt']->result ?? $this->_customdata['attempt']->assessment;
    }

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = gate::COMPONENT;
        $start = $this->start();
        foreach ($start['criteria'] as $i => $criterion) {
            $mform->addElement('header', "crit$i", s($criterion['title']));
            $mform->setExpanded("crit$i");
            if ($criterion['description'] !== '') {
                $mform->addElement('static', "about$i", get_string('form:critabout', $c), s($criterion['description']));
            }
            if ($criterion['quote'] !== '') {
                $mform->addElement('static', "quote$i", get_string('review:quote', $c), \html_writer::tag(
                    'q',
                    s($criterion['quote']),
                    ['dir' => 'auto']
                ));
            }
            if ($this->_customdata['isgraded']) {
                $mform->addElement(
                    'float',
                    "given$i",
                    get_string('review:points', $c, format_float($criterion['points'], -1)),
                    ['size' => 5]
                );
                $mform->setDefault("given$i", $criterion['given']);
                $mform->addRule("given$i", get_string('required'), 'required');
            }
            $mform->addElement('textarea', "remark$i", get_string('review:remark', $c), ['rows' => 4, 'cols' => 70,
                'maxlength' => results::MAX_REMARK]);
            $mform->setType("remark$i", PARAM_TEXT);
            $mform->setDefault("remark$i", $criterion['remark']);
        }
        $mform->addElement('header', 'wholehdr', get_string('review:whole', $c));
        $mform->setExpanded('wholehdr');
        foreach (['summary', 'next'] as $name) {
            $mform->addElement('textarea', $name, get_string("result:$name", $c), ['rows' => 4, 'cols' => 70,
                'maxlength' => results::MAX_REMARK]);
            $mform->setType($name, PARAM_TEXT);
            $mform->setDefault($name, $start[$name]);
        }
        $this->add_action_buttons(true, get_string('review:release', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach ($this->_customdata['isgraded'] ? $this->start()['criteria'] : [] as $i => $criterion) {
            $points = $data["given$i"];
            if (!is_numeric($points) || $points < 0 || $points > $criterion['points']) {
                $errors["given$i"] = get_string('error:given', gate::COMPONENT, $criterion['points']);
            }
        }
        return $errors;
    }

    /**
     * The result, once it is sent.
     *
     * @return array|null
     */
    public function get_result(): ?array {
        $data = $this->get_data();
        if (!$data) {
            return null;
        }
        $given = [];
        $remarks = [];
        foreach (array_keys($this->start()['criteria']) as $i) {
            $given[$i] = isset($data->{"given$i"}) ? (float)$data->{"given$i"} : null;
            $remarks[$i] = $data->{"remark$i"};
        }
        return results::reviewed($this->start(), $given, $remarks, $data->summary, $data->next);
    }
}
