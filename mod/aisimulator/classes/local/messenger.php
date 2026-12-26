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

namespace mod_aisimulator\local;

/**
 * Tells learners that their result is there.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /**
     * Send the message.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     */
    public static function released(simulation $simulation, \stdClass $attempt): void {
        $user = \core_user::get_user($attempt->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $text = static fn(string $name, mixed $a = null): string
            => get_string_manager()->get_string($name, gate::COMPONENT, $a, $user->lang ?: null);
        $name = $simulation->context->get_context_name(false, false, false);
        $message = new \core\message\message();
        $message->component = gate::COMPONENT;
        $message->name = 'released';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text('message:released', $name);
        $message->fullmessage = $text('message:released_body', $name);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = (int)$simulation->cm->course;
        $message->contexturl = (new \moodle_url('/mod/aisimulator/attempt.php', ['id' => $attempt->id]))->out(false);
        $message->contexturlname = $text('result');
        message_send($message);
    }
}
