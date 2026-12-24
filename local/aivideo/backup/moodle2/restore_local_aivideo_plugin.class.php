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

use local_aivideo\local\captions;
use local_aivideo\local\chapters;
use local_aivideo\local\class_watcher;
use local_aivideo\local\course_copy;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\local\practices;

/**
 * Restore of transcripts with captions, chapters and questions, of audio versions of texts, and of speaking exercises.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore of audio and video data.
 */
class restore_local_aivideo_plugin extends restore_local_plugin {
    /** @var string Name of the mapping of jobs, also used by the events. */
    private const JOB = 'local_aivideo_job';

    /** @var stdClass[] Old chapterid and bbbrecordingid by id of a restored job. */
    private array $restored = [];

    /**
     * Course paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('local_aivideo_choices', $this->get_pathfor('/aivideochoices')),
            new restore_path_element('local_aivideo_practice', $this->get_pathfor('/aivideopractices/aivideopractice')),
        ];
    }

    /**
     * Section paths.
     *
     * @return restore_path_element[]
     */
    protected function define_section_plugin_structure() {
        return $this->job_paths();
    }

    /**
     * Activity paths.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return $this->job_paths();
    }

    /**
     * Paths of jobs with all that belongs to them.
     *
     * @return restore_path_element[]
     */
    private function job_paths(): array {
        $job = $this->get_pathfor('/aivideojobs/aivideojob');
        return [
            new restore_path_element(self::JOB, $job),
            new restore_path_element('local_aivideo_segment', $job . '/aivideosegments/aivideosegment'),
            new restore_path_element('local_aivideo_checkpoint', $job . '/aivideocheckpoints/aivideocheckpoint'),
        ];
    }

    /**
     * Choices for the course. Recordings from before the restore are left alone. An existing course keeps its choice unless the
     * person may change it.
     *
     * @param array|object $data Data.
     */
    public function process_local_aivideo_choices($data): void {
        $context = context_course::instance($this->task->get_courseid());
        $maychange = $this->task->get_target() == backup::TARGET_NEW_COURSE
            || has_capability('local/aivideo:transcribe', $context, $this->task->get_userid());
        if ($maychange && $this->get_setting_value('users')) {
            class_watcher::set((int)$this->task->get_courseid(), (bool)((object)$data)->autoclass);
        }
    }

    /**
     * A speaking exercise. Without its author it belongs to the one who restores.
     *
     * @param array|object $data Data.
     */
    public function process_local_aivideo_practice($data): void {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        unset($data->id);
        $data->courseid = $this->task->get_courseid();
        $data->userid = $this->get_mappingid('user', $data->userid) ?: $this->task->get_userid();
        $this->set_mapping('local_aivideo_practice', $oldid, $DB->insert_record(practices::TABLE, $data));
    }

    /**
     * A finished job. Without the person who started it, it belongs to the one who restores, so that they can remove it.
     *
     * @param array|object $data Data.
     */
    public function process_local_aivideo_job($data): void {
        global $DB;
        $data = (object)$data;
        $contextid = (int)$this->task->get_contextid();
        if ($data->jobkind === 'transcribe' && course_copy::has_transcript($contextid, (string)$data->sourcehash)) {
            return;
        }
        $newid = (int)$DB->insert_record(jobs::TABLE, (object)[
            'courseid' => $this->task->get_courseid(),
            'contextid' => $contextid,
            'userid' => $this->get_mappingid('user', $data->userid) ?: $this->task->get_userid(),
            'title' => $data->title,
            'jobkind' => $data->jobkind,
            'status' => jobs::READY,
            'progress' => 100,
            'language' => $data->language,
            'sourcehash' => $data->sourcehash,
            'bbbrecordingid' => $data->bbbrecordingid,
            'chapterid' => $data->chapterid,
            'timecreated' => $data->timecreated,
            'timemodified' => $data->timemodified,
        ]);
        $this->set_mapping(self::JOB, $data->id, $newid);
        $this->restored[$newid] = $data;
    }

    /**
     * A sentence of a transcript.
     *
     * @param array|object $data Data.
     */
    public function process_local_aivideo_segment($data): void {
        global $DB;
        $data = (object)$data;
        $data->jobid = $this->get_mappingid(self::JOB, $data->jobid);
        if ($data->jobid) {
            $data->contextid = $this->task->get_contextid();
            $DB->insert_record(jobs::SEGMENTS, $data);
        }
    }

    /**
     * A question at the end of a chapter.
     *
     * @param array|object $data Data.
     */
    public function process_local_aivideo_checkpoint($data): void {
        global $DB;
        $data = (object)$data;
        $data->jobid = $this->get_mappingid(self::JOB, $data->jobid);
        if ($data->jobid) {
            $DB->insert_record(chapters::TABLE, $data);
        }
    }

    /**
     * Connect the results of a section.
     */
    public function after_restore_section(): void {
        $this->connect_jobs();
    }

    /**
     * Connect the results of an activity.
     */
    public function after_restore_module(): void {
        $this->connect_jobs();
    }

    /**
     * Add the files of the restored jobs and tie the jobs to the restored recordings and texts. The contexts of an activity,
     * and the ids and links in its content, are known only now.
     */
    private function connect_jobs(): void {
        if (!$this->restored) {
            return;
        }
        foreach ($this->restored as $jobid => $old) {
            $this->set_mapping(self::JOB, $old->id, $jobid, true);
        }
        $this->add_related_files('local_aivideo', captions::AREA, self::JOB);
        $this->add_related_files('local_aivideo', narrations::AREA, self::JOB);
        foreach ($this->restored as $jobid => $old) {
            course_copy::connect(
                $jobid,
                (int)$this->get_mappingid('book_chapter', $old->chapterid, 0),
                (int)$this->get_mappingid('bigbluebuttonbn_recordings', $old->bbbrecordingid, 0)
            );
        }
        jobs::refresh_search([(int)$this->task->get_contextid()]);
    }
}
