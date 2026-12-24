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

use local_aivideo\event\automatic_changed;

/**
 * Transcribes new recordings of online classes by itself in courses whose teachers want that.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class class_watcher {
    /** @var string Table with the choices per course. */
    public const TABLE = 'local_aivideo_courses';

    /**
     * Whether new recordings of a course are transcribed by themselves.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function is_on(int $courseid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['courseid' => $courseid, 'autoclass' => 1]);
    }

    /**
     * Switch it on or off. Recordings from before are left alone.
     *
     * @param int $courseid Course id.
     * @param bool $on Whether to transcribe new recordings.
     */
    public static function set(int $courseid, bool $on): void {
        global $DB;
        if (self::is_on($courseid) === $on) {
            return;
        }
        $now = jobs::now();
        $data = (object)['courseid' => $courseid, 'autoclass' => (int)$on, 'lastcheck' => $now, 'timemodified' => $now];
        $data->id = $DB->get_field(self::TABLE, 'id', ['courseid' => $courseid]);
        if ($data->id) {
            $DB->update_record(self::TABLE, $data);
        } else {
            $DB->insert_record(self::TABLE, $data);
        }
        automatic_changed::create_for_course($courseid, $on)->trigger();
    }

    /**
     * Start transcripts for new recordings in all courses that want them.
     *
     * @return int Number of transcripts started.
     */
    public static function run(): int {
        global $DB;
        $started = 0;
        foreach ($DB->get_records(self::TABLE, ['autoclass' => 1], 'id') as $course) {
            $started += self::check_course($course);
        }
        return $started;
    }

    /**
     * Start transcripts for new recordings of a course.
     *
     * @param \stdClass $course Record of this table.
     * @return int Number of transcripts started.
     */
    private static function check_course(\stdClass $course): int {
        global $DB;
        $now = jobs::now();
        // A recording changes when it is ready, which can be hours after the class, and when it is published later.
        $records = class_recordings::records(
            'r.courseid = :courseid AND r.timemodified >= :lastcheck
                AND NOT EXISTS (SELECT 1 FROM {' . jobs::TABLE . '} j WHERE j.bbbrecordingid = r.id)',
            ['courseid' => $course->courseid, 'lastcheck' => $course->lastcheck]
        );
        $metadata = class_recordings::metadata(array_column($records, 'recordingid'));
        $started = 0;
        $complete = true;
        foreach ($records as $record) {
            $found = $metadata[$record->recordingid] ?? null;
            $complete = $complete && $found !== null;
            if (($found['published'] ?? '') !== 'true' || ($found['protected'] ?? '') === 'true') {
                continue;
            }
            try {
                class_recordings::transcribe((int)$record->id, '', 0);
                $started++;
            } catch (\moodle_exception $e) {
                mtrace("local_aivideo: recording {$record->id} was left out: " . $e->errorcode);
            }
        }
        // When the server did not know all of them, it may next time.
        if ($complete) {
            $DB->set_field(self::TABLE, 'lastcheck', $now, ['id' => $course->id]);
        }
        return $started;
    }
}
