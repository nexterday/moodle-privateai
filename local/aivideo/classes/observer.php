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

namespace local_aivideo;

use local_aivideo\event\job_finished;
use local_aivideo\local\class_watcher;
use local_aivideo\local\dialogues;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\local\practices;

/**
 * Removes jobs, transcripts and files together with what they belong to, and has new transcripts read by the search.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A job is done: the assistant can answer from a new transcript, and a new audio version replaces the old one.
     *
     * @param job_finished $event Event.
     */
    public static function job_finished(job_finished $event): void {
        if ($event->other['jobkind'] === 'transcribe' && $event->other['success']) {
            jobs::refresh_search([(int)$event->contextid]);
        }
        if ($event->other['jobkind'] === 'narrate' && $event->other['success']) {
            narrations::replace_older((int)$event->objectid);
        }
    }

    /**
     * A chapter of a Book was deleted.
     *
     * @param \mod_book\event\chapter_deleted $event Event.
     */
    public static function chapter_deleted(\mod_book\event\chapter_deleted $event): void {
        jobs::delete_where(
            'contextid = :contextid AND chapterid = :chapterid',
            ['contextid' => (int)$event->contextid, 'chapterid' => (int)$event->objectid]
        );
    }

    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event Event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        jobs::delete_where('contextid = :contextid', ['contextid' => (int)$event->contextid]);
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        jobs::delete_where('courseid = :courseid', ['courseid' => (int)$event->objectid]);
        practices::delete_course((int)$event->objectid);
        $DB->delete_records(class_watcher::TABLE, ['courseid' => (int)$event->objectid]);
    }

    /**
     * The recording of an online class was deleted. What was said in it goes too.
     *
     * @param \core\event\base $event Event of the activity, whose further data is the id of the recording.
     */
    public static function class_recording_deleted(\core\event\base $event): void {
        if (is_numeric($event->other) && (int)$event->other > 0) {
            jobs::delete_where('bbbrecordingid = :recordingid', ['recordingid' => (int)$event->other]);
        }
    }

    /**
     * The recording of an online class was shown to learners or hidden from them.
     *
     * @param \core\event\base $event Event of the activity.
     */
    public static function class_recording_changed(\core\event\base $event): void {
        jobs::refresh_search([(int)$event->contextid]);
    }

    /**
     * A user was deleted. Finished transcripts, videos and speaking exercises stay with the course, without a name;
     * the dialogues of the user go.
     *
     * @param \core\event\user_deleted $event Event.
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int)$event->objectid;
        jobs::forget_user($userid);
        dialogues::delete_where('userid = :userid', ['userid' => $userid]);
        $DB->set_field(practices::TABLE, 'userid', 0, ['userid' => $userid]);
    }
}
