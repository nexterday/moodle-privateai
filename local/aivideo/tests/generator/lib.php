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

use local_aivideo\local\dialogues;
use local_aivideo\local\jobs;
use local_aivideo\local\practices;
use local_aivideo\local\storyboard;

/**
 * Data generator for local_aivideo.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_aivideo_generator extends component_generator_base {
    /**
     * Create a job without queueing any work.
     *
     * @param array $data Fields; courseid or contextid is required.
     * @return stdClass Job.
     */
    public function create_job(array $data): stdClass {
        global $DB;
        $context = isset($data['contextid']) ? context::instance_by_id((int)$data['contextid'])
            : context_course::instance((int)$data['courseid']);
        $now = jobs::now();
        $id = $DB->insert_record(jobs::TABLE, (object)($data + [
            'courseid' => $context->get_course_context()->instanceid,
            'contextid' => $context->id,
            'userid' => 0,
            'title' => 'Lecture 3',
            'jobkind' => 'transcribe',
            'status' => jobs::QUEUED,
            'timecreated' => $now,
            'timemodified' => $now,
        ]));
        return jobs::get((int)$id);
    }

    /**
     * Create a video whose storyboard waits for the teacher.
     *
     * @param array $data Fields; courseid is required.
     * @return stdClass Job.
     */
    public function create_storyboard(array $data): stdClass {
        $scenes = [
            ['scene_type' => 'slide', 'title' => 'Evaporation', 'narration' => 'The sun warms the sea and water evaporates.',
                'points' => ['Sun', 'Sea', 'Vapour']],
            ['scene_type' => 'diagram', 'title' => 'Condensation', 'narration' => 'High up the vapour cools and forms drops.',
                'visual_prompt' => 'Arrows from the sea to a cloud'],
        ];
        foreach ($scenes as $i => $scene) {
            $scenes[$i] = storyboard::clean($scene, $i + 1, []);
        }
        $title = $data['title'] ?? 'The water cycle';
        return $this->create_job($data + ['title' => $title, 'jobkind' => 'create', 'status' => jobs::REVIEW, 'progress' => 99,
            'teacherprompt' => 'About clouds <b>', 'optionsjson' => '{"audience":"","minutes":3,"style":"explainer","named":true}',
            'storyboardjson' => storyboard::encode(['version' => 1, 'title' => $title,
                'skipped' => [['label' => 'old.pdf', 'reason' => 'No text']], 'scenes' => $scenes])]);
    }

    /**
     * Create a speaking exercise.
     *
     * @param array $data Fields; courseid is required.
     * @return stdClass Exercise.
     */
    public function create_practice(array $data): stdClass {
        $data += ['userid' => 0, 'title' => 'At the bakery', 'language' => 'fr', 'level' => 'A2', 'role' => 'A friendly baker',
            'situation' => 'You buy bread.', 'goals' => 'Ordering politely', 'maxturns' => 4, 'visible' => 1];
        return practices::get(practices::save((int)$data['courseid'], (object)$data, (int)$data['userid']));
    }

    /**
     * Create a dialogue in which both have spoken once.
     *
     * @param array $data Fields practiceid (or practice, its title) and userid; optional status and feedback.
     * @return stdClass Dialogue.
     */
    public function create_dialogue(array $data): stdClass {
        global $DB;
        $now = jobs::now();
        $id = (int)$DB->insert_record(dialogues::TABLE, (object)($data + ['status' => dialogues::OPEN, 'timecreated' => $now,
            'timemodified' => $now]));
        foreach (['partner' => 'Bonjour !', 'learner' => 'Je veux un pain.'] as $speaker => $text) {
            $DB->insert_record(dialogues::TURNS, (object)['dialogueid' => $id, 'speaker' => $speaker, 'turntext' => $text,
                'itemid' => $speaker === 'partner' ? 0 : 1, 'timecreated' => $now]);
        }
        return dialogues::get($id);
    }

    /**
     * Recording of an online class, with what the BigBlueButton server would say about it. No server is asked while that is
     * in the cache of the activity.
     *
     * @param array $data Keys bigbluebuttonbnid (or activity, its course module id number) and name; optional groupid,
     *                    published, protected, playbacks (by type) and timemodified.
     * @return stdClass Record of the activity.
     */
    public function create_class_recording(array $data): stdClass {
        global $DB;
        $activity = $DB->get_record('bigbluebuttonbn', ['id' => $data['bigbluebuttonbnid']], '*', MUST_EXIST);
        $now = jobs::now();
        $record = (object)['courseid' => $activity->course, 'bigbluebuttonbnid' => $activity->id,
            'groupid' => $data['groupid'] ?? 0, 'recordingid' => sha1($data['name']) . '-1766400000000', 'headless' => 0,
            'imported' => 0, 'status' => 2, 'timecreated' => $now, 'usermodified' => 0,
            'timemodified' => $data['timemodified'] ?? $now];
        $record->id = $DB->insert_record('bigbluebuttonbn_recordings', $record);
        $formats = $data['playbacks'] ?? ['presentation' =>
            'https://bbb.example.org/playback/presentation/2.3/' . $record->recordingid];
        $playbacks = [];
        foreach ($formats as $type => $url) {
            $playbacks[$type] = ['type' => $type, 'url' => $url, 'length' => '45'];
        }
        \cache::make('mod_bigbluebuttonbn', 'recordings')->set($record->recordingid, [
            'recordID' => $record->recordingid,
            'meetingName' => $data['name'],
            'published' => ($data['published'] ?? true) ? 'true' : 'false',
            'protected' => ($data['protected'] ?? false) ? 'true' : 'false',
            'state' => 'published',
            'startTime' => '1766400000000',
            'endTime' => '1766402700000',
            'playbacks' => $playbacks,
        ]);
        return $record;
    }

    /**
     * Give a job a transcript segment and a caption file.
     *
     * @param stdClass $job Job.
     * @param string $text Spoken text.
     */
    public function create_result(stdClass $job, string $text = 'Water evaporates.'): void {
        global $DB;
        $DB->insert_record(jobs::SEGMENTS, (object)['jobid' => $job->id, 'contextid' => $job->contextid, 'itemid' => 0,
            'starttime' => 0, 'endtime' => 3.2, 'segmenttext' => $text]);
        get_file_storage()->create_file_from_string(['contextid' => $job->contextid, 'component' => 'local_aivideo',
            'filearea' => 'captions', 'itemid' => $job->id, 'filepath' => '/', 'filename' => 'captions.vtt'], 'WEBVTT');
    }
}
