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

use local_privateai\local\evaluation;

/**
 * Tells the teachers of some courses that a new model is tried there, or that the trial has ended.
 *
 * Custom data: courses (ids), started, model.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tell_trial extends \core\task\adhoc_task {
    /**
     * Queue the messages.
     *
     * @param int[] $courseids Courses.
     * @param bool $started Whether the trial starts. False when it ends.
     * @param string $model Model that is tried.
     */
    public static function queue(array $courseids, bool $started, string $model): void {
        if (!$courseids) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['courses' => array_values($courseids), 'started' => $started, 'model' => $model]);
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:telltrial', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $model = $data->started ? $data->model : explode('|', evaluation::current(), 2)[1];
        foreach ($data->courses as $courseid) {
            $course = $DB->get_record('course', ['id' => (int)$courseid]);
            if (!$course) {
                continue;
            }
            $context = \context_course::instance((int)$course->id);
            foreach (get_enrolled_users($context, 'local/privateai:configure', 0, 'u.*', null, 0, 0, true) as $teacher) {
                self::tell($teacher, $course, $data->started ? 'trialstarted' : 'trialended', [
                    'course' => format_string($course->fullname, true, ['context' => $context]), 'model' => $model]);
            }
        }
    }

    /**
     * Send one message in the language of the teacher.
     *
     * @param \stdClass $teacher Teacher.
     * @param \stdClass $course Course.
     * @param string $key trialstarted or trialended.
     * @param array $a Keys course and model.
     */
    private static function tell(\stdClass $teacher, \stdClass $course, string $key, array $a): void {
        $manager = get_string_manager();
        $lang = $teacher->lang ?: null;
        $message = new \core\message\message();
        $message->component = 'local_privateai';
        $message->name = 'modeltrial';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $teacher;
        $message->courseid = (int)$course->id;
        $message->subject = $manager->get_string('notify:' . $key, 'local_privateai', $a['course'], $lang);
        $message->fullmessage = $manager->get_string('notify:' . $key . '_text', 'local_privateai', $a, $lang);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = $a['course'];
        message_send($message);
    }
}
