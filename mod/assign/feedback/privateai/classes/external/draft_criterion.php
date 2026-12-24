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
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\output\card;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Draft feedback for one criterion (assignfeedback_privateai_draft_criterion).
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_criterion extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Learner'),
            'attempt' => new external_value(PARAM_INT, 'Attempt, starting at 0, -1 for the latest', VALUE_DEFAULT, -1),
            'criterionid' => new external_value(PARAM_INT, 'Criterion, 0 for the overall feedback', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Draft feedback.
     *
     * @param int $cmid Course module.
     * @param int $userid Learner.
     * @param int $attempt Attempt.
     * @param int $criterionid Criterion.
     * @return array
     */
    public static function execute(int $cmid, int $userid, int $attempt = -1, int $criterionid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'userid', 'attempt', 'criterionid'));
        $context = \context_module::instance($params['cmid']);
        self::validate_context($context);
        $assign = gate::assign($params['cmid']);
        gate::require_draft($assign);
        gate::require_learner($assign, $params['userid']);
        $obstacle = gate::obstacle($context, (int)$USER->id, drafter::TASK)['message'];
        if ($obstacle !== '') {
            throw new \moodle_exception('error:resting', gate::COMPONENT, '', $obstacle);
        }
        $criterion = criterion::all($assign)[$params['criterionid']] ?? null;
        $submission = gate::submission($assign, $params['userid'], $params['attempt']);
        if (!$criterion || !gate::is_submitted($submission)) {
            throw new \moodle_exception($criterion ? 'error:nosubmission' : 'error:nocriterion', gate::COMPONENT);
        }
        // Models are slow, and the other tabs of the teacher must not wait.
        \core\session\manager::write_close();
        \core_php_time_limit::raise(600);
        $draft = (new drafter($assign, $submission, $params['userid'], (int)$USER->id))->draft($criterion);
        $request = requests::of_submission((int)$submission->id);
        if ($request && $request->status === requests::FAILED) {
            requests::forget((int)$submission->id);
        }
        return card::export($criterion, $draft, $submission);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'criterionid' => new external_value(PARAM_INT, 'Criterion'),
            'title' => new external_value(PARAM_RAW, 'Name of the criterion, plain text'),
            'hasdraft' => new external_value(PARAM_BOOL, 'Whether there is a draft'),
            'draftid' => new external_value(PARAM_INT, 'Draft'),
            'text' => new external_value(PARAM_RAW, 'Feedback, plain text'),
            'evidence' => new external_value(PARAM_RAW, 'Words of the learner, plain text, or empty'),
            'suggestion' => new external_value(PARAM_RAW, 'Suggested level or points, plain text, or empty'),
            'level' => new external_value(PARAM_INT, 'Suggested level, 0 for none'),
            'points' => new external_value(PARAM_RAW, 'Suggested points in the format of the user, or empty'),
            'approved' => new external_value(PARAM_BOOL, 'Whether a grader took it into the feedback'),
            'outdated' => new external_value(PARAM_BOOL, 'Whether the work changed afterwards'),
            'incomplete' => new external_value(PARAM_BOOL, 'Whether a part of the work was not read'),
        ]);
    }
}
