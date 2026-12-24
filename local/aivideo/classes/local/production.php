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

use local_aivideo\permanent_exception;
use local_aivideo\pipeline\step;
use local_aivideo\task\forget_video;
use local_privateai\api;

/**
 * Turns a checked storyboard into a video: has every scene read aloud, drawn or filmed, hands all of it to the video worker,
 * waits, and stores the video with its captions.
 *
 * While it works, contextbundle holds the lengths of the recorded narrations by scene (sound), when the worker began (since),
 * how often it lost the video (lost), and the clip that is being made (see clips). The sound itself waits in the file area
 * "source".
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class production {
    /** @var string File area of finished videos. */
    public const AREA = 'videos';

    /** @var string Name of a finished video. */
    public const FILENAME = 'video.mp4';

    /** @var float Seconds a scene is seen before the narrator speaks. */
    public const LEAD = 0.4;

    /** @var float Seconds a scene is seen after the narrator has finished. */
    public const REST = 0.8;

    /** @var int Pictures in a second. Scenes last a whole number of them, so sound and captions stay together. */
    public const FRAMES = 25;

    /** @var int Times a video the worker lost is handed in again. */
    private const MAX_LOST = 1;

    /** @var string[] Languages written from right to left. */
    private const RIGHT_TO_LEFT = ['ar', 'ckb', 'dv', 'fa', 'he', 'ps', 'ug', 'ur', 'yi'];

    /**
     * What is missing on this site to make a video.
     *
     * @param array[] $scenes Scenes.
     * @return string Name of a string, empty when nothing is missing.
     */
    public static function obstacle(array $scenes): string {
        $features = api::get_capabilities()['features'];
        if (!in_array('render', $features, true)) {
            return 'make:noworker';
        }
        $isspoken = implode('', array_column($scenes, 'narration')) !== '';
        $isplanned = array_filter($scenes, static fn(array $scene): bool => ($scene['scene_type'] ?? '') === storyboard::CLIP
            || ($scene['scene_type'] ?? '') === storyboard::DIAGRAM && empty($scene['drawing']));
        $obstacle = $isspoken && !in_array('speak', $features, true) ? 'make:novoice' : clips::obstacle($scenes);
        return $obstacle === '' && $isplanned && !api::get_engine_state(planner::DRAWING)['ready'] ? 'make:noengine' : $obstacle;
    }

    /**
     * Do the next piece of work before the video can be handed in, or hand it in.
     *
     * @param \stdClass $job Claimed job.
     * @return step
     */
    public static function prepare(\stdClass $job): step {
        $storyboard = storyboard::get($job);
        $scenes = $storyboard['scenes'];
        $obstacle = self::obstacle($scenes);
        if ($obstacle !== '') {
            throw new permanent_exception($obstacle, 'local_aivideo', '', clips::MAX);
        }
        $state = self::state($job);
        $silent = array_filter($scenes, static fn(array $scene): bool =>
            $scene['narration'] !== '' && !isset($state['sound'][$scene['id']]));
        $undrawn = array_filter($scenes, static fn(array $scene): bool =>
            $scene['scene_type'] === storyboard::DIAGRAM && !self::is_drawn($scene, $job));
        $unfilmed = array_filter(clips::scenes($scenes), static fn(array $scene): bool => !clips::get($job, $scene));
        $left = count($silent) + count($undrawn) + count($unfilmed);
        if (!$left) {
            return self::hand_in($job, $storyboard, $state);
        }
        $progress = (int)max(1, 50 - 50 * $left / (2 * count($scenes)));
        if ($silent) {
            $scene = reset($silent);
            $state['sound'][$scene['id']] = self::speak($job, $scene);
            return new step(jobs::SUBMITTING, $progress, ['contextbundle' => self::encode($state)]);
        }
        if (!$undrawn) {
            // The clips come last, because they take the longest.
            [$state, $clipid, $delay] = clips::advance($job, reset($unfilmed), $state);
            return new step(jobs::SUBMITTING, $progress, ['contextbundle' => self::encode($state),
                'externaljobid' => $clipid], $delay);
        }
        $i = array_key_first($undrawn);
        $drawing = (new planner($job))->drawing($scenes[$i]);
        $storyboard['scenes'][$i] = ['drawing' => $drawing, 'drawingof' => self::drawing_key($scenes[$i], $job)] + $scenes[$i];
        return new step(jobs::SUBMITTING, $progress, ['storyboardjson' => storyboard::encode($storyboard)]);
    }

    /**
     * Ask the worker how far it is.
     *
     * @param \stdClass $job Claimed job.
     * @return step
     */
    public static function wait(\stdClass $job): step {
        $state = self::state($job);
        $video = api::get_video((string)$job->externaljobid);
        if ($video['status'] === 'done') {
            return new step(jobs::IMPORTING, 95);
        }
        if ($video['status'] === 'failed') {
            // The reason is written for administrators, who see it in the log of the task.
            mtrace('local_aivideo: the video worker reports: ' . $video['error']);
            throw new permanent_exception('error:videofailed', 'local_aivideo');
        }
        if ($video['status'] === 'gone') {
            if ($state['lost'] >= self::MAX_LOST) {
                throw new permanent_exception('error:videolost', 'local_aivideo');
            }
            $state['lost']++;
            return new step(jobs::SUBMITTING, 50, ['contextbundle' => self::encode($state), 'externaljobid' => null]);
        }
        $timeout = api::get_capabilities()['media']['video']['timeout'];
        if ($video['status'] === 'queued') {
            // The time begins when the worker does. The number of questions limits how long a job stands in line.
            $state['since'] = jobs::now();
            return new step(jobs::POLLING, 50, ['contextbundle' => self::encode($state)], MINSECS);
        }
        if (jobs::now() - $state['since'] > $timeout) {
            throw new permanent_exception('error:toolong', 'local_aivideo');
        }
        // Often enough for people who wait, and seldom enough that the questions last as long as the worker may take.
        $delay = max(15, (int)ceil(2 * $timeout / engine::MAX_POLLS));
        return new step(jobs::POLLING, 50 + intdiv(45 * $video['progress'], 100), [], $delay);
    }

    /**
     * Fetch the video and store it with its captions. They name no person, because they belong to the course.
     *
     * @param \stdClass $job Claimed job.
     * @return step
     */
    public static function store(\stdClass $job): step {
        $videoid = (string)$job->externaljobid;
        $path = api::fetch_video($videoid);
        if (!engine::owns($job)) {
            // Somebody cancelled the job or deleted the course meanwhile. The engine throws the outcome away.
            return new step(jobs::READY, 100);
        }
        $fs = get_file_storage();
        $fs->delete_area_files($job->contextid, 'local_aivideo', self::AREA, $job->id);
        $fs->create_file_from_pathname(['contextid' => $job->contextid, 'component' => 'local_aivideo',
            'filearea' => self::AREA, 'itemid' => $job->id, 'filepath' => '/', 'filename' => self::FILENAME], $path);
        $storyboard = storyboard::get($job);
        $sound = self::state($job)['sound'];
        captions::save_file($job, self::segments($storyboard['scenes'], $sound));
        $storyboard['length'] = array_sum(array_map(static fn(array $scene): float =>
            self::duration($scene, $sound), $storyboard['scenes']));
        jobs::drop_source($job);
        clips::tidy($job, $storyboard['scenes']);
        // Later, so that this step can be repeated when it is interrupted now.
        forget_video::queue($videoid, HOURSECS);
        return new step(jobs::READY, 100, ['contextbundle' => null, 'externaljobid' => null,
            'storyboardjson' => storyboard::encode($storyboard)]);
    }

    /**
     * Address of a finished video.
     *
     * @param \stdClass $job Job.
     * @param bool $download Whether to save the file instead of showing it.
     * @return \moodle_url
     */
    public static function url(\stdClass $job, bool $download = false): \moodle_url {
        return \moodle_url::make_pluginfile_url(
            $job->contextid,
            'local_aivideo',
            self::AREA,
            $job->id,
            '/',
            self::FILENAME,
            $download
        );
    }

    /**
     * Sentences with their times in the video.
     *
     * @param array[] $scenes Scenes.
     * @param float[] $sound Lengths of the narrations by scene.
     * @return array[] List of start, end and text.
     */
    public static function segments(array $scenes, array $sound): array {
        $segments = [];
        $start = 0.0;
        foreach ($scenes as $scene) {
            // A sentence ends with a space, but signs of languages without spaces end it alone.
            $ends = '/(?<=[.!?\x{2026}])\s+|(?<=[\x{3002}\x{FF01}\x{FF1F}])/u';
            $sentences = preg_split($ends, $scene['narration'], -1, PREG_SPLIT_NO_EMPTY);
            $total = array_sum(array_map('core_text::strlen', $sentences));
            $from = $start + self::LEAD;
            foreach (isset($sound[$scene['id']]) ? $sentences : [] as $sentence) {
                $to = $from + $sound[$scene['id']] * \core_text::strlen($sentence) / $total;
                $segments[] = ['start' => round($from, 3), 'end' => round($to, 3), 'text' => $sentence];
                $from = $to;
            }
            $start += self::duration($scene, $sound);
        }
        return $segments;
    }

    /**
     * How long a scene is seen.
     *
     * @param array $scene Scene.
     * @param float[] $sound Lengths of the narrations by scene.
     * @return float Seconds.
     */
    private static function duration(array $scene, array $sound): float {
        $seconds = isset($sound[$scene['id']]) ? self::LEAD + $sound[$scene['id']] + self::REST : $scene['duration_sec'];
        return ceil($seconds * self::FRAMES - 0.001) / self::FRAMES;
    }

    /**
     * Have the narration of a scene read aloud.
     *
     * @param \stdClass $job Job.
     * @param array $scene Scene.
     * @return float Length in seconds.
     */
    private static function speak(\stdClass $job, array $scene): float {
        $result = api::speak($scene['narration'], ['component' => 'local_aivideo', 'userid' => $job->userid,
            'context' => \context::instance_by_id($job->contextid), 'language' => (string)$job->language]);
        // Speaking takes a while: somebody may have cancelled the job or deleted the course meanwhile.
        if (engine::owns($job)) {
            $fs = get_file_storage();
            $record = self::sound_record($job, $scene['id']);
            $old = $fs->get_file(...array_values($record));
            if ($old) {
                $old->delete();
            }
            $fs->create_file_from_string($record, $result['audio']);
        }
        return $result['duration'];
    }

    /**
     * Where the sound of a scene is stored.
     *
     * @param \stdClass $job Job.
     * @param int $sceneid Scene.
     * @return array File record.
     */
    private static function sound_record(\stdClass $job, int $sceneid): array {
        return ['contextid' => $job->contextid, 'component' => 'local_aivideo', 'filearea' => jobs::SOURCEAREA,
            'itemid' => $job->id, 'filepath' => '/', 'filename' => "$sceneid.mp3"];
    }

    /**
     * Give everything to the video worker.
     *
     * @param \stdClass $job Job.
     * @param array $storyboard Storyboard with drawings.
     * @param array $state State.
     * @return step
     */
    private static function hand_in(\stdClass $job, array $storyboard, array $state): step {
        $images = video_projects::images($job);
        $language = strtolower(preg_split('/[_-]/', (string)$job->language)[0]);
        $label = get_string_manager()->get_string('make:cliplabel', 'local_aivideo', null, $language ?: null);
        $files = [];
        $scenes = [];
        foreach ($storyboard['scenes'] as $i => $scene) {
            $sound = isset($state['sound'][$scene['id']])
                ? get_file_storage()->get_file(...array_values(self::sound_record($job, $scene['id']))) : null;
            $image = $scene['scene_type'] === storyboard::IMAGE ? $images[$scene['asset_refs'][0] ?? ''] ?? null : null;
            $clip = $scene['scene_type'] === storyboard::CLIP ? clips::get($job, $scene) : null;
            $new = array_filter(["sound$i" => $sound ?: null, "image$i" => $image, "clip$i" => $clip]);
            $files += $new;
            $isdrawing = $scene['scene_type'] === storyboard::DIAGRAM;
            $scenes[] = [
                'type' => $scene['scene_type'] === storyboard::IMAGE && !$image ? storyboard::SLIDE : $scene['scene_type'],
                'title' => $scene['title'],
                'points' => $scene['points'],
                'drawing' => $isdrawing ? $scene['drawing'] : null,
                'image' => $image ? "image$i" : null,
                'clip' => $clip ? "clip$i" : null,
                'label' => $clip ? $label : '',
                'sound' => $sound ? "sound$i" : null,
                'lead' => self::LEAD,
                'duration' => self::duration($scene, $state['sound']),
            ];
        }
        $video = api::render_video([
            'version' => 1,
            'title' => $storyboard['title'],
            'language' => $language,
            'direction' => in_array($language, self::RIGHT_TO_LEFT, true) ? 'rtl' : 'ltr',
            'scenes' => $scenes,
        ], $files, ['component' => 'local_aivideo', 'userid' => $job->userid,
            'context' => \context::instance_by_id($job->contextid)]);
        if (!engine::owns($job)) {
            forget_video::queue($video['id']);
        }
        $state['since'] = jobs::now();
        return new step(jobs::POLLING, 50, ['externaljobid' => $video['id'], 'contextbundle' => self::encode($state)]);
    }

    /**
     * Whether a scene has the drawing that belongs to its texts. A video that is made again keeps the drawings that still fit.
     *
     * @param array $scene Scene.
     * @param \stdClass $job Job.
     * @return bool
     */
    private static function is_drawn(array $scene, \stdClass $job): bool {
        return isset($scene['drawing']) && ($scene['drawingof'] ?? '') === self::drawing_key($scene, $job);
    }

    /**
     * What a drawing depends on.
     *
     * @param array $scene Scene.
     * @param \stdClass $job Job.
     * @return string
     */
    private static function drawing_key(array $scene, \stdClass $job): string {
        return sha1(json_encode([$scene['title'], $scene['visual_prompt'], $scene['narration'], $job->language]));
    }

    /**
     * What is known so far.
     *
     * @param \stdClass $job Job.
     * @return array
     */
    private static function state(\stdClass $job): array {
        return (array)json_decode((string)$job->contextbundle, true) + ['sound' => [], 'since' => jobs::now(), 'lost' => 0];
    }

    /**
     * The state, to store it with the job.
     *
     * @param array $state State.
     * @return string
     */
    private static function encode(array $state): string {
        return json_encode($state, JSON_THROW_ON_ERROR);
    }
}
