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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;

/**
 * Steps for local_aivideo.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_aivideo extends behat_base {
    /**
     * Pages of a course for "I am on the "C1" "local_aivideo > ..." page".
     *
     * | Page       | Identifier        | Description                      |
     * | Jobs       | Course short name | Audio and video jobs of a course |
     * | Recordings | Course short name | Recordings and their captions    |
     * | Storyboard | Title             | Storyboard of a video            |
     * | Wizard     | Course short name | Wizard for a new video           |
     * | Practice   | Course short name | Speaking exercises of a course   |
     *
     * @param string $type Page name.
     * @param string $identifier Course short name, or title of a video.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        return match (strtolower($type)) {
            'jobs' => new moodle_url('/local/aivideo/index.php', ['courseid' => $this->get_course_id($identifier)]),
            'recordings' => new moodle_url('/local/aivideo/recordings.php', ['courseid' => $this->get_course_id($identifier)]),
            'storyboard' => new moodle_url('/local/aivideo/storyboard.php', ['id' => $DB->get_field(
                'local_aivideo_jobs',
                'id',
                ['title' => $identifier, 'jobkind' => 'create'],
                MUST_EXIST
            )]),
            'practice' => new moodle_url('/local/aivideo/practice.php', ['courseid' => $this->get_course_id($identifier)]),
            'wizard' => new moodle_url('/local/aivideo/create.php', ['courseid' => $this->get_course_id($identifier)]),
            default => throw new Exception('Unknown page "' . $type . '"'),
        };
    }

    /**
     * Connect the stand-in media worker.
     *
     * @Given a media worker is connected
     */
    public function a_media_worker_is_connected(): void {
        behat_util::get_data_generator()->get_plugin_generator('local_privateai')->create_media_connection();
    }

    /**
     * Connect the stand-in media worker that reads aloud.
     *
     * @Given a media worker that reads aloud is connected
     */
    public function a_media_worker_that_reads_aloud_is_connected(): void {
        behat_util::get_data_generator()->get_plugin_generator('local_privateai')->create_speech_connection();
    }

    /**
     * Check that the audio version is above the text and that the browser can play it.
     *
     * @Then I should be able to listen to the text
     */
    public function i_should_be_able_to_listen(): void {
        $script = "return (() => {
            const audio = document.querySelector('[data-region=\"lav-listen\"] audio');
            const text = document.querySelector('#mod_book-chapter, #region-main .generalbox');
            const above = audio && text && audio.compareDocumentPosition(text) & Node.DOCUMENT_POSITION_FOLLOWING;
            return above && audio.duration > 0 ? 'yes' : 'no';
        })()";
        $this->spin(function () use ($script): bool {
            if ($this->evaluate_script($script) !== 'yes') {
                throw new \Behat\Mink\Exception\ExpectationException('No sound above the text.', $this->getSession());
            }
            return true;
        });
    }

    /**
     * Do all steps of the waiting jobs.
     *
     * @Given the recordings have been transcribed
     */
    public function the_recordings_have_been_transcribed(): void {
        // A job takes three steps, each in its own task. Then the search reads the transcript.
        for ($i = 0; $i < 4; $i++) {
            $this->execute('behat_general::i_run_all_adhoc_tasks');
        }
    }

    /**
     * Do all steps of a video until its storyboard is ready.
     *
     * @Given the video has been planned
     */
    public function the_video_has_been_planned(): void {
        global $DB;
        for ($i = 0; $i < 12 && $DB->record_exists_select('local_aivideo_jobs', "status <> 'review'"); $i++) {
            $this->execute('behat_general::i_run_all_adhoc_tasks');
        }
    }

    /**
     * Connect the stand-in video worker.
     *
     * @Given a video worker is connected
     */
    public function a_video_worker_is_connected(): void {
        behat_util::get_data_generator()->get_plugin_generator('local_privateai')->create_video_connection();
    }

    /**
     * Connect the stand-in ComfyUI.
     *
     * @Given ComfyUI is connected
     */
    public function comfyui_is_connected(): void {
        behat_util::get_data_generator()->get_plugin_generator('local_privateai')->create_clip_connection();
    }

    /**
     * Give the page a microphone that hears a tone. The test browser has none, and hides it on pages without HTTPS.
     *
     * @Given the browser has a microphone
     */
    public function the_browser_has_a_microphone(): void {
        $this->execute_script("
            const getUserMedia = async() => {
                const context = new AudioContext();
                const tone = context.createOscillator();
                const target = context.createMediaStreamDestination();
                tone.connect(target);
                tone.start();
                return target.stream;
            };
            Object.defineProperty(navigator, 'mediaDevices', {value: {getUserMedia}, configurable: true});
            document.querySelector('[data-region=\"lav-microphone\"]').hidden = false;
        ");
    }

    /**
     * Do all steps of a video until it is finished. The work starts here if nobody asked for it yet.
     *
     * @Given /^the video "(?P<title>[^"]*)" has been made$/
     * @param string $title Title of the video.
     */
    public function the_video_has_been_made(string $title): void {
        global $DB;
        $conditions = ['title' => $title, 'jobkind' => 'create'];
        $id = (int)$DB->get_field('local_aivideo_jobs', 'id', $conditions, MUST_EXIST);
        \local_aivideo\local\jobs::make_video($id);
        for ($i = 0; $i < 12 && !$DB->record_exists('local_aivideo_jobs', $conditions + ['status' => 'ready']); $i++) {
            // Between two questions to the worker the job waits for a while.
            $DB->set_field('task_adhoc', 'nextruntime', 1, ['component' => 'local_aivideo']);
            $this->execute('behat_general::i_run_all_adhoc_tasks');
        }
    }

    /**
     * Add a picture to the material of a video.
     *
     * @Given /^the video "(?P<title>[^"]*)" has the picture "(?P<path>[^"]*)"$/
     * @param string $title Title of the video.
     * @param string $path File, from the root of Moodle.
     */
    public function the_video_has_the_picture(string $title, string $path): void {
        global $CFG, $DB;
        $job = $DB->get_record('local_aivideo_jobs', ['title' => $title, 'jobkind' => 'create'], '*', MUST_EXIST);
        $record = ['contextid' => $job->contextid, 'component' => 'local_aivideo', 'filearea' => 'material',
            'itemid' => $job->id, 'filepath' => '/', 'filename' => basename($path)];
        get_file_storage()->create_file_from_pathname($record, $CFG->dirroot . '/' . $path);
    }

    /**
     * Check that the preview of a scene shows a picture.
     *
     * @Then I should see the picture of the scene
     */
    public function i_should_see_the_picture_of_the_scene(): void {
        $script = "return (document.querySelector('.local-aivideo-picture')?.naturalWidth ?? 0) > 0";
        $this->spin(function () use ($script): bool {
            if (!$this->evaluate_script($script)) {
                throw new \Behat\Mink\Exception\ExpectationException('The picture is not shown.', $this->getSession());
            }
            return true;
        });
    }

    /**
     * Check the order of the scenes, separated by commas.
     *
     * @Then /^the storyboard should show the scenes "(?P<names>[^"]*)"$/
     * @param string $names Titles.
     */
    public function the_storyboard_should_show_the_scenes(string $names): void {
        $script = "return [...document.querySelectorAll('[data-region=\"lav-scenes\"] [data-region=\"lav-name\"]')]
            .map((node) => node.textContent).join(', ')";
        $this->spin(function () use ($script, $names): bool {
            $found = $this->evaluate_script($script);
            if ($found !== $names) {
                throw new \Behat\Mink\Exception\ExpectationException('Scenes: ' . $found, $this->getSession());
            }
            return true;
        });
    }

    /**
     * Give the recording of a file activity a finished transcript, with the columns second and sentence.
     *
     * @Given /^the recording of "(?P<activity>[^"]*)" has this transcript:$/
     * @param string $activity Name of the activity.
     * @param TableNode $table Sentences in order.
     */
    public function the_recording_has_this_transcript(string $activity, TableNode $table): void {
        $context = $this->get_cm_by_activity_name('resource', $activity)->context;
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        $file = reset($files);
        $job = behat_util::get_data_generator()->get_plugin_generator('local_aivideo')->create_job([
            'contextid' => $context->id, 'title' => $file->get_filename(), 'status' => 'ready',
            'sourcefileid' => $file->get_id(), 'sourcehash' => $file->get_contenthash()]);
        \local_aivideo\local\captions::save_segments($job, array_map(
            fn(array $row): array => ['start' => (float)$row['second'], 'end' => $row['second'] + 3.0, 'text' => $row['sentence']],
            $table->getHash()
        ));
    }

    /**
     * Give the transcript of a file activity chapters, with the columns second, title and question. Learners see the questions.
     *
     * @Given /^the recording of "(?P<activity>[^"]*)" has these chapters:$/
     * @param string $activity Name of the activity.
     * @param TableNode $table Chapters in order.
     */
    public function the_recording_has_these_chapters(string $activity, TableNode $table): void {
        global $DB;
        $context = $this->get_cm_by_activity_name('resource', $activity)->context;
        $job = $DB->get_record('local_aivideo_jobs', ['contextid' => $context->id, 'jobkind' => 'transcribe'], '*', MUST_EXIST);
        $positions = [];
        foreach (\local_aivideo\local\captions::records((int)$job->id) as $record) {
            $positions[(int)$record->starttime] = (int)$record->itemid;
        }
        $chapters = [];
        foreach ($table->getHash() as $row) {
            $chapters[$positions[(int)$row['second']]] = ['title' => $row['title'], 'question' => $row['question'],
                'visible' => true];
        }
        \local_aivideo\local\chapters::save((int)$job->id, $chapters);
    }

    /**
     * Check that the player stopped and the question is in focus.
     *
     * @Then /^the player should stop at second "(?P<second>\d+)" for a question$/
     * @param int $second Whole seconds.
     */
    public function the_player_should_stop_for_a_question(int $second): void {
        $script = "return (() => {
            const video = document.querySelector('video');
            const asked = document.activeElement.matches('[data-region=\"question\"]');
            return [video.paused, asked, Math.floor(video.currentTime)].join(' ');
        })()";
        $this->spin(function () use ($script, $second): bool {
            $found = $this->evaluate_script($script);
            if ($found !== "true true $second") {
                throw new \Behat\Mink\Exception\ExpectationException(
                    'Paused, question in focus, second: ' . $found,
                    $this->getSession()
                );
            }
            return true;
        });
    }

    /**
     * Check where the only video on the page is.
     *
     * @Then /^the player should be at second "(?P<second>\d+)"$/
     * @param int $second Whole seconds.
     */
    public function the_player_should_be_at_second(int $second): void {
        $this->spin(function () use ($second): bool {
            $found = $this->evaluate_script("return document.querySelector('video').currentTime");
            if ((int)$found !== $second) {
                throw new \Behat\Mink\Exception\ExpectationException('The player is at ' . $found, $this->getSession());
            }
            return true;
        });
    }

    /**
     * Check the captions of the only video on the page.
     *
     * @Then /^the player should offer "(?P<label>[^"]*)" captions$/
     * @param string $label Name of the captions.
     */
    public function the_player_should_offer_captions(string $label): void {
        // Video.js takes the captions over from the browser and keeps a list of its own.
        $script = "return (() => {
            const video = document.querySelector('video');
            const player = video.closest('.video-js')?.player;
            const lists = [video.textTracks, player ? player.textTracks() : []];
            return lists.flatMap((list) => Array.from(list)).map((track) => track.label).join('|');
        })()";
        $this->spin(function () use ($script, $label): bool {
            $found = (string)$this->evaluate_script($script);
            if (!in_array($label, explode('|', $found), true)) {
                throw new \Behat\Mink\Exception\ExpectationException('Captions found: ' . $found, $this->getSession());
            }
            return true;
        });
    }
}
