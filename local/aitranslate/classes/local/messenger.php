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

namespace local_aitranslate\local;

/**
 * Tells teachers when translations are ready.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /**
     * Send one message once nothing of a teacher is waiting any more in a course and language.
     *
     * @param \stdClass $item The translation that was finished last.
     */
    public static function finished(\stdClass $item): void {
        global $DB;
        $key = ['courseid' => $item->courseid, 'lang' => $item->lang, 'userid' => $item->userid];
        $user = $item->userid ? \core_user::get_user($item->userid) : false;
        if (
            !$user || $user->deleted || $user->suspended
                || $DB->record_exists(translations::ITEMS, $key + ['status' => translations::QUEUED])
        ) {
            return;
        }
        $course = get_course((int)$item->courseid);
        $a = [
            'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id),
                'escape' => false]),
            'language' => languages::name($item->lang, $user->lang ?: null),
        ];
        $text = static fn(string $name): string
            => get_string_manager()->get_string($name, translations::COMPONENT, $a, $user->lang ?: null);
        $message = new \core\message\message();
        $message->component = translations::COMPONENT;
        $message->name = 'finished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text('message:finished');
        $message->fullmessage = $text('message:finished_body');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $course->id;
        $message->contexturl = page::url((int)$course->id, $item->lang)->out(false);
        $message->contexturlname = $text('translations');
        message_send($message);
    }
}
