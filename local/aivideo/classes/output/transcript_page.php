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

namespace local_aivideo\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use local_aivideo\local\captions;
use local_aivideo\local\chapters;
use local_aivideo\local\class_recordings;
use local_aivideo\local\passages;
use local_aivideo\local\recordings;

/**
 * A transcript with its player, in chapters if it has any. Every sentence leads to its moment in the recording.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcript_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $job Finished transcript job.
     * @param int|null $time Second to open the recording at, null for the beginning.
     * @param bool $candelete Whether the user may delete the transcript.
     * @param bool $canedit Whether the user may change its chapters.
     */
    public function __construct(
        /** @var \stdClass Job. */
        private readonly \stdClass $job,
        /** @var int|null Second to open at. */
        private readonly ?int $time,
        /** @var bool Whether to offer deleting. */
        private readonly bool $candelete,
        /** @var bool Whether to offer chapters. */
        private readonly bool $canedit = false
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $records = array_values(captions::records($this->job->id));
        $timed = passages::has_times($records);
        $current = $timed && $this->time !== null ? $this->current($records) : null;
        $chapters = chapters::get($this->job->id);
        $sections = $this->sections($records, $chapters, $timed, $current);
        $source = $this->source($current !== null);
        $linked = $timed && $source['player'] !== '';
        return $source + $this->editing($chapters, $timed) + [
            'language' => captions::language_name($this->job->language),
            'captionsurl' => (string)captions::url($this->job, true)?->out(false),
            'haschapters' => (bool)$chapters,
            'sections' => $sections,
            'linked' => $linked,
            'pauses' => $linked && array_filter(array_column($sections, 'question')),
            'courseid' => $this->job->courseid,
            'jobid' => $this->job->id,
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Where to hear the recording: in the player here, or in BigBlueButton. It may also be gone.
     *
     * @param bool $found Whether there is a sentence at the wanted time.
     * @return array
     */
    private function source(bool $found): array {
        $isclass = (bool)$this->job->bbbrecordingid;
        $recording = $isclass ? null : recordings::of_job($this->job);
        $watchurl = $isclass ? class_recordings::watch_url($this->job) : null;
        $time = $found ? captions::short_time($this->time) : '';
        return [
            'player' => $recording ? $this->player($recording) : '',
            'watchurl' => (string)$watchurl?->out(false),
            'gone' => !$recording && !$watchurl,
            'startat' => $recording ? $time : '',
            'foundat' => $recording ? '' : $time,
            'startseconds' => $found ? $this->time : 0,
        ];
    }

    /**
     * What the user may change.
     *
     * @param array[] $chapters Chapters by position.
     * @param bool $timed Whether the times mean anything. Chapters need them.
     * @return array
     */
    private function editing(array $chapters, bool $timed): array {
        $drafts = array_filter(
            $chapters,
            static fn(array $chapter): bool => $chapter['question'] !== '' && !$chapter['visible']
        );
        $chaptersurl = new \moodle_url('/local/aivideo/chapters.php', ['id' => $this->job->id]);
        return [
            'chaptersurl' => $this->canedit && $timed ? $chaptersurl->out(false) : '',
            'drafts' => $this->canedit ? count($drafts) : 0,
            'deleteurl' => $this->candelete ? (new \moodle_url('/local/aivideo/index.php'))->out(false) : '',
        ];
    }

    /**
     * The player.
     *
     * @param \stored_file $recording Recording.
     * @return string
     */
    private function player(\stored_file $recording): string {
        global $PAGE;
        return \core_media_manager::instance($PAGE)->embed_url(
            recordings::url($recording),
            $this->job->title,
            0,
            0,
            [\core_media_manager::OPTION_BLOCK => true]
        );
    }

    /**
     * The transcript in chapters. Sentences before the first one have no title, and without chapters there is one section.
     *
     * @param \stdClass[] $records Sentences.
     * @param array[] $chapters Chapters by position.
     * @param bool $timed Whether the times mean anything.
     * @param int|null $current Sentence the recording opens at.
     * @return array[]
     */
    private function sections(array $records, array $chapters, bool $timed, ?int $current): array {
        $context = \context::instance_by_id($this->job->contextid);
        $sections = [];
        foreach ($records as $i => $record) {
            $chapter = $chapters[$record->itemid] ?? null;
            if ($chapter || !$sections) {
                $sections[] = ['title' => $chapter['title'] ?? '', 'number' => count($sections) + 1, 'segments' => [],
                    'question' => $chapter && $chapter['question'] !== '' && $chapter['visible']
                        ? chapters::render_question($chapter['question'], $context) : ''];
            }
            $last = array_key_last($sections);
            $sections[$last]['segments'][] = $this->segment($record, $timed, $i === $current);
            // The question comes when the chapter has been heard.
            $sections[$last]['askat'] = (float)($records[$i + 1]->starttime ?? max($record->starttime, $record->endtime));
        }
        return array_map(static fn(array $section): array => $section + array_intersect_key(
            $section['segments'][0],
            ['time' => 1, 'seconds' => 1, 'url' => 1]
        ), $sections);
    }

    /**
     * One sentence. Links name whole seconds, so they start a moment early rather than late.
     *
     * @param \stdClass $record Sentence.
     * @param bool $timed Whether the times mean anything.
     * @param bool $iscurrent Whether the recording opens here.
     * @return array
     */
    private function segment(\stdClass $record, bool $timed, bool $iscurrent): array {
        $seconds = (int)$record->starttime;
        return [
            'time' => $timed ? captions::short_time($seconds) : '',
            'seconds' => $seconds,
            'url' => (new \moodle_url('/local/aivideo/transcript.php', ['id' => $this->job->id, 't' => $seconds]))->out(false),
            'text' => $record->segmenttext,
            'current' => $iscurrent,
        ];
    }

    /**
     * Position of the sentence that is said at the wanted time.
     *
     * @param \stdClass[] $records Sentences.
     * @return int
     */
    private function current(array $records): int {
        $current = 0;
        foreach ($records as $i => $record) {
            if ((int)$record->starttime > $this->time) {
                break;
            }
            $current = $i;
        }
        return $current;
    }
}
