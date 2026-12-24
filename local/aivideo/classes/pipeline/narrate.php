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

use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\permanent_exception;
use local_privateai\api;

/**
 * Reads a Page or a chapter of a Book aloud.
 *
 * The text is cut into pieces of about a minute. Each is one step, so a long chapter never blocks a task runner, and after a
 * crash only one piece is repeated. The pieces wait in the file area "source" until they are joined.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class narrate implements pipeline_interface {
    /** @var int Most pieces of one text, about two hours. */
    public const MAX_PIECES = 120;

    #[\Override]
    public function run(\stdClass $job): step {
        return match ($job->status) {
            jobs::EXTRACTING => $this->read($job),
            jobs::SUBMITTING => $this->speak($job),
            jobs::IMPORTING => $this->join($job),
            default => throw new permanent_exception('error:unexpected', 'local_aivideo'),
        };
    }

    #[\Override]
    public function lease(\stdClass $job): int {
        return $job->status === jobs::SUBMITTING
            ? api::get_capabilities()['media']['speech']['timeout'] + 5 * MINSECS : 10 * MINSECS;
    }

    #[\Override]
    public function is_heavy(\stdClass $job): bool {
        return $job->status === jobs::SUBMITTING;
    }

    /**
     * Cut the text into pieces. It may have changed since the job was started.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function read(\stdClass $job): step {
        $context = \context::instance_by_id($job->contextid);
        $text = narrations::text($context, $job->chapterid) ?? throw new permanent_exception('error:textgone', 'local_aivideo');
        $pieces = narrations::pieces($context, $text, (string)$job->language);
        if (!$pieces) {
            throw new permanent_exception('error:notext', 'local_aivideo');
        }
        if (count($pieces) > self::MAX_PIECES) {
            throw new permanent_exception('error:texttoolong', 'local_aivideo');
        }
        jobs::drop_source($job);
        return new step(jobs::SUBMITTING, 5, ['contextbundle' => json_encode($pieces), 'sourcehash' => $text->hash]);
    }

    /**
     * Have the next piece read aloud.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function speak(\stdClass $job): step {
        $pieces = $this->pieces($job);
        $parts = $this->parts($job);
        $next = array_key_first(array_diff_key($pieces, $parts));
        if ($next !== null) {
            $result = api::speak($pieces[$next], ['component' => 'local_aivideo', 'userid' => $job->userid,
                'context' => \context::instance_by_id($job->contextid), 'language' => (string)$job->language]);
            // Speaking takes a while: somebody may have cancelled the job or deleted the course meanwhile.
            if (engine::owns($job)) {
                get_file_storage()->create_file_from_string(['contextid' => $job->contextid, 'component' => 'local_aivideo',
                    'filearea' => jobs::SOURCEAREA, 'itemid' => $job->id, 'filepath' => '/',
                    'filename' => "$next.mp3"], $result['audio']);
            }
        }
        $done = count($parts) + 1;
        return $done >= count($pieces) ? new step(jobs::IMPORTING, 95)
            : new step(jobs::SUBMITTING, 5 + intdiv(90 * $done, count($pieces)));
    }

    /**
     * Join the pieces to one file. It names no person, because it belongs to the course.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function join(\stdClass $job): step {
        $fs = get_file_storage();
        $parts = $this->parts($job);
        if (count($parts) < count($this->pieces($job))) {
            // The last try may have stopped after its work was done.
            return $fs->file_exists($job->contextid, 'local_aivideo', narrations::AREA, $job->id, '/', narrations::FILENAME)
                ? $this->ready() : new step(jobs::SUBMITTING, 5);
        }
        $path = make_request_directory() . '/' . narrations::FILENAME;
        foreach ($parts as $part) {
            file_put_contents($path, $part->get_content(), FILE_APPEND);
        }
        $fs->delete_area_files($job->contextid, 'local_aivideo', narrations::AREA, $job->id);
        $fs->create_file_from_pathname(['contextid' => $job->contextid, 'component' => 'local_aivideo',
            'filearea' => narrations::AREA, 'itemid' => $job->id, 'filepath' => '/',
            'filename' => narrations::FILENAME], $path);
        jobs::drop_source($job);
        return $this->ready();
    }

    /**
     * Done. The copy of the text is not needed any more.
     *
     * @return step
     */
    private function ready(): step {
        return new step(jobs::READY, 100, ['contextbundle' => null]);
    }

    /**
     * The pieces of the text.
     *
     * @param \stdClass $job Job.
     * @return string[]
     */
    private function pieces(\stdClass $job): array {
        return json_decode((string)$job->contextbundle, true)
            ?: throw new permanent_exception('error:unexpected', 'local_aivideo');
    }

    /**
     * The pieces that were read aloud already.
     *
     * @param \stdClass $job Job.
     * @return \stored_file[] By position.
     */
    private function parts(\stdClass $job): array {
        $files = get_file_storage()->get_area_files($job->contextid, 'local_aivideo', jobs::SOURCEAREA, $job->id, 'id', false);
        $parts = [];
        foreach ($files as $file) {
            $parts[(int)$file->get_filename()] = $file;
        }
        ksort($parts);
        return $parts;
    }
}
