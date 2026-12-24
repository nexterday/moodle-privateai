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

namespace local_aivideo\local;

/**
 * Tells people when their job is ready or could not be done.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notifier {
    /**
     * Notify the owner of a finished job, in their language. Automatic work has no owner.
     *
     * @param \stdClass $job Job.
     * @param bool $success Outcome.
     */
    public static function job_finished(\stdClass $job, bool $success): void {
        $user = self::owner($job);
        $context = \context::instance_by_id($job->contextid, IGNORE_MISSING);
        if (!$user || !$context || ($success && self::has_more($job))) {
            return;
        }
        $canopen = files::can_see_jobs(\context_course::instance($job->courseid), $job->userid);
        [$url, $name] = match (true) {
            $success && $job->jobkind === 'transcribe' => [new \moodle_url(
                '/local/aivideo/transcript.php',
                ['id' => $job->id]
            ), 'captions:transcript'],
            $success && $job->jobkind === 'chapters' => [new \moodle_url(
                '/local/aivideo/chapters.php',
                ['id' => $job->parentid]
            ), 'chapters:review'],
            $success && $job->jobkind === 'narrate' => [narrations::page_url($context, $job->chapterid), 'listen:open'],
            $job->jobkind === 'create' && $canopen => [new \moodle_url(
                '/local/aivideo/storyboard.php',
                ['id' => $job->id]
            ), $success ? 'video:open' : 'storyboard:open'],
            $canopen => [new \moodle_url('/local/aivideo/index.php', ['courseid' => $job->courseid]), 'jobs:title'],
            default => [new \moodle_url('/course/view.php', ['id' => $job->courseid]), 'jobs:course'],
        };
        self::send($job, $user, $context, $success ? 'notify:ready' : 'notify:failed', $url, $name);
    }

    /**
     * Tell the owner of a video that its storyboard waits for them.
     *
     * @param \stdClass $job Job.
     */
    public static function storyboard_ready(\stdClass $job): void {
        $user = self::owner($job);
        $context = \context::instance_by_id($job->contextid, IGNORE_MISSING);
        if ($user && $context) {
            $url = new \moodle_url('/local/aivideo/storyboard.php', ['id' => $job->id]);
            self::send($job, $user, $context, 'notify:storyboard', $url, 'storyboard:open');
        }
    }

    /**
     * Send a notification in the language of its reader.
     *
     * @param \stdClass $job Job.
     * @param \stdClass $user Owner of the job.
     * @param \context $context Context of the job.
     * @param string $key String of the subject; the text has the same with _body.
     * @param \moodle_url $url Where the button leads.
     * @param string $name String of the button.
     */
    private static function send(
        \stdClass $job,
        \stdClass $user,
        \context $context,
        string $key,
        \moodle_url $url,
        string $name
    ): void {
        $title = format_string($job->title, true, ['context' => $context, 'escape' => false]);
        $text = fn(string $id, mixed $a = null): string =>
            get_string_manager()->get_string($id, 'local_aivideo', $a, $user->lang);

        $message = new \core\message\message();
        $message->component = 'local_aivideo';
        $message->name = 'jobfinished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text($key, $title);
        $message->fullmessage = $text($key . '_body', (object)['title' => $title, 'error' => (string)$job->errormessage]);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $job->courseid;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $text($name);
        message_send($message);
    }

    /**
     * Whether more chapters of the same book are being read aloud for the owner. One message at the end is enough.
     *
     * @param \stdClass $job Job.
     * @return bool
     */
    private static function has_more(\stdClass $job): bool {
        global $DB;
        if ($job->jobkind !== 'narrate') {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal(jobs::ACTIVE, SQL_PARAMS_NAMED, 'status');
        return $DB->record_exists_select(
            jobs::TABLE,
            "contextid = :contextid AND userid = :userid AND jobkind = 'narrate' AND status $insql",
            $params + ['contextid' => $job->contextid, 'userid' => $job->userid]
        );
    }

    /**
     * The person who started a job, if they can still be reached.
     *
     * @param \stdClass $job Job.
     * @return \stdClass|null
     */
    private static function owner(\stdClass $job): ?\stdClass {
        $user = $job->userid ? \core_user::get_user($job->userid) : false;
        return $user && !$user->deleted && !$user->suspended ? $user : null;
    }
}
