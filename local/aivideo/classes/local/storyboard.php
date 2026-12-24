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

use local_aivideo\event\storyboard_updated;

/**
 * The plan of a video: scenes in order, each with what is said and what is seen.
 *
 * It is stored with the job as JSON. Keys: version (rises with every change), title, skipped (material that could not be read)
 * and scenes, and length (seconds) when a video was made. A scene has id, scene_type, title, narration, points, visual_prompt,
 * duration_sec and asset_refs, the names of the pictures it shows. A scene that was drawn also has drawing and drawingof.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class storyboard {
    /** @var string Scene with a heading and short points. */
    public const SLIDE = 'slide';

    /** @var string Scene with a drawing the media worker makes. */
    public const DIAGRAM = 'diagram';

    /** @var string Scene with a picture of the teacher. */
    public const IMAGE = 'image';

    /** @var string Scene with a short silent film. */
    public const CLIP = 'clip';

    /** @var string[] Kinds of scenes. */
    public const TYPES = [self::SLIDE, self::DIAGRAM, self::IMAGE, self::CLIP];

    /** @var int Scenes of one video. */
    public const MAX_SCENES = 40;

    /** @var int Characters of a title. */
    public const MAX_TITLE = 120;

    /** @var int Characters that are said in one scene, about a minute and a half. */
    public const MAX_NARRATION = 1500;

    /** @var int Points on a slide. */
    public const MAX_POINTS = 6;

    /** @var int Characters of a point. */
    public const MAX_POINT = 200;

    /** @var int Characters of the description of a drawing or clip. */
    public const MAX_VISUAL = 1000;

    /** @var float Words a calm voice says in a second. */
    private const WORDS_PER_SECOND = 2.4;

    /** @var float Characters a calm voice says in a second, in languages that write no spaces. */
    private const SIGNS_PER_SECOND = 4.5;

    /** @var int Shortest scene in seconds. */
    private const MIN_SECONDS = 4;

    /**
     * The storyboard of a job.
     *
     * @param \stdClass $job Job.
     * @return array Keys version, title, skipped and scenes.
     */
    public static function get(\stdClass $job): array {
        $stored = json_decode((string)$job->storyboardjson, true);
        return (is_array($stored) ? $stored : []) + ['version' => 0, 'title' => $job->title, 'skipped' => [], 'scenes' => []];
    }

    /**
     * Whether a job has a finished storyboard. While it is written, the plan has no version.
     *
     * @param \stdClass $job Job.
     * @return bool
     */
    public static function is_complete(\stdClass $job): bool {
        return $job->jobkind === 'create' && self::get($job)['version'] > 0;
    }

    /**
     * Write a storyboard down.
     *
     * @param array $storyboard Storyboard.
     * @return string
     */
    public static function encode(array $storyboard): string {
        return json_encode($storyboard, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Bring a scene into shape, whether a model or a person wrote it.
     *
     * @param array $scene Scene.
     * @param int $id Id of the scene in its storyboard.
     * @param string[] $images Names of the pictures the teacher added.
     * @return array
     */
    public static function clean(array $scene, int $id, array $images): array {
        $text = static fn(string $key, int $length): string =>
            is_string($scene[$key] ?? null) ? chapters::tidy($scene[$key], $length) : '';
        $list = static fn(string $key): array => is_array($scene[$key] ?? null) ? array_filter($scene[$key], 'is_string') : [];
        $points = array_map(static fn(string $point): string =>
            chapters::tidy(preg_replace('/^\s*[-*\x{2022}]\s+/u', '', $point) ?? $point, self::MAX_POINT), $list('points'));
        $type = in_array($scene['scene_type'] ?? '', self::TYPES, true) ? $scene['scene_type'] : self::SLIDE;
        $assets = $type === self::IMAGE ? array_slice(array_values(array_intersect($list('asset_refs'), $images)), 0, 1) : [];
        $narration = $text('narration', self::MAX_NARRATION);
        return [
            'id' => $id,
            'scene_type' => $type === self::IMAGE && !$assets ? self::SLIDE : $type,
            'title' => $text('title', self::MAX_TITLE),
            'narration' => $narration,
            'points' => array_slice(array_values(array_filter($points, 'strlen')), 0, self::MAX_POINTS),
            'visual_prompt' => $text('visual_prompt', self::MAX_VISUAL),
            'duration_sec' => self::seconds($narration),
            'asset_refs' => $assets,
        ];
    }

    /**
     * How long it takes to say a text.
     *
     * @param string $narration Text.
     * @return int Seconds.
     */
    public static function seconds(string $narration): int {
        $signs = '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]/u';
        $count = (int)preg_match_all($signs, $narration);
        $words = (int)preg_match_all('/[\p{L}\p{N}]+/u', preg_replace($signs, ' ', $narration) ?? '');
        return max(self::MIN_SECONDS, (int)ceil($words / self::WORDS_PER_SECOND + $count / self::SIGNS_PER_SECOND));
    }

    /**
     * Length of the whole video.
     *
     * @param array[] $scenes Scenes.
     * @return int Seconds.
     */
    public static function total(array $scenes): int {
        return (int)array_sum(array_column($scenes, 'duration_sec'));
    }

    /**
     * Store what a teacher changed. The caller has checked that they may control the job.
     *
     * @param int $jobid Job id.
     * @param int $version Version the changes are based on.
     * @param string $title Title of the video.
     * @param array[] $scenes All scenes in their new order. New ones have the id 0.
     * @return array The storyboard as it is stored now.
     * @throws \moodle_exception When the storyboard was changed somewhere else, or no plan is waiting.
     */
    public static function save(int $jobid, int $version, string $title, array $scenes): array {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo')->get_lock('storyboard' . $jobid, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $job = jobs::get($jobid);
            if (!$job || $job->status !== jobs::REVIEW) {
                throw new \moodle_exception('error:nostoryboard', 'local_aivideo');
            }
            $storyboard = self::get($job);
            if ($storyboard['version'] !== $version) {
                throw new \moodle_exception('error:storyboardchanged', 'local_aivideo');
            }
            if (!$scenes || count($scenes) > self::MAX_SCENES) {
                throw new \moodle_exception('error:scenes', 'local_aivideo', '', self::MAX_SCENES);
            }
            $title = chapters::tidy($title, self::MAX_TITLE);
            $storyboard['title'] = $title === '' ? $storyboard['title'] : $title;
            $storyboard['scenes'] = self::numbered($scenes, $storyboard['scenes'], array_keys(video_projects::images($job)));
            $storyboard['version']++;
            // The status is part of the condition, because the plan can be thrown away at the same moment.
            $DB->execute('UPDATE {' . jobs::TABLE . '}
                             SET title = :title, storyboardjson = :storyboard, timemodified = :now
                           WHERE id = :id AND status = :status', ['title' => $storyboard['title'],
                'storyboard' => self::encode($storyboard), 'now' => jobs::now(), 'id' => $jobid, 'status' => jobs::REVIEW]);
        } finally {
            $lock->release();
        }
        storyboard_updated::create_from_job($job, jobs::actor())->trigger();
        return $storyboard;
    }

    /**
     * Clean scenes and give new ones an id that was never used.
     *
     * @param array[] $scenes New scenes.
     * @param array[] $before Scenes that are stored.
     * @param string[] $images Names of the pictures.
     * @return array[]
     */
    private static function numbered(array $scenes, array $before, array $images): array {
        $known = array_column($before, 'id');
        $drawings = array_column($before, null, 'id');
        $next = max([0, ...$known]) + 1;
        $clean = [];
        foreach ($scenes as $scene) {
            $id = (int)($scene['id'] ?? 0);
            $isknown = in_array($id, $known, true) && !isset($clean[$id]);
            $id = $isknown ? $id : $next++;
            // The drawing is kept, and made again when the scene does not fit it any more.
            $clean[$id] = self::clean($scene, $id, $images)
                + ($isknown ? array_intersect_key($drawings[$id], ['drawing' => 1, 'drawingof' => 1]) : []);
        }
        return array_values($clean);
    }
}
