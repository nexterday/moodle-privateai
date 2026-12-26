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
 * Decides which transcripts and audio versions go into a course backup, and ties them to the restored course.
 *
 * Only finished work travels, and only when it still fits its recording or text. What people say in online classes is
 * personal, so those transcripts need a backup with user data, like the recordings themselves.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_copy {
    /**
     * The jobs of an activity or a course section that belong into a backup.
     *
     * @param \context $context Activity, or course for the files of a section.
     * @param int $sectionid Section, 0 for an activity.
     * @param bool $withusers Whether the backup has user data.
     * @return array[] Fields of the jobs.
     */
    public static function jobs(\context $context, int $sectionid, bool $withusers): array {
        global $DB;
        $rows = [];
        $select = "contextid = :contextid AND status = :status AND jobkind IN ('transcribe', 'narrate')";
        $params = ['contextid' => $context->id, 'status' => jobs::READY];
        foreach ($DB->get_fieldset_select(jobs::TABLE, 'id', $select, $params) as $jobid) {
            $job = jobs::get((int)$jobid);
            if ($job->bbbrecordingid ? $withusers : self::fits($job, $context, $sectionid)) {
                $row = array_intersect_key((array)$job, array_flip(['id', 'title', 'jobkind', 'language', 'sourcehash',
                    'bbbrecordingid', 'chapterid', 'timecreated', 'timemodified']));
                $rows[] = $row + ['userid' => $withusers ? $job->userid : 0];
            }
        }
        return $rows;
    }

    /**
     * Whether a restored recording has a transcript already, because the course had the same file before.
     *
     * @param int $contextid Activity or course.
     * @param string $sourcehash What identifies the recording.
     * @return bool
     */
    public static function has_transcript(int $contextid, string $sourcehash): bool {
        global $DB;
        return $DB->record_exists(jobs::TABLE, ['contextid' => $contextid, 'sourcehash' => $sourcehash,
            'jobkind' => 'transcribe', 'status' => jobs::READY]);
    }

    /**
     * Tie a restored job to what it belongs to now. When that was not restored, the job is removed.
     *
     * Texts get new addresses in their links during a restore and chapters get new ids, so audio versions need a new hash.
     *
     * @param int $jobid Restored job.
     * @param int $chapterid Restored chapter, 0 for none.
     * @param int $recordingid Restored recording of an online class, 0 for none.
     * @return bool Whether the job was kept.
     */
    public static function connect(int $jobid, int $chapterid, int $recordingid): bool {
        global $DB;
        $job = jobs::get($jobid);
        $context = \context::instance_by_id($job->contextid);
        if ($job->jobkind === 'narrate') {
            $text = (bool)$job->chapterid === (bool)$chapterid ? narrations::text($context, $chapterid) : null;
            $data = ['chapterid' => $chapterid, 'sourcehash' => $text->hash ?? null];
            $keep = $text && get_file_storage()->file_exists(
                $job->contextid,
                'local_aivideo',
                narrations::AREA,
                $jobid,
                '/',
                narrations::FILENAME
            );
        } else {
            $data = ['bbbrecordingid' => $recordingid];
            $keep = $job->bbbrecordingid ? $recordingid > 0 : self::has_recording($job, 0);
        }
        if (!$keep) {
            jobs::delete_where('id = :id', ['id' => $jobid]);
            return false;
        }
        $DB->update_record(jobs::TABLE, (object)($data + ['id' => $jobid]));
        return true;
    }

    /**
     * Whether a result still fits its recording or text.
     *
     * @param \stdClass $job Finished job.
     * @param \context $context Its activity or course.
     * @param int $sectionid Section, 0 for an activity.
     * @return bool
     */
    private static function fits(\stdClass $job, \context $context, int $sectionid): bool {
        if ($job->jobkind === 'narrate') {
            return narrations::text($context, $job->chapterid)?->hash === $job->sourcehash;
        }
        return self::has_recording($job, $sectionid);
    }

    /**
     * Whether the recording of a transcript is in its place.
     *
     * @param \stdClass $job Transcript.
     * @param int $sectionid Only in this section, 0 for everywhere in the activity or course.
     * @return bool
     */
    private static function has_recording(\stdClass $job, int $sectionid): bool {
        global $DB;
        $params = ['contextid' => $job->contextid, 'contenthash' => (string)$job->sourcehash];
        if ($sectionid) {
            $params += ['component' => 'course', 'filearea' => 'section', 'itemid' => $sectionid];
        }
        // Other plugins may keep copies of a deleted file in the same context, for example to undo a change.
        foreach ($DB->get_records('files', $params, 'id') as $record) {
            if (recordings::is_material(get_file_storage()->get_file_instance($record))) {
                return true;
            }
        }
        return false;
    }
}
