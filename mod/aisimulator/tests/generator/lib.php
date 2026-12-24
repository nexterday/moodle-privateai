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

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\grades;
use mod_aisimulator\local\results;
use mod_aisimulator\local\simulation;

/**
 * Data generator for mod_aisimulator.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_aisimulator_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        $record = (array)$record + ['name' => 'First aid talk', 'template' => 'patient', 'grade' => 100];
        return parent::create_instance($record, $options);
    }

    /**
     * Create an attempt in which both have spoken once.
     *
     * @param array $data Fields aisimulator (or activity, its name) and userid; optional state, attempt, preview, percent (of
     *                    each criterion) and text (what the learner said).
     * @return stdClass Attempt.
     */
    public function create_attempt(array $data): stdClass {
        global $DB;
        $id = (int)($data['aisimulator'] ?? $DB->get_field('aisimulator', 'id', ['name' => $data['activity']], MUST_EXIST));
        $simulation = simulation::from_instance($id);
        $now = attempts::now();
        $state = $data['state'] ?? attempts::OPEN;
        $attemptid = (int)$DB->insert_record(attempts::TABLE, (object)['aisimulator' => $id, 'userid' => $data['userid'],
            'attempt' => $data['attempt'] ?? 1, 'preview' => $data['preview'] ?? 0, 'state' => $state, 'timecreated' => $now,
            'timesubmitted' => $state === attempts::OPEN ? 0 : $now, 'timemodified' => $now]);
        foreach (
            [[attempts::PARTNER, 'Good morning, I do not feel well.'],
                [attempts::LEARNER, $data['text'] ?? 'Good morning, how did it begin?']] as $i => [$speaker, $text]
        ) {
            $DB->insert_record(attempts::TURNS, (object)['attemptid' => $attemptid, 'turnno' => $i, 'speaker' => $speaker,
                'turntext' => $text, 'spoken' => 0, 'timecreated' => $now]);
        }
        $attempt = attempts::get($attemptid);
        if ($state === attempts::OPEN) {
            return $attempt;
        }
        $assessment = results::blank($simulation->record->criteria);
        if ($state !== attempts::SUBMITTED) {
            foreach ($assessment['criteria'] as $i => $criterion) {
                $assessment['criteria'][$i]['given'] = round($criterion['points'] * ($data['percent'] ?? 50) / 100, 2);
                $assessment['criteria'][$i]['remark'] = 'You asked how it began.';
                $assessment['criteria'][$i]['quote'] = 'how did it begin?';
            }
            $assessment['summary'] = 'You were friendly.';
            $assessment['next'] = 'Ask about medicines.';
        }
        attempts::update($attempt, ['assessment' => $assessment]);
        if ($state === attempts::RELEASED) {
            attempts::update($attempt, ['result' => array_intersect_key($assessment, ['criteria' => 1, 'summary' => 1, 'next' => 1])
                + ['automatic' => false], 'finalpercent' => results::percent($assessment),
                'gradedby' => $data['gradedby'] ?? 0, 'timereleased' => $now]);
            grades::update($simulation->record, $attempt->userid);
        }
        return attempts::get($attemptid);
    }
}
