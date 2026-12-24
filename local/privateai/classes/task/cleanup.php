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

namespace local_privateai\task;

use local_privateai\config;
use local_privateai\local\course_plan;
use local_privateai\local\evaluation;
use local_privateai\local\improve;
use local_privateai\local\index_build;
use local_privateai\local\model_change;
use local_privateai\local\policy;
use local_privateai\local\teacher_questions;
use local_privateai\server_exception;

/**
 * Removes old conversations, finished jobs, usage records, request traces, test runs, course plans and index builds that
 * are no longer used, and closes breakers whose end time has passed.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:cleanup', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        policy::close_ended();
        $days = config::history_retention_days();
        $messages = 0;
        if ($days) {
            $params = ['t' => time() - $days * DAYSECS];
            $messages = $DB->count_records_select('local_privateai_messages', 'timecreated < :t', $params);
            $DB->delete_records_select('local_privateai_messages', 'timecreated < :t', $params);
            teacher_questions::delete_questions('timemodified < :t', $params);
        }
        $jobparams = ['t' => time() - 30 * DAYSECS, 'done' => 2, 'failed' => 3];
        $jobs = $DB->count_records_select('local_privateai_jobs', 'timemodified < :t AND status IN (:done, :failed)', $jobparams);
        $DB->delete_records_select('local_privateai_jobs', 'timemodified < :t AND status IN (:done, :failed)', $jobparams);
        $DB->delete_records_select('local_privateai_modelops', 'timemodified < :t', ['t' => time() - 30 * DAYSECS]);
        $DB->delete_records_select(\local_privateai\node_guard::TABLE, 'lastseen < :t', ['t' => time() - 30 * DAYSECS]);
        $usagedays = max(30, (int)config::get('usageretention', 365));
        $usageparams = ['t' => time() - $usagedays * DAYSECS];
        $DB->delete_records_select('local_privateai_usage', 'timecreated < :t', $usageparams);
        $DB->delete_records_select('local_privateai_traces', 'timecreated < :t', $usageparams);
        evaluation::delete_where('timecreated < :t', $usageparams);
        $DB->delete_records_select(improve::TABLE, 'timecreated < :t', $usageparams);
        // Settings of contexts that no longer exist (deleted activities or blocks whose events were missed).
        $orphans = $DB->get_fieldset_sql('SELECT s.id FROM {local_privateai_ctxcfg} s
                                            LEFT JOIN {context} ctx ON ctx.id = s.contextid
                                           WHERE ctx.id IS NULL');
        foreach (array_chunk($orphans, 500) as $chunk) {
            $DB->delete_records_list('local_privateai_ctxcfg', 'id', $chunk);
        }
        model_change::watch();
        $plans = course_plan::cleanup();
        $ocr = \local_privateai\local\ocr::cleanup();
        try {
            teacher_questions::remove_ended();
            index_build::drop_old();
        } catch (\Throwable $e) {
            mtrace('local_privateai: old index builds could not be deleted: ' . server_exception::detail_of($e));
        }
        mtrace('local_privateai: removed ' . $messages . ' messages, ' . $jobs . ' finished jobs, ' . $plans . ' course plans, '
            . count($orphans) . ' orphaned context settings and the recognised text of ' . $ocr . ' deleted files.');
    }
}
