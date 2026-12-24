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

use local_privateai\api;

/**
 * Has the Private AI Engine plan the parts of a video. The engine says what to ask the model and checks the answers.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class planner {
    /** @var string Task of the engine that shows whether it can plan videos. */
    public const TASK = 'plan_video';

    /** @var string Task of the engine for the drawings of a video. */
    public const DRAWING = 'plan_drawing';

    /** @var int Characters of what an outline says about a scene. */
    private const MAX_GOAL = 300;

    /** @var int Characters of the description of a clip. */
    private const MAX_FILM = 1200;

    /** @var int Characters of the description of a picture. */
    private const MAX_PICTURE = 4000;

    /**
     * Constructor.
     *
     * @param \stdClass $job Job.
     * @param string[] $images Names of the pictures the teacher added.
     */
    public function __construct(
        /** @var \stdClass Job. */
        private readonly \stdClass $job,
        /** @var string[] Names of pictures. */
        private readonly array $images = [],
    ) {
    }

    /**
     * Notes about a part of the material that is too long to be read as a whole.
     *
     * @param string $label Where it comes from.
     * @param string $text Text.
     * @param int $length Characters the notes should have at most.
     * @return string Empty when nothing in it is useful.
     */
    public function notes(string $label, string $text, int $length): string {
        if (trim($text) === '') {
            return '';
        }
        $answer = $this->run('take_notes', $this->video() + ['label' => $label, 'text' => $text, 'length' => $length]);
        return self::text($answer, 'text', $length);
    }

    /**
     * Title of the video and an outline of its scenes.
     *
     * @param array[] $material List of label and text.
     * @return array Keys title and scenes (title, goal, scene_type, asset_refs).
     */
    public function outline(array $material): array {
        $answer = $this->run(self::TASK, $this->video() + ['kind' => $this->job->videotype ?: 'auto', 'clips' => clips::MAX,
            'images' => $this->images, 'material' => $material], 'error:noplan');
        $scenes = [];
        foreach (self::list($answer, 'scenes') as $scene) {
            $title = self::text($scene, 'title', storyboard::MAX_TITLE);
            if ($title !== '') {
                $scenes[] = ['title' => $title, 'goal' => self::text($scene, 'goal', self::MAX_GOAL)] + self::kind($scene);
            }
        }
        if (!$scenes) {
            throw new \moodle_exception('error:noplan', 'local_aivideo');
        }
        return ['title' => self::text($answer, 'title', storyboard::MAX_TITLE),
            'scenes' => array_slice($scenes, 0, storyboard::MAX_SCENES)];
    }

    /**
     * Write the next scenes of the outline.
     *
     * @param array[] $material List of label and text.
     * @param array[] $outline Scenes of the outline.
     * @param array[] $written Scenes written before.
     * @param int $count How many to write.
     * @return array[] Clean scenes, at least one.
     */
    public function scenes(array $material, array $outline, array $written, int $count): array {
        $from = count($written);
        $answer = $this->run('write_scenes', $this->video() + [
            'material' => $material,
            'outline' => array_map(static fn(array $scene): array => ['title' => $scene['title'], 'goal' => $scene['goal'],
                'type' => $scene['scene_type'], 'image' => $scene['asset_refs'][0] ?? ''], $outline),
            'written' => $from,
            'before' => $written ? end($written)['narration'] : '',
            'count' => $count,
        ], 'error:noplan');
        $scenes = [];
        foreach (array_slice(self::list($answer, 'scenes'), 0, min($count, count($outline) - $from)) as $i => $scene) {
            $scene = self::kind($scene) + ['visual_prompt' => $scene['visual'] ?? ''] + $scene;
            $scenes[] = storyboard::clean($scene, $from + $i + 1, $this->images);
        }
        return $scenes ?: throw new \moodle_exception('error:noplan', 'local_aivideo');
    }

    /**
     * Choose a drawing for a scene and fill in its words and numbers.
     *
     * @param array $scene Scene.
     * @return array Drawing as the video worker takes it. The worker checks it again and draws it with its own code.
     */
    public function drawing(array $scene): array {
        $answer = $this->run(self::DRAWING, $this->video() + ['scene' => self::scene($scene)], 'error:nodrawing', $scene['title']);
        $drawing = $answer['drawing'] ?? null;
        return is_array($drawing) && is_string($drawing['kind'] ?? null) ? $drawing
            : throw new \moodle_exception('error:nodrawing', 'local_aivideo', '', $scene['title']);
    }

    /**
     * Describe the clip for a scene to a video model.
     *
     * @param array $scene Scene.
     * @return string
     */
    public function film(array $scene): string {
        $answer = $this->run('describe_clip', ['scene' => self::scene($scene)], 'error:clipfailed', $scene['title']);
        $text = self::text($answer, 'text', self::MAX_FILM);
        return $text !== '' ? $text : throw new \moodle_exception('error:clipfailed', 'local_aivideo', '', $scene['title']);
    }

    /**
     * What a picture shows. The picture goes to the model of the site and not to the engine.
     *
     * @param \stored_file $image Picture.
     * @return string
     */
    public function picture(\stored_file $image): string {
        $text = $this->run('describe_picture', [], '', '', [$image])['text'] ?? '';
        return is_string($text) ? \core_text::substr(trim($text), 0, self::MAX_PICTURE) : '';
    }

    /**
     * Have the engine do a task.
     *
     * @param string $task Name of the task.
     * @param array $input Input.
     * @param string $error What to say when the model gives no usable answer.
     * @param string $about Name of the scene for this message.
     * @param \stored_file[] $images Pictures to look at.
     * @return array Result.
     */
    private function run(string $task, array $input, string $error = '', string $about = '', array $images = []): array {
        try {
            return api::run_task($task, $input, ['component' => 'local_aivideo', 'userid' => $this->job->userid,
                'context' => \context::instance_by_id($this->job->contextid), 'images' => $images]);
        } catch (\moodle_exception $e) {
            throw $error !== '' && $e->errorcode === 'error:structured'
                ? new \moodle_exception($error, 'local_aivideo', '', $about) : $e;
        }
    }

    /**
     * What the teacher wants.
     *
     * @return array
     */
    private function video(): array {
        $options = $this->job->optionsjson + ['audience' => '', 'minutes' => 3, 'style' => '', 'named' => false];
        $languages = get_string_manager()->get_list_of_languages('en');
        return [
            'request' => (string)$this->job->teacherprompt,
            'title' => $options['named'] ? $this->job->title : '',
            'audience' => $options['audience'],
            'minutes' => (int)$options['minutes'],
            'style' => $options['style'],
            'language' => (string)($languages[(string)$this->job->language] ?? ''),
        ];
    }

    /**
     * What the engine needs to know about a scene.
     *
     * @param array $scene Scene.
     * @return array
     */
    private static function scene(array $scene): array {
        return ['title' => $scene['title'], 'narration' => $scene['narration'], 'visual' => $scene['visual_prompt']];
    }

    /**
     * Kind and picture of a scene of the engine, as a storyboard names them.
     *
     * @param array $scene Scene of the engine.
     * @return array Keys scene_type and asset_refs.
     */
    private static function kind(array $scene): array {
        $type = $scene['type'] ?? '';
        $image = is_string($scene['image'] ?? null) ? $scene['image'] : '';
        return ['scene_type' => in_array($type, storyboard::TYPES, true) ? $type : storyboard::SLIDE,
            'asset_refs' => $image === '' ? [] : [$image]];
    }

    /**
     * The objects of a list in a result.
     *
     * @param array $answer Result.
     * @param string $key Key.
     * @return array[]
     */
    private static function list(array $answer, string $key): array {
        return is_array($answer[$key] ?? null) ? array_values(array_filter($answer[$key], 'is_array')) : [];
    }

    /**
     * A text of a result in one line.
     *
     * @param array $answer Result.
     * @param string $key Key.
     * @param int $length Most characters.
     * @return string
     */
    private static function text(array $answer, string $key, int $length): string {
        return is_string($answer[$key] ?? null) ? chapters::tidy($answer[$key], $length) : '';
    }
}
