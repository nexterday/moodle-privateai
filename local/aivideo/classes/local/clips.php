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
use local_aivideo\task\forget_video;
use local_privateai\api;

/**
 * Film clips for the scenes of a video. ComfyUI makes one after the other.
 *
 * A finished clip is stored under a name that depends on the texts of its scene, so a video that is made again keeps the clips that
 * still fit. While a clip is made, externaljobid of the job holds its id, so that it stops when the job is cancelled, and the
 * state of the production has the key clip with of (name of the file), asked and since (times).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class clips {
    /** @var string File area, never served: the clips are only seen in the finished video. */
    public const AREA = 'clips';

    /** @var int Clips in one video. Each of them takes minutes. */
    public const MAX = 10;

    /** @var int Times a clip that ComfyUI lost is asked for again. */
    private const MAX_LOST = 1;

    /** @var int Longest time a clip stands in line, as long as a job may wait for the night twice. */
    private const MAX_QUEUED = 2 * DAYSECS;

    /** @var int Seconds between two questions how far a clip is. */
    private const DELAY = 30;

    /**
     * Whether this site can make clips.
     *
     * @return bool
     */
    public static function is_possible(): bool {
        return in_array('clip', api::get_capabilities()['features'], true);
    }

    /**
     * What stands in the way of the clips of a storyboard.
     *
     * @param array[] $scenes Scenes.
     * @return string Name of a string, empty when nothing is missing.
     */
    public static function obstacle(array $scenes): string {
        $count = count(self::scenes($scenes));
        return match (true) {
            $count > self::MAX => 'make:toomanyclips',
            $count > 0 && !self::is_possible() => 'make:noclips',
            default => '',
        };
    }

    /**
     * The scenes that show a clip.
     *
     * @param array[] $scenes Scenes.
     * @return array[]
     */
    public static function scenes(array $scenes): array {
        return array_filter($scenes, static fn(array $scene): bool => ($scene['scene_type'] ?? '') === storyboard::CLIP);
    }

    /**
     * The clip of a scene.
     *
     * @param \stdClass $job Job.
     * @param array $scene Scene.
     * @return \stored_file|null Null when it was not made yet, or the scene has changed since.
     */
    public static function get(\stdClass $job, array $scene): ?\stored_file {
        return get_file_storage()->get_file(...array_values(self::record($job, self::name($scene)))) ?: null;
    }

    /**
     * Do the next thing for the clip of a scene: ask for it, ask how far it is, or fetch it.
     *
     * @param \stdClass $job Claimed job.
     * @param array $scene Scene without a clip.
     * @param array $state State of the production.
     * @return array The new state, the id of the clip that is being made (null for none) and the seconds to wait.
     */
    public static function advance(\stdClass $job, array $scene, array $state): array {
        $clip = $state['clip'] ?? null;
        $clipid = (string)$job->externaljobid;
        if ($clipid === '' || ($clip['of'] ?? '') !== self::name($scene)) {
            return self::ask($job, $scene, $state);
        }
        $answer = api::get_video($clipid);
        switch ($answer['status']) {
            case 'done':
                self::store($job, $scene, $clipid);
                return [array_diff_key($state, ['clip' => 1]), null, 0];
            case 'failed':
                // The reason is written for administrators, who see it in the log of the task.
                mtrace('local_aivideo: ComfyUI reports: ' . $answer['error']);
                throw new permanent_exception('error:clipfailed', 'local_aivideo', '', $scene['title']);
            case 'gone':
                $state['cliplost'] = ($state['cliplost'] ?? 0) + 1;
                if ($state['cliplost'] > self::MAX_LOST) {
                    throw new permanent_exception('error:clipfailed', 'local_aivideo', '', $scene['title']);
                }
                return self::ask($job, $scene, $state);
            case 'queued':
                // The time begins when the work does.
                $state['clip']['since'] = jobs::now();
                $istoolong = jobs::now() - $clip['asked'] > self::MAX_QUEUED;
                break;
            default:
                $istoolong = jobs::now() - $clip['since'] > api::get_capabilities()['media']['clip']['timeout'];
        }
        if ($istoolong) {
            throw new permanent_exception('error:cliptoolong', 'local_aivideo', '', $scene['title']);
        }
        return [$state, $clipid, self::DELAY];
    }

    /**
     * Remove clips no scene uses any more.
     *
     * @param \stdClass $job Job.
     * @param array[] $scenes Scenes.
     */
    public static function tidy(\stdClass $job, array $scenes): void {
        $used = array_map(self::name(...), self::scenes($scenes));
        $files = get_file_storage()->get_area_files($job->contextid, 'local_aivideo', self::AREA, $job->id, 'id', false);
        foreach ($files as $file) {
            if (!in_array($file->get_filename(), $used, true)) {
                $file->delete();
            }
        }
    }

    /**
     * Ask for the clip of a scene.
     *
     * @param \stdClass $job Claimed job.
     * @param array $scene Scene.
     * @param array $state State of the production.
     * @return array See advance().
     */
    private static function ask(\stdClass $job, array $scene, array $state): array {
        $prompt = (new planner($job))->film($scene);
        $clip = api::make_clip($prompt, ['component' => 'local_aivideo', 'userid' => $job->userid,
            'context' => \context::instance_by_id($job->contextid)]);
        if (!engine::owns($job)) {
            // Somebody cancelled the job meanwhile, and could not know this clip yet.
            forget_video::queue($clip['id']);
        }
        $state['clip'] = ['of' => self::name($scene), 'asked' => jobs::now(), 'since' => jobs::now()];
        return [$state, $clip['id'], self::DELAY];
    }

    /**
     * Fetch a finished clip.
     *
     * @param \stdClass $job Claimed job.
     * @param array $scene Scene.
     * @param string $clipid Id of the clip.
     */
    private static function store(\stdClass $job, array $scene, string $clipid): void {
        $path = api::fetch_video($clipid);
        if (engine::owns($job)) {
            if (!self::get($job, $scene)) {
                get_file_storage()->create_file_from_pathname(self::record($job, self::name($scene)), $path);
            }
            // Later, so that this step can be repeated when it is interrupted now.
            forget_video::queue($clipid, HOURSECS);
        }
    }

    /**
     * Name of the file for a scene. It changes with everything the clip depends on.
     *
     * @param array $scene Scene.
     * @return string
     */
    private static function name(array $scene): string {
        return sha1(json_encode([$scene['title'], $scene['visual_prompt'], $scene['narration']])) . '.mp4';
    }

    /**
     * Where a clip is stored.
     *
     * @param \stdClass $job Job.
     * @param string $name Name of the file.
     * @return array File record.
     */
    private static function record(\stdClass $job, string $name): array {
        return ['contextid' => $job->contextid, 'component' => 'local_aivideo', 'filearea' => self::AREA,
            'itemid' => $job->id, 'filepath' => '/', 'filename' => $name];
    }
}
