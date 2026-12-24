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

namespace tool_privateai_checkup\local;

/**
 * Reads what the checks need to know about a course: activities, their dates and the texts teachers wrote.
 *
 * What participants wrote is never read.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_scan {
    /** @var array<string, array{0: string, 1: string}> Fields with the first and the last date, by module. */
    public const DATES = [
        'assign' => ['allowsubmissionsfromdate', 'duedate'],
        'bigbluebuttonbn' => ['openingtime', 'closingtime'],
        'choice' => ['timeopen', 'timeclose'],
        'data' => ['timeavailablefrom', 'timeavailableto'],
        'feedback' => ['timeopen', 'timeclose'],
        'forum' => ['', 'duedate'],
        'lesson' => ['available', 'deadline'],
        'quiz' => ['timeopen', 'timeclose'],
        'scorm' => ['timeopen', 'timeclose'],
        'workshop' => ['submissionstart', 'submissionend'],
    ];

    /** @var \course_modinfo Activities and sections, whoever may see them. */
    public readonly \course_modinfo $modinfo;

    /** @var array<string, \stdClass[]> Rows of the modules by name of the module. */
    private array $instances = [];

    /** @var array[]|null Texts. */
    private ?array $texts = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course Course.
     */
    public function __construct(
        /** @var \stdClass Course. */
        public readonly \stdClass $course
    ) {
        $this->modinfo = get_fast_modinfo($course, -1);
    }

    /**
     * Activities that are not being deleted.
     *
     * @return \cm_info[]
     */
    public function activities(): array {
        return array_filter($this->modinfo->get_cms(), static fn(\cm_info $cm): bool => !$cm->deletioninprogress);
    }

    /**
     * The row of an activity in the table of its module.
     *
     * @param \cm_info $cm Activity.
     * @return \stdClass|null
     */
    public function instance(\cm_info $cm): ?\stdClass {
        global $DB;
        $this->instances[$cm->modname] ??= $DB->get_records($cm->modname, ['course' => $this->course->id]);
        return $this->instances[$cm->modname][$cm->instance] ?? null;
    }

    /**
     * When an activity opens and closes.
     *
     * @param \cm_info $cm Activity.
     * @return int[] First and last date, 0 when there is none.
     */
    public function dates(\cm_info $cm): array {
        $instance = $this->instance($cm);
        return array_map(
            static fn(string $field): int => $field === '' ? 0 : (int)($instance->$field ?? 0),
            self::DATES[$cm->modname] ?? ['', '']
        );
    }

    /**
     * The texts teachers wrote, as they are stored.
     *
     * @return array[] List of html, cmid, sectionid, part (title of a chapter or page), fix (where the text can be changed) and
     *                 files (context, component, file area and item of the files in the text) and store (table, field and id).
     */
    public function texts(): array {
        return $this->texts ??= array_values(array_filter(
            array_merge($this->course_texts(), ...array_map($this->activity_texts(...), array_values($this->activities()))),
            static fn(array $text): bool => trim((string)$text['html']) !== ''
        ));
    }

    /**
     * Texts of the course and its sections.
     *
     * @return array[]
     */
    private function course_texts(): array {
        $contextid = \context_course::instance($this->course->id)->id;
        $texts = [['html' => $this->course->summary ?? '', 'cmid' => 0, 'sectionid' => 0, 'part' => '',
            'fix' => '/course/edit.php?id=' . $this->course->id, 'files' => [$contextid, 'course', 'summary', 0],
            'store' => ['table' => 'course', 'field' => 'summary', 'id' => (int)$this->course->id]]];
        foreach ($this->modinfo->get_section_info_all() as $section) {
            $id = (int)$section->id;
            $texts[] = ['html' => $section->summary, 'cmid' => 0, 'sectionid' => $id, 'part' => '',
                'fix' => '/course/editsection.php?id=' . $id, 'files' => [$contextid, 'course', 'section', $id],
                'store' => ['table' => 'course_sections', 'field' => 'summary', 'id' => $id]];
        }
        return $texts;
    }

    /**
     * Texts of an activity.
     *
     * @param \cm_info $cm Activity.
     * @return array[]
     */
    private function activity_texts(\cm_info $cm): array {
        global $DB;
        $instance = $this->instance($cm);
        if (!$instance) {
            return [];
        }
        $contextid = $cm->context->id;
        $text = static fn(
            ?string $html,
            string $area,
            string $field,
            int $item = 0,
            string $part = '',
            string $fix = '',
            string $table = ''
        ): array => [
            'html' => $html ?? '',
            'cmid' => (int)$cm->id,
            'sectionid' => 0,
            'part' => $part,
            'fix' => $fix ?: '/course/modedit.php?update=' . $cm->id,
            'files' => [$contextid, 'mod_' . $cm->modname, $area, $item],
            'store' => ['table' => $table ?: $cm->modname, 'field' => $field, 'id' => $item ?: (int)$cm->instance],
        ];
        $texts = [$text($instance->intro ?? '', 'intro', 'intro')];
        if ($cm->modname === 'page') {
            $texts[] = $text($instance->content, 'content', 'content');
        }
        if ($cm->modname === 'assign') {
            $texts[] = $text($instance->activity ?? '', 'activityattachment', 'activity');
        }
        if ($cm->modname === 'book') {
            foreach ($DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum') as $chapter) {
                $fix = "/mod/book/edit.php?cmid={$cm->id}&id={$chapter->id}";
                $id = (int)$chapter->id;
                $texts[] = $text($chapter->content, 'chapter', 'content', $id, $chapter->title, $fix, 'book_chapters');
            }
        }
        if ($cm->modname === 'lesson') {
            foreach ($DB->get_records('lesson_pages', ['lessonid' => $cm->instance], 'id') as $page) {
                $fix = "/mod/lesson/editpage.php?id={$cm->id}&pageid={$page->id}&edit=1";
                $id = (int)$page->id;
                $texts[] = $text($page->contents, 'page_contents', 'contents', $id, $page->title, $fix, 'lesson_pages');
            }
        }
        return $texts;
    }
}
