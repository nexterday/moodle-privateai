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
use local_aivideo\local\clips;
use local_aivideo\local\jobs;
use local_aivideo\local\production;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;

/**
 * A video for its owner: the storyboard, how far the work is, or the finished video.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class storyboard_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $job Job.
     */
    public function __construct(
        /** @var \stdClass Job. */
        private readonly \stdClass $job,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $job = $this->job;
        $isready = $job->status === jobs::REVIEW;
        $storyboard = storyboard::get($job);
        $url = new \moodle_url('/local/aivideo/storyboard.php', ['id' => $job->id]);
        return [
            'jobid' => $job->id,
            'isready' => $isready,
            'job' => $isready || $job->status === jobs::READY ? null : job_status::export($job),
            'about' => $this->about(),
            'video' => $job->status === jobs::READY ? $this->video() : null,
            'canreopen' => !$isready && !jobs::is_active($job) && storyboard::is_complete($job),
            'request' => $job->teacherprompt,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'changeurl' => (new \moodle_url('/local/aivideo/create.php', ['courseid' => $job->courseid, 'from' => $job->id]))
                ->out(false),
            'jobsurl' => (new \moodle_url('/local/aivideo/index.php', ['courseid' => $job->courseid]))->out(false),
            'canrestart' => $isready || in_array($job->status, [jobs::FAILED, jobs::CANCELLED], true),
            'candelete' => !jobs::is_active($job),
        ] + ($isready ? [
            'obstacle' => $this->obstacle($storyboard['scenes']),
            'version' => $storyboard['version'],
            'title' => $storyboard['title'],
            'summary' => self::summary($storyboard['scenes']),
            'skipped' => $storyboard['skipped'],
            'hasskipped' => (bool)$storyboard['skipped'],
            'scenes' => array_map(self::scene(...), $storyboard['scenes']),
            'data' => json_encode($storyboard['scenes'], JSON_UNESCAPED_UNICODE),
            'images' => $this->images(),
            'hasimages' => (bool)video_projects::images($job),
            // A clip that is in the storyboard can be chosen again, also when ComfyUI was disconnected since.
            'hasclips' => clips::is_possible() || clips::scenes($storyboard['scenes']),
            'maxscenes' => storyboard::MAX_SCENES,
            'maxtitle' => storyboard::MAX_TITLE,
            'maxnarration' => storyboard::MAX_NARRATION,
            'maxvisual' => storyboard::MAX_VISUAL,
        ] : []);
    }

    /**
     * What is going on, while there is something to wait for.
     *
     * @return string
     */
    private function about(): string {
        return match (true) {
            !jobs::is_active($this->job) => '',
            in_array($this->job->status, [jobs::SUBMITTING, jobs::POLLING, jobs::IMPORTING], true) =>
                get_string('make:working', 'local_aivideo'),
            default => get_string('storyboard:working', 'local_aivideo'),
        };
    }

    /**
     * Why the video cannot be made right now.
     *
     * @param array[] $scenes Scenes.
     * @return string Empty when it can be made.
     */
    private function obstacle(array $scenes): string {
        $obstacle = production::obstacle($scenes);
        return $obstacle === '' ? '' : get_string($obstacle, 'local_aivideo', clips::MAX);
    }

    /**
     * The finished video.
     *
     * @return array
     */
    private function video(): array {
        $language = captions::language_code((string)$this->job->language);
        $length = (float)(storyboard::get($this->job)['length'] ?? 0);
        return [
            'url' => production::url($this->job)->out(false),
            'downloadurl' => production::url($this->job, true)->out(false),
            'captionsurl' => (string)captions::url($this->job)?->out(false),
            'captionsdownloadurl' => (string)captions::url($this->job, true)?->out(false),
            'language' => $language,
            'label' => captions::language_name($language) ?: get_string('captions:label', 'local_aivideo'),
            'length' => get_string('video:lengthof', 'local_aivideo', captions::short_time($length)),
        ];
    }

    /**
     * Number of scenes and length, in words.
     *
     * @param array[] $scenes Scenes.
     * @return string
     */
    public static function summary(array $scenes): string {
        return get_string('storyboard:summary', 'local_aivideo', ['count' => count($scenes),
            'time' => captions::short_time(storyboard::total($scenes))]);
    }

    /**
     * Length of a scene.
     *
     * @param array $scene Scene.
     * @return string
     */
    public static function duration(array $scene): string {
        return captions::short_time($scene['duration_sec']);
    }

    /**
     * An entry of the list, for the template local_aivideo/storyboard_scene.
     *
     * @param array $scene Scene.
     * @return array
     */
    private static function scene(array $scene): array {
        $name = $scene['title'] === '' ? get_string('storyboard:untitled', 'local_aivideo') : $scene['title'];
        return ['id' => $scene['id'], 'name' => $name, 'duration' => self::duration($scene),
            'type' => get_string('storyboard:type_' . $scene['scene_type'], 'local_aivideo')];
    }

    /**
     * Pictures the teacher added.
     *
     * @return array[]
     */
    private function images(): array {
        $images = [];
        foreach (array_keys(video_projects::images($this->job)) as $name) {
            $images[] = ['name' => (string)$name, 'url' => \moodle_url::make_pluginfile_url(
                $this->job->contextid,
                'local_aivideo',
                jobs::MATERIALAREA,
                $this->job->id,
                '/',
                (string)$name
            )->out(false)];
        }
        return $images;
    }
}
