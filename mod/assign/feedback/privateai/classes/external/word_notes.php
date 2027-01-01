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

namespace assignfeedback_privateai\external;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\word_notes as writer;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Put the short notes of a grader into sentences (assignfeedback_privateai_word_notes).
 *
 * @package    assignfeedback_privateai
 * @copyright  2027 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class word_notes extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Learner'),
            'notes' => new external_value(PARAM_RAW, 'Notes of the grader, plain text'),
            'criterionid' => new external_value(PARAM_INT, 'Criterion, 0 for the overall feedback', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Put notes into sentences. Nothing is stored.
     *
     * @param int $cmid Course module.
     * @param int $userid Learner.
     * @param string $notes Notes.
     * @param int $criterionid Criterion.
     * @return array
     */
    public static function execute(int $cmid, int $userid, string $notes, int $criterionid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid', 'notes', 'criterionid'));
        $context = \context_module::instance($params['cmid']);
        self::validate_context($context);
        $assign = gate::assign($params['cmid']);
        gate::require_draft($assign);
        gate::require_learner($assign, $params['userid']);
        $obstacle = gate::obstacle($context, (int)$USER->id, writer::TASK)['message'];
        if ($obstacle !== '') {
            throw new \moodle_exception('error:resting', gate::COMPONENT, '', $obstacle);
        }
        $criterion = criterion::all($assign)[$params['criterionid']] ?? null;
        if (!$criterion) {
            throw new \moodle_exception('error:nocriterion', gate::COMPONENT);
        }
        // Models are slow, and the other tabs of the teacher must not wait.
        \core\session\manager::write_close();
        \core_php_time_limit::raise(600);
        return writer::write($assign, $criterion, $params['notes'], (int)$USER->id);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sentences' => new external_multiple_structure(new external_single_structure([
                'note' => new external_value(PARAM_RAW, 'The note, plain text'),
                'text' => new external_value(PARAM_RAW, 'The sentence for the learner, plain text'),
                'check' => new external_value(PARAM_BOOL, 'Whether the sentence may say something else than the note'),
            ])),
            'missing' => new external_multiple_structure(new external_value(PARAM_RAW, 'A note without a sentence, plain text')),
        ]);
    }
}
