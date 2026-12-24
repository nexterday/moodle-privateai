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

namespace local_aivideo\pipeline;

use local_aivideo\local\captions;
use local_aivideo\local\class_media;
use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\local\recordings;
use local_aivideo\permanent_exception;
use local_privateai\api;

/**
 * Writes down what is said in a recording and makes captions of it.
 *
 * The media worker answers in the same request, so there is nothing to poll: check the file, listen, write the captions.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcribe implements pipeline_interface {
    #[\Override]
    public function run(\stdClass $job): step {
        return match ($job->status) {
            jobs::EXTRACTING => $this->check($job),
            jobs::SUBMITTING => $this->listen($job),
            jobs::IMPORTING => $this->write_captions($job),
            default => throw new permanent_exception('error:unexpected', 'local_aivideo'),
        };
    }

    #[\Override]
    public function lease(\stdClass $job): int {
        // Another worker must not start the same recording while the first still waits for the answer.
        return match (true) {
            $job->status === jobs::SUBMITTING => api::get_capabilities()['media']['timeout'] + 5 * MINSECS,
            $job->status === jobs::EXTRACTING && !empty($job->bbbrecordingid) => class_media::TIMEOUT + 10 * MINSECS,
            default => 10 * MINSECS,
        };
    }

    #[\Override]
    public function is_heavy(\stdClass $job): bool {
        return $job->status === jobs::SUBMITTING;
    }

    /**
     * Make sure the recording is there before the job waits for the AI server. That of an online class is fetched.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function check(\stdClass $job): step {
        if ($job->bbbrecordingid) {
            class_media::fetch($job);
        } else {
            $this->recording($job);
        }
        return new step(jobs::SUBMITTING, 5);
    }

    /**
     * Send the recording to the media worker and keep what it heard.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function listen(\stdClass $job): step {
        $options = ['component' => 'local_aivideo', 'userid' => $job->userid,
            'context' => \context::instance_by_id($job->contextid)];
        if ((string)$job->language !== '') {
            $options['language'] = $job->language;
        }
        try {
            $result = api::transcribe($this->recording($job), $options);
        } catch (\moodle_exception $e) {
            if ($e->errorcode === 'error:mediatype') {
                throw new permanent_exception($e->errorcode, $e->module, '', $e->a);
            }
            throw $e;
        }
        if (!$result['segments']) {
            throw new permanent_exception('error:nospeech', 'local_aivideo');
        }
        // Listening takes long: somebody may have cancelled the job or deleted the course meanwhile.
        if (engine::owns($job)) {
            captions::save_segments($job, $result['segments']);
        }
        $language = captions::language_code($result['language']);
        return new step(jobs::IMPORTING, 90, $language === '' ? [] : ['language' => $language]);
    }

    /**
     * Write the caption file.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function write_captions(\stdClass $job): step {
        captions::save_file($job);
        jobs::drop_source($job);
        return new step(jobs::READY, 100);
    }

    /**
     * The recording of the job.
     *
     * @param \stdClass $job Job.
     * @return \stored_file
     * @throws permanent_exception When it is gone.
     */
    private function recording(\stdClass $job): \stored_file {
        $file = $job->bbbrecordingid ? class_media::of_job($job) : recordings::of_job($job);
        return $file ?? throw new permanent_exception('error:recordinggone', 'local_aivideo');
    }
}
