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

namespace local_privateai\local;

use local_privateai\api;

/**
 * Drafts a course plan from a syllabus: first the sections, then the activities of each section. The Private AI Engine knows how.
 *
 * Every step is stored, so a job that was interrupted goes on where it stopped.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_planner {
    /** @var string Task of the engine that names the sections. */
    public const TASK = 'plan_sections';

    /** @var int Characters of a syllabus the engine takes. It says itself when it reads less. */
    private const MAX_TEXT = 500000;

    /** @var string[] What the engine calls the activity types. */
    private const KINDS = ['page' => 'page', 'lesson' => 'lesson', 'assign' => 'assignment', 'quiz' => 'quiz',
        'forum' => 'forum', 'h5pactivity' => 'flashcards'];

    /** @var array Plan so far. */
    private array $data;

    /** @var array Options for the API. */
    private readonly array $options;

    /**
     * Constructor.
     *
     * @param \stdClass $plan Plan.
     * @param \context_course $context Course.
     */
    private function __construct(
        /** @var \stdClass Plan. */
        private readonly \stdClass $plan,
        /** @var \context_course Course. */
        private readonly \context_course $context,
    ) {
        $this->data = $plan->data;
        $this->options = ['component' => 'local_privateai', 'userid' => $plan->userid, 'context' => $context];
    }

    /**
     * Do the job "plan_course".
     *
     * @param \stdClass $job Job.
     * @return array Result with planid, or an empty one when the plan is gone or ready.
     */
    public static function work(\stdClass $job): array {
        $plan = course_plan::find((int)($job->payload['planid'] ?? 0));
        if (!$plan || $plan->userid !== (int)$job->userid || $plan->status !== course_plan::PLANNING) {
            return [];
        }
        $context = \context_course::instance($plan->courseid);
        if (!course_plan::is_available($context, $plan->userid)) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        (new self($plan, $context))->draft();
        return ['planid' => $plan->id];
    }

    /**
     * How far a plan is, in words.
     *
     * @param \stdClass $plan Plan.
     * @return string
     */
    public static function progress(\stdClass $plan): string {
        $sections = $plan->data['sections'] ?? null;
        if (!$sections) {
            return get_string('builder:reading', 'local_privateai');
        }
        $done = count(array_filter($sections, static fn(array $section): bool => isset($section['cards'])));
        return get_string('builder:drafting', 'local_privateai', ['done' => $done, 'all' => count($sections)]);
    }

    /**
     * Take every step that is still missing.
     */
    private function draft(): void {
        if (!isset($this->data['material'])) {
            $this->data = ['material' => $this->material()] + $this->data;
            $this->keep();
        }
        if (empty($this->data['sections'])) {
            $this->data['sections'] = $this->sections();
            $this->keep();
        }
        $types = course_builder::types(get_course($this->plan->courseid), $this->plan->userid);
        foreach (array_keys($this->data['sections']) as $i) {
            if (!isset($this->data['sections'][$i]['cards'])) {
                $this->data['sections'][$i]['cards'] = $this->cards($i, $types);
                $this->keep();
            }
        }
        unset($this->data['material']);
        $this->data['sections'] = course_plan::clean_sections($this->data['sections'], true);
        course_plan::store($this->plan->id, $this->data, course_plan::REVIEW);
    }

    /**
     * Store the plan so far.
     */
    private function keep(): void {
        course_plan::store($this->plan->id, $this->data);
    }

    /**
     * The syllabus, or notes on it when it is long.
     *
     * @return string
     */
    private function material(): string {
        $texts = [$this->plan->syllabus];
        $files = get_file_storage()->get_area_files(
            $this->context->id,
            'local_privateai',
            course_plan::AREA,
            $this->plan->id,
            'filename',
            false
        );
        foreach ($files as $file) {
            $text = trim((string)material::of_file($file));
            if ($text === '') {
                $this->data['unread'][] = $file->get_filename();
            }
            $texts[] = $text;
        }
        $text = trim(implode("\n\n", array_filter($texts)));
        if ($text === '') {
            throw new \moodle_exception('builder:notext', 'local_privateai');
        }
        $text = \core_text::substr($text, 0, self::MAX_TEXT);
        $notes = [];
        do {
            $part = $this->run('read_syllabus', ['text' => $text, 'part' => count($notes) + 1]);
            $notes[] = trim((string)($part['text'] ?? ''));
        } while (count($notes) < min(20, (int)($part['parts'] ?? 1)));
        $this->data['cut'] = !empty($part['cut']);
        return implode("\n\n", $notes);
    }

    /**
     * Have the engine do a part of the work.
     *
     * @param string $task Task.
     * @param array $input Input.
     * @return array
     */
    private function run(string $task, array $input): array {
        return api::run_task($task, $input, $this->options);
    }

    /**
     * What every question about the plan needs.
     *
     * @return array
     */
    private function input(): array {
        return ['syllabus' => $this->data['material'], 'wishes' => trim((string)$this->plan->wishes)];
    }

    /**
     * Draft the sections.
     *
     * @return array[] Sections with title and summary.
     */
    private function sections(): array {
        $found = $this->run(self::TASK, $this->input() + ['most' => course_plan::MAX_SECTIONS]);
        $sections = course_plan::clean_sections($found['sections'] ?? null, true);
        if (!$sections) {
            throw new \moodle_exception('error:structured', 'local_privateai');
        }
        return array_map(static fn(array $section): array => array_diff_key($section, ['cards' => 0]), $sections);
    }

    /**
     * Draft the activities of a section.
     *
     * @param int $i Section.
     * @param string[] $types Activity types.
     * @return array[]
     */
    private function cards(int $i, array $types): array {
        $sections = $this->data['sections'];
        $names = ['title' => 0, 'summary' => 0];
        $room = min(6, intdiv(course_plan::MAX_CARDS, count($sections)));
        $found = $this->run('plan_activities', $this->input() + [
            'sections' => array_map(static fn(array $one): array => array_intersect_key($one, $names), $sections),
            'section' => $i,
            'kinds' => array_values(array_intersect_key(self::KINDS, array_flip($types))),
            'most' => $room,
        ]);
        $cards = [];
        foreach (is_array($found['activities'] ?? null) ? $found['activities'] : [] as $card) {
            $type = is_array($card) ? array_search($card['kind'] ?? '', self::KINDS, true) : false;
            $cards[] = ['type' => in_array($type, $types, true) ? $type : $types[0]] + (array)$card;
        }
        return course_plan::clean_cards($cards, $room, true);
    }
}
