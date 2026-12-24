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

namespace tool_privateai_workflows\local;

/**
 * Tells teachers and learners about the work of recipes.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class messenger {
    /** @var int Shortest time between two messages of one recipe, so that nobody gets more than three a day. */
    private const PAUSE = 8 * HOURSECS;

    /**
     * Tell the teacher that drafts wait. One message covers all drafts since the last one.
     *
     * @param \stdClass $rule Rule.
     */
    public static function drafts(\stdClass $rule): void {
        global $DB;
        $last = (int)$DB->get_field(rules::TABLE, 'timemessaged', ['id' => $rule->id]);
        $new = $DB->record_exists_select(
            items::TABLE,
            'ruleid = :rule AND status = :ready AND timeready > :last',
            ['rule' => $rule->id, 'ready' => items::READY, 'last' => $last]
        );
        if (!$new || $last > time() - self::PAUSE) {
            return;
        }
        $a = ['count' => $DB->count_records(items::TABLE, ['ruleid' => $rule->id, 'status' => items::READY]),
            'course' => self::name(get_course((int)$rule->courseid))];
        self::send('ready', (int)$rule->userid, 'message:ready', $a, (int)$rule->courseid, page::url((int)$rule->courseid));
        $DB->set_field(rules::TABLE, 'timemessaged', time(), ['id' => $rule->id]);
    }

    /**
     * Tell a learner about a study sheet.
     *
     * @param \stdClass $item Item.
     */
    public static function sheet(\stdClass $item): void {
        [, $rule] = items::get((int)$item->id);
        $url = new \moodle_url('/admin/tool/privateai_workflows/sheet.php', ['id' => $item->id]);
        $a = ['quiz' => $item->label, 'course' => self::name(get_course((int)$rule->courseid))];
        self::send('sheet', (int)$item->userid, 'message:sheet', $a, (int)$rule->courseid, $url);
    }

    /**
     * Tell the teachers of a copied course what the check-up found.
     *
     * @param \stdClass $course Copy.
     * @param \stdClass[] $teachers Teachers.
     * @param int $count Findings.
     */
    public static function copy_checked(\stdClass $course, array $teachers, int $count): void {
        $url = new \moodle_url('/admin/tool/privateai_checkup/index.php', ['courseid' => $course->id]);
        foreach ($teachers as $teacher) {
            $a = ['count' => $count, 'course' => self::name($course)];
            self::send('ready', (int)$teacher->id, 'message:copy', $a, (int)$course->id, $url);
        }
    }

    /**
     * Name of a course as plain text.
     *
     * @param \stdClass $course Course.
     * @return string
     */
    private static function name(\stdClass $course): string {
        return format_string($course->fullname, true, ['context' => \context_course::instance($course->id), 'escape' => false]);
    }

    /**
     * Send a message in the language of the person.
     *
     * @param string $provider Kind of message.
     * @param int $userid Person.
     * @param string $key String for the subject; the text has the ending _body.
     * @param array $a Values for the strings.
     * @param int $courseid Course.
     * @param \moodle_url $url Page to open.
     */
    private static function send(string $provider, int $userid, string $key, array $a, int $courseid, \moodle_url $url): void {
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $text = static fn(string $name): string
            => get_string_manager()->get_string($name, recipe::COMPONENT, $a, $user->lang ?: null);
        $message = new \core\message\message();
        $message->component = recipe::COMPONENT;
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text($key);
        $message->fullmessage = $text($key . '_body');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $courseid;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $text($key . '_link');
        message_send($message);
    }
}
