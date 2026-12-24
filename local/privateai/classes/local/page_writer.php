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
 * Drafts the text of a page from the material of a teacher.
 *
 * The course builder makes outlines. This fills them, one page at a time, and only from what the teacher gives. The teacher
 * edits the draft in the editor of the page before anything is saved.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_writer {
    /** @var string Task of the engine. */
    public const TASK = 'write_page';

    /** @var int Characters of material used for a page. */
    public const MAX_TEXT = 30000;

    /** @var int Characters of a passage. */
    private const PASSAGE = 6000;

    /** @var int Most points of a page. */
    private const POINTS = 20;

    /** @var int A page with fewer characters is still an outline. */
    private const SHORT = 800;

    /**
     * Whether a user can write pages of a course or a page.
     *
     * @param \context $context Course or page.
     * @param int|null $userid User, null for the current one.
     * @return bool
     */
    public static function is_available(\context $context, ?int $userid = null): bool {
        $course = $context->get_course_context(false);
        return $course && course_plan::is_available($course, $userid)
            && context_settings::is_available($context, 'teachertools')
            && has_capability('moodle/course:manageactivities', $context, $userid);
    }

    /**
     * Address of the page that fills outlines.
     *
     * @param int $courseid Course.
     * @param int $cmid Page, 0 for the list.
     * @return \moodle_url
     */
    public static function url(int $courseid, int $cmid = 0): \moodle_url {
        return new \moodle_url('/local/privateai/fill.php', $cmid ? ['id' => $cmid] : ['courseid' => $courseid]);
    }

    /**
     * Pages with little text, and assignments without a rubric or marking guide, in the order of the course.
     *
     * @param \stdClass $course Course.
     * @return array[] Lists "pages" and "assignments" of name and url.
     */
    public static function outlines(\stdClass $course): array {
        global $DB;
        $found = ['pages' => [], 'assignments' => []];
        $modinfo = get_fast_modinfo($course);
        $texts = $DB->get_records_menu('page', ['course' => $course->id], '', 'id, content');
        $hasdrafts = \core_component::get_component_directory('assignfeedback_privateai') !== null;
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->uservisible || $cm->deletioninprogress) {
                continue;
            }
            if ($cm->modname === 'page' && self::is_available($cm->context)) {
                if (\core_text::strlen(trim(strip_tags($texts[$cm->instance] ?? ''))) < self::SHORT) {
                    $found['pages'][] = ['name' => $cm->get_formatted_name(), 'url' => self::url(0, (int)$cm->id)->out(false)];
                }
            }
            if ($cm->modname === 'assign' && $hasdrafts && self::lacks_form($cm->context)) {
                $url = new \moodle_url('/mod/assign/feedback/privateai/gradingform.php', ['id' => $cm->id, 'method' => 'rubric']);
                $found['assignments'][] = ['name' => $cm->get_formatted_name(), 'url' => $url->out(false)];
            }
        }
        return $found;
    }

    /**
     * Whether an assignment has no rubric yet and the current user can have one drafted.
     *
     * @param \context_module $context Assignment.
     * @return bool
     */
    private static function lacks_form(\context_module $context): bool {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        if (!has_all_capabilities(['moodle/grade:managegradingforms', 'assignfeedback/privateai:draft'], $context)) {
            return false;
        }
        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        return $manager->get_active_method() === null && isset($manager->get_available_methods(false)['rubric'])
            && !$manager->get_controller('rubric')->is_form_defined();
    }

    /**
     * The points an outline lists.
     *
     * @param string $html Text of the page.
     * @return string[]
     */
    public static function points(string $html): array {
        preg_match_all('~<li[^>]*>(.*?)</li>~is', $html, $found);
        return self::clean_points(array_map(
            static fn(string $item): string => html_entity_decode(strip_tags($item), ENT_QUOTES | ENT_HTML5),
            $found[1]
        ));
    }

    /**
     * Points without empty ones.
     *
     * @param string[] $points Points.
     * @return string[]
     */
    private static function clean_points(array $points): array {
        $points = array_filter(array_map(static fn(string $point): string
            => \core_text::substr(trim(preg_replace('/\s+/u', ' ', $point) ?? ''), 0, 300), $points));
        return array_slice(array_values($points), 0, self::POINTS);
    }

    /**
     * Have a text drafted.
     *
     * @param \cm_info $cm Page.
     * @param string $points Points, one per line.
     * @param string $text Material that was typed or pasted.
     * @param \stored_file[] $files Material in files.
     * @param int $userid Teacher.
     * @return array Keys html, parts (begin, sources, unsupported, copied), missing (points), unread (file names) and cut.
     */
    public static function draft(\cm_info $cm, string $points, string $text, array $files, int $userid): array {
        $points = self::clean_points(preg_split('/\R/u', $points) ?: []);
        [$passages, $unread, $cut] = self::passages($text, $files);
        if (!$passages) {
            throw new \moodle_exception($unread ? 'fill:unreadable' : 'fill:nomaterial', 'local_privateai');
        }
        $result = api::run_task(self::TASK, [
            'title' => $cm->get_formatted_name(['escape' => false]),
            'points' => $points,
            'passages' => $passages,
        ], ['component' => 'local_privateai', 'userid' => $userid, 'context' => $cm->context]);
        $html = '';
        $parts = [];
        foreach (is_array($result['parts'] ?? null) ? $result['parts'] : [] as $entry) {
            $written = trim((string)($entry['text'] ?? ''));
            if ($written === '') {
                continue;
            }
            $heading = trim((string)($entry['heading'] ?? ''));
            $html .= $heading === '' ? '' : \html_writer::tag('h3', s($heading));
            $html .= \html_writer::tag('p', nl2br(s($written)));
            $parts[] = [
                'begin' => shorten_text($written, 80),
                'sources' => array_map(static fn(array $source): array => [
                    'name' => $passages[(int)($source['source'] ?? 0) - 1]['name'] ?? '',
                    'text' => (string)($source['text'] ?? ''),
                ], array_filter((array)($entry['evidence'] ?? []), 'is_array')),
                'unsupported' => implode(', ', array_filter((array)($entry['unsupported'] ?? []), 'is_string')),
                'copied' => !empty($entry['copied']),
            ];
        }
        if (!$parts) {
            throw new \moodle_exception('error:structured', 'local_privateai');
        }
        $missing = array_filter(array_map(
            static fn(mixed $n): string => $points[(int)$n - 1] ?? '',
            (array)($result['missing'] ?? [])
        ));
        return ['html' => $html, 'parts' => $parts, 'missing' => array_values($missing), 'unread' => $unread,
            'cut' => $cut];
    }

    /**
     * Cut material into passages.
     *
     * @param string $text Material that was typed or pasted.
     * @param \stored_file[] $files Material in files.
     * @return array Passages (name, text), names of files without a text, and whether something was left out.
     */
    private static function passages(string $text, array $files): array {
        $texts = [[get_string('fill:pasted', 'local_privateai'), trim($text)]];
        $unread = [];
        foreach ($files as $file) {
            $content = trim((string)material::of_file($file));
            $texts[] = [$file->get_filename(), $content];
            if ($content === '') {
                $unread[] = $file->get_filename();
            }
        }
        $passages = [];
        $room = self::MAX_TEXT;
        $cut = false;
        foreach ($texts as [$name, $content]) {
            while ($content !== '') {
                if ($room < 200) {
                    $cut = true;
                    break;
                }
                $part = \core_text::substr($content, 0, min(self::PASSAGE, $room));
                if ($part !== $content && ($end = \core_text::strrpos($part, "\n") ?: \core_text::strrpos($part, '. '))) {
                    $part = \core_text::substr($part, 0, $end + 1);
                }
                $length = \core_text::strlen($part);
                $passages[] = ['name' => $name, 'text' => $part];
                $content = trim(\core_text::substr($content, $length));
                $room -= $length;
                if (count($passages) >= 12) {
                    $room = 0;
                }
            }
        }
        return [$passages, $unread, $cut];
    }

    /**
     * Save the text of a page, as the settings of the page do.
     *
     * @param \cm_info $cm Page.
     * @param string $html New text, with the files of a draft area.
     * @param int $draftid Draft area.
     * @param string $before Fingerprint of the text the teacher started from.
     */
    public static function save(\cm_info $cm, string $html, int $draftid, string $before): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/page/locallib.php');
        $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
        if (self::fingerprint($page) !== $before) {
            throw new \moodle_exception('fill:changed', 'local_privateai');
        }
        $options = page_get_editor_options($cm->context);
        $html = file_save_draft_area_files($draftid, $cm->context->id, 'mod_page', 'content', 0, $options, $html);
        $DB->update_record('page', (object)['id' => $page->id, 'content' => $html, 'contentformat' => FORMAT_HTML,
            'revision' => $page->revision + 1, 'timemodified' => time()]);
        \core\event\course_module_updated::create_from_cm($cm->get_course_module_record(true), $cm->context)->trigger();
        rebuild_course_cache((int)$cm->course, true);
    }

    /**
     * Notices when a page was changed in the meantime.
     *
     * @param \stdClass $page Record of the page.
     * @return string
     */
    public static function fingerprint(\stdClass $page): string {
        return sha1($page->revision . ' ' . $page->content);
    }
}
