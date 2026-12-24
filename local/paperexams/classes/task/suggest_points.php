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

namespace local_paperexams\task;

use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\reader;
use local_paperexams\local\suggestions;
use local_privateai\api;
use local_privateai\policy_exception;

/**
 * Has points suggested for one booklet.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suggest_points extends \core\task\adhoc_task {
    /** @var int Tries before it is given up. */
    private const TRIES = 2;

    /** @var int Wait while AI rests, or after a failure. */
    private const DELAY = 5 * MINSECS;

    /**
     * Queue the work.
     *
     * @param int $draftid Row that waits.
     * @param int $userid Teacher.
     * @param bool $outside Whether the teacher agreed that the text leaves the servers of the institution.
     * @param int $attempts Tries so far.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $draftid, int $userid, bool $outside, int $attempts = 0, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['draftid' => $draftid, 'userid' => $userid, 'outside' => (int)$outside, 'attempts' => $attempts]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:suggest', exam::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $data = array_map('intval', (array)$this->get_custom_data());
        ['draftid' => $draftid, 'userid' => $userid, 'attempts' => $attempts] = $data;
        $outside = (bool)$data['outside'];
        $draft = $DB->get_record(suggestions::TABLE, ['id' => $draftid, 'state' => suggestions::WAITING]);
        if (!$draft || !$DB->record_exists('course_modules', ['id' => $draft->cmid, 'deletioninprogress' => 0])) {
            return;
        }
        $exam = exam::open((int)$draft->cmid);
        if (!self::is_possible($exam, $draft, $userid) || (!$outside && reader::sends_outside())) {
            $DB->set_field(suggestions::TABLE, 'state', suggestions::FAILED, ['id' => $draftid]);
            return;
        }
        if (!api::may_run($this, ['userid' => $userid, 'context' => $exam->context])) {
            return;
        }
        try {
            suggestions::work($exam, $draft);
        } catch (policy_exception) {
            self::queue($draftid, $userid, $outside, $attempts, self::DELAY);
        } catch (\Throwable $e) {
            mtrace('local_paperexams: no points suggested: ' . \local_privateai\server_exception::detail_of($e));
            if ($attempts + 1 >= self::TRIES) {
                $DB->set_field(suggestions::TABLE, 'state', suggestions::FAILED, ['id' => $draftid]);
            } else {
                self::queue($draftid, $userid, $outside, $attempts + 1, self::DELAY);
            }
        }
    }

    /**
     * Whether everything is still as it was when the teacher asked: the switches, the rights, the rubric and the learner.
     *
     * @param exam $exam Exam.
     * @param \stdClass $draft Row that waits.
     * @param int $userid Teacher.
     * @return bool
     */
    private static function is_possible(exam $exam, \stdClass $draft, int $userid): bool {
        $user = \core_user::get_user($userid);
        $learner = (int)(booklets::all($exam, $userid)[$draft->booklet]->userid ?? 0);
        return $user && !$user->deleted && !$user->suspended && can_access_course($exam->course, $user, '', true)
            && suggestions::is_on($exam) && suggestions::obstacle($exam) === '' && !suggestions::is_outdated($exam, $draft)
            && $learner && marking::obstacle($exam, $userid, $learner) === '';
    }
}
