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

use mod_bigbluebuttonbn\instance;
use mod_bigbluebuttonbn\local\proxy\recording_proxy;
use mod_bigbluebuttonbn\recording;

/**
 * Recordings of online classes held with BigBlueButton, and who may read their transcripts.
 *
 * Moodle only knows that a recording exists. Its name, state and media are on the BigBlueButton server, whose answers the
 * activity keeps for some minutes. Recordings imported from other courses are left out: they are transcribed where they were
 * made.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class class_recordings {
    /** @var string Table of the activity. */
    private const TABLE = 'bigbluebuttonbn_recordings';

    /** @var string[] Playback formats people can watch, the best first. */
    private const FORMATS = ['presentation', 'video', 'podcast'];

    /**
     * Whether online classes are in use on this site.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return (bool)\core_plugin_manager::instance()->get_plugin_info('mod_bigbluebuttonbn')?->is_enabled();
    }

    /**
     * The recordings of a course that a user may see, in the order of the course page.
     *
     * @param \stdClass $course Course.
     * @param int $userid User.
     * @return array[] Keys recordingid, name, time (when the class began), place (name of the activity), cmid, reachable
     *                 (whether the server knows it) and job (latest transcript job or null).
     */
    public static function in_course(\stdClass $course, int $userid): array {
        if (!self::is_available()) {
            return [];
        }
        $list = [];
        $jobs = recordings::jobs_by_recording((int)$course->id);
        $records = self::records('r.courseid = :courseid', ['courseid' => $course->id]);
        $metadata = self::metadata(array_column($records, 'recordingid'));
        foreach (get_fast_modinfo($course, $userid)->get_instances_of('bigbluebuttonbn') as $cm) {
            foreach ($cm->uservisible && !$cm->deletioninprogress ? $records : [] as $record) {
                $isours = (int)$record->bigbluebuttonbnid === (int)$cm->instance;
                if (!$isours || !self::group_allows($cm, $cm->context, (int)$record->groupid, $userid)) {
                    continue;
                }
                $found = $metadata[$record->recordingid] ?? null;
                $list[] = ['recordingid' => (int)$record->id, 'name' => self::name($found) ?: $cm->name,
                    'time' => self::time($record, $found), 'place' => $cm->get_formatted_name(), 'cmid' => (int)$cm->id,
                    'reachable' => $found !== null,
                    'job' => $jobs[recordings::key((int)$cm->context->id, self::hash($record->recordingid))] ?? null];
            }
        }
        return $list;
    }

    /**
     * Start the transcript of a recording. A recording that has one, or is being worked on, is not done twice.
     *
     * @param int $recordingid Id of the recording in Moodle.
     * @param string $language Language that is spoken, empty to let the worker find out.
     * @param int $userid Who asks for it, 0 for automatic work.
     * @return int Job id, of the existing job if there is one.
     * @throws \moodle_exception When there is no such recording for this user, or no worker is set up.
     */
    public static function transcribe(int $recordingid, string $language, int $userid): int {
        $record = self::is_available() ? self::record($recordingid) : null;
        $cm = $record ? self::course_module($record) : null;
        $context = $cm ? \context_module::instance($cm->id) : null;
        if (!$context || ($userid && !self::group_allows($cm, $context, (int)$record->groupid, $userid))) {
            throw new \moodle_exception('error:noclass', 'local_aivideo');
        }
        $metadata = self::metadata([$record->recordingid])[$record->recordingid] ?? null;
        $date = userdate(self::time($record, $metadata), get_string('strftimedatetimeshort', 'langconfig'));
        return recordings::start_once($context, self::hash($record->recordingid), [
            'title' => shorten_text(self::name($metadata) ?: $cm->name, 200, true) . ', ' . $date,
            'language' => $language === '' ? null : $language,
            'bbbrecordingid' => $recordingid,
        ], $userid);
    }

    /**
     * Whether a user who may enter the activity may read the transcript of a recording: the same people who may watch it.
     *
     * @param int $recordingid Id of the recording in Moodle.
     * @param \context $context Activity.
     * @param int $userid User.
     * @return bool
     */
    public static function can_see(int $recordingid, \context $context, int $userid): bool {
        $record = self::is_available() ? self::record($recordingid) : null;
        $cm = $record ? self::course_module($record) : null;
        if (!$cm || (int)$cm->id !== (int)$context->instanceid) {
            return false;
        }
        return self::group_allows($cm, $context, (int)$record->groupid, $userid)
            && (has_capability('mod/bigbluebuttonbn:managerecordings', $context, $userid)
                || (self::shows_recordings((int)$cm->instance) && self::is_published($record->recordingid)));
    }

    /**
     * Finished transcripts of an activity that the assistant may answer from.
     *
     * @param \cm_info $cm Activity.
     * @return array[] List of job and group id. The group is 0 when everybody who may enter may read it.
     */
    public static function searchable(\cm_info $cm): array {
        global $DB;
        if ($cm->modname !== 'bigbluebuttonbn' || !self::is_available()) {
            return [];
        }
        $jobids = $DB->get_fieldset_select(
            jobs::TABLE,
            'id',
            'contextid = :contextid AND jobkind = :kind AND status = :status AND bbbrecordingid > 0',
            ['contextid' => $cm->context->id, 'kind' => 'transcribe', 'status' => jobs::READY]
        );
        if (!$jobids || !self::shows_recordings((int)$cm->instance)) {
            return [];
        }
        $found = [];
        $separate = groups_get_activity_groupmode($cm) == SEPARATEGROUPS;
        foreach ($jobids as $jobid) {
            $job = jobs::get((int)$jobid);
            $record = self::record($job->bbbrecordingid);
            // With separate groups, a class without a group is for teachers only. The search cannot tell them apart.
            $isopen = $record && ($record->groupid || !$separate);
            if ($isopen && self::is_published($record->recordingid)) {
                $found[] = [$job, (int)$record->groupid];
            }
        }
        return $found;
    }

    /**
     * Where to watch the recording of a transcript.
     *
     * @param \stdClass $job Transcript job.
     * @return \moodle_url|null Null when it is gone, or the server does not answer.
     */
    public static function watch_url(\stdClass $job): ?\moodle_url {
        $record = self::is_available() ? self::record($job->bbbrecordingid) : null;
        $playbacks = $record ? self::metadata([$record->recordingid])[$record->recordingid]['playbacks'] ?? [] : [];
        foreach (self::FORMATS as $format) {
            if (isset($playbacks[$format])) {
                return new \moodle_url('/mod/bigbluebuttonbn/bbb_view.php', ['action' => 'play',
                    'bn' => $record->bigbluebuttonbnid, 'rid' => $record->id, 'rtype' => $format]);
            }
        }
        return null;
    }

    /**
     * A recording that can be used: made in its activity, finished and not removed.
     *
     * @param int $id Id of the recording in Moodle.
     * @return \stdClass|null
     */
    public static function record(int $id): ?\stdClass {
        return self::records('r.id = :id', ['id' => $id])[$id] ?? null;
    }

    /**
     * Recordings that can be used, the oldest first.
     *
     * @param string $select Further condition on the table with the alias r.
     * @param array $params Named parameters.
     * @return \stdClass[] By id.
     */
    public static function records(string $select, array $params): array {
        global $DB;
        return $DB->get_records_sql(
            'SELECT r.id, r.courseid, r.bigbluebuttonbnid, r.groupid, r.recordingid, r.timecreated, r.timemodified
               FROM {' . self::TABLE . "} r
              WHERE r.imported = 0 AND r.headless = 0 AND r.status IN (:processed, :notified) AND $select
           ORDER BY r.timecreated, r.id",
            $params + ['processed' => recording::RECORDING_STATUS_PROCESSED, 'notified' => recording::RECORDING_STATUS_NOTIFIED]
        );
    }

    /**
     * What the BigBlueButton server knows about recordings.
     *
     * @param string[] $recordingids Ids of the server.
     * @return array[] By id. Recordings are missing when the server does not know them or does not answer.
     */
    public static function metadata(array $recordingids): array {
        try {
            return recording_proxy::fetch_recordings(array_values(array_unique($recordingids)));
        } catch (\Throwable $e) {
            debugging('local_aivideo: the BigBlueButton server did not answer: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [];
        }
    }

    /**
     * Whether learners may watch a recording.
     *
     * @param string $recordingid Id of the server.
     * @return bool False when the server does not answer.
     */
    private static function is_published(string $recordingid): bool {
        return (self::metadata([$recordingid])[$recordingid]['published'] ?? '') === 'true';
    }

    /**
     * Whether an activity shows its recordings to learners.
     *
     * @param int $instanceid Activity instance.
     * @return bool
     */
    private static function shows_recordings(int $instanceid): bool {
        global $DB;
        return (int)$DB->get_field('bigbluebuttonbn', 'type', ['id' => $instanceid]) !== instance::TYPE_ROOM_ONLY;
    }

    /**
     * Whether the group mode lets a user see a recording, by the rules of the activity.
     *
     * @param \stdClass|\cm_info $cm Activity.
     * @param \context $context Its context.
     * @param int $groupid Group of the class, 0 for none.
     * @param int $userid User.
     * @return bool
     */
    private static function group_allows(
        \stdClass|\cm_info $cm,
        \context $context,
        int $groupid,
        int $userid
    ): bool {
        if (
            groups_get_activity_groupmode($cm) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context, $userid)
        ) {
            return true;
        }
        // People without a group see the classes without one.
        return $groupid ? groups_is_member($groupid, $userid)
            : !groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id', false, true);
    }

    /**
     * The activity a recording was made in.
     *
     * @param \stdClass $record Recording.
     * @return \stdClass|null
     */
    private static function course_module(\stdClass $record): ?\stdClass {
        return get_coursemodule_from_instance('bigbluebuttonbn', $record->bigbluebuttonbnid, $record->courseid) ?: null;
    }

    /**
     * Name of a class.
     *
     * @param array|null $metadata Answer of the server.
     * @return string Empty when unknown.
     */
    private static function name(?array $metadata): string {
        $name = $metadata['meta_bbb-recording-name'] ?? $metadata['meetingName'] ?? '';
        return is_string($name) ? trim(clean_param($name, PARAM_TEXT)) : '';
    }

    /**
     * When a class began.
     *
     * @param \stdClass $record Recording.
     * @param array|null $metadata Answer of the server, with the time in milliseconds.
     * @return int
     */
    private static function time(\stdClass $record, ?array $metadata): int {
        return intdiv((int)($metadata['startTime'] ?? 0), 1000) ?: (int)$record->timecreated;
    }

    /**
     * What identifies a recording in its activity.
     *
     * @param string $recordingid Id of the server.
     * @return string
     */
    private static function hash(string $recordingid): string {
        return sha1('bigbluebuttonbn:' . $recordingid);
    }
}
