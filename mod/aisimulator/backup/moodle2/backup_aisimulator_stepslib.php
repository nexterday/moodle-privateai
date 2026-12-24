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

/**
 * What a backup of the simulation activity holds.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure of one simulation, with attempts when the backup includes users.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_aisimulator_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $simulation = new backup_nested_element('aisimulator', ['id'], ['name', 'intro', 'introformat', 'template', 'role',
            'situation', 'briefing', 'goals', 'criteria', 'language', 'level', 'usecourse', 'allowvoice', 'maxturns', 'maxattempts',
            'grademethod', 'autorelease', 'grade', 'timeopen', 'timeclose', 'completionfinish', 'completionentries', 'timecreated',
            'timemodified']);
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], ['userid', 'attempt', 'preview', 'state', 'assessment', 'result',
            'finalpercent', 'gradedby', 'timecreated', 'timesubmitted', 'timereleased', 'timemodified']);
        $turns = new backup_nested_element('turns');
        $turn = new backup_nested_element('turn', ['id'], ['turnno', 'speaker', 'turntext', 'spoken', 'sources', 'timecreated']);
        $simulation->add_child($attempts);
        $attempts->add_child($attempt);
        $attempt->add_child($turns);
        $turns->add_child($turn);

        $simulation->set_source_table('aisimulator', ['id' => backup::VAR_ACTIVITYID]);
        if ($this->get_setting_value('userinfo')) {
            $attempt->set_source_table('aisimulator_attempts', ['aisimulator' => backup::VAR_PARENTID], 'id ASC');
            $turn->set_source_table('aisimulator_turns', ['attemptid' => backup::VAR_PARENTID], 'turnno ASC');
        }

        $simulation->annotate_ids('scale', 'grade');
        $attempt->annotate_ids('user', 'userid');
        $attempt->annotate_ids('user', 'gradedby');
        $simulation->annotate_files('mod_aisimulator', 'intro', null);
        return $this->prepare_activity_structure($simulation);
    }
}
