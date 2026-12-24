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

namespace qbank_privateai\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use qbank_privateai\local\levels;
use qbank_privateai\local\writer;

/**
 * What questions a teacher wants.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class write_form extends \moodleform {
    /** @var int Most questions of one type. */
    private const MAX_PER_TYPE = 15;

    /** @var string[] Levels that are chosen at first. */
    private const DEFAULT_LEVELS = ['remember', 'understand', 'apply'];

    /**
     * Definition. Custom data: activities (name by course module id) and types (question types).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'qbank_privateai';
        $mform->addElement(
            'autocomplete',
            'cmids',
            get_string('write:activities', $c),
            $this->_customdata['activities'],
            ['multiple' => true, 'noselectionstring' => get_string('write:wholecourse', $c)]
        );
        $mform->addHelpButton('cmids', 'write:activities', $c);

        $mform->addElement('text', 'topic', get_string('write:topic', $c), ['size' => 50, 'maxlength' => 200]);
        $mform->setType('topic', PARAM_TEXT);
        $mform->addHelpButton('topic', 'write:topic', $c);

        $mform->addElement('header', 'countshdr', get_string('write:counts', $c));
        $mform->setExpanded('countshdr');
        foreach ($this->_customdata['types'] as $type) {
            $name = "count_$type";
            $mform->addElement('select', $name, get_string('pluginname', 'qtype_' . $type), range(0, self::MAX_PER_TYPE));
            $mform->setDefault($name, $type === 'multichoice' ? 5 : 0);
        }

        $mform->addElement('header', 'levelshdr', get_string('write:levels', $c));
        $mform->setExpanded('levelshdr');
        $mform->addElement('static', 'levelsabout', '', get_string('write:levels_about', $c));
        foreach (levels::names() as $level => $name) {
            $mform->addElement('advcheckbox', "level_$level", $name, get_string("level:{$level}_about", $c));
            $mform->setDefault("level_$level", (int)in_array($level, self::DEFAULT_LEVELS, true));
        }
        $this->add_action_buttons(false, get_string('write:start', $c));
    }

    /**
     * What was asked for.
     *
     * @return array|null Keys cmids, topic, counts and levels. Null when nothing valid was sent.
     */
    public function get_request(): ?array {
        $data = $this->get_data();
        if (!$data) {
            return null;
        }
        $data = (array)$data;
        return ['cmids' => $this->activities($data), 'topic' => trim($data['topic']), 'counts' => $this->counts($data),
            'levels' => self::levels($data)];
    }

    /**
     * There must be material, and something to write.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $c = 'qbank_privateai';
        if (!$this->activities($data) && trim($data['topic']) === '') {
            $errors['topic'] = get_string('write:nomaterial', $c);
        }
        $total = array_sum($this->counts($data));
        if ($total < 1 || $total > writer::MAX_QUESTIONS) {
            $errors['count_' . reset($this->_customdata['types'])] = get_string('write:badcount', $c, writer::MAX_QUESTIONS);
        }
        if (!self::levels($data)) {
            $errors['level_remember'] = get_string('write:nolevels', $c);
        }
        return $errors;
    }

    /**
     * Chosen activities.
     *
     * @param array $data Data.
     * @return int[]
     */
    private function activities(array $data): array {
        $chosen = array_map('intval', is_array($data['cmids'] ?? null) ? $data['cmids'] : []);
        return array_values(array_intersect($chosen, array_keys($this->_customdata['activities'])));
    }

    /**
     * Chosen numbers.
     *
     * @param array $data Data.
     * @return int[] Number by question type, without zeros.
     */
    private function counts(array $data): array {
        $counts = [];
        foreach ($this->_customdata['types'] as $type) {
            $counts[$type] = max(0, (int)($data["count_$type"] ?? 0));
        }
        return array_filter($counts);
    }

    /**
     * Chosen levels.
     *
     * @param array $data Data.
     * @return string[]
     */
    private static function levels(array $data): array {
        return array_values(array_filter(
            levels::ALL,
            static fn(string $level): bool => !empty($data["level_$level"])
        ));
    }
}
