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

namespace qbank_privateai\local;

/**
 * Tells people that the work they asked for is finished.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /**
     * Page of a job.
     *
     * @param \stdClass $job Job.
     * @param \context $context Question bank or quiz.
     * @return \moodle_url
     */
    public static function url(\stdClass $job, \context $context): \moodle_url {
        return $job->kind === jobs::CHECK
            ? new \moodle_url('/question/bank/privateai/check.php', ['cmid' => $context->instanceid])
            : new \moodle_url('/question/bank/privateai/review.php', ['id' => $job->id]);
    }

    /**
     * Send the message.
     *
     * @param \stdClass $job Job, finished or failed.
     * @param \context $context Question bank or quiz.
     */
    public static function finished(\stdClass $job, \context $context): void {
        $user = \core_user::get_user($job->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $key = $job->status === jobs::FAILED ? 'failed' : $job->kind;
        $text = static fn(string $name, mixed $a = null): string
            => get_string_manager()->get_string($name, gate::COMPONENT, $a, $user->lang ?: null);
        $name = $context->get_context_name(false, false, false);
        $message = new \core\message\message();
        $message->component = gate::COMPONENT;
        $message->name = 'finished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text('message:' . $key, $name);
        $message->fullmessage = $text('message:' . $key . '_body', $name);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $job->courseid;
        $message->contexturl = self::url($job, $context)->out(false);
        $message->contexturlname = $text($job->kind === jobs::CHECK ? 'check' : 'review');
        message_send($message);
    }
}
