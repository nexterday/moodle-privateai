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

namespace qbank_privateai\local;

use local_privateai\api;

/**
 * The course material questions are written from.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material {
    /** @var int Characters that are read altogether. */
    public const BUDGET = 30000;

    /** @var int Passages that are looked up for a topic. */
    private const PASSAGES = 12;

    /** @var string[] Activities without material of the teacher. */
    private const LEFT_OUT = ['forum', 'qbank', 'quiz', 'subsection'];

    /**
     * Constructor.
     *
     * @param array[] $sources List of label and text. The number of a source is its place, starting at 1.
     * @param bool $incomplete Whether something was left out because there was too much.
     * @param string[] $empty Activities without text.
     */
    private function __construct(
        /** @var array[] Sources. */
        public readonly array $sources,
        /** @var bool Whether something was left out. */
        public readonly bool $incomplete,
        /** @var string[] Activities without text. */
        public readonly array $empty,
    ) {
    }

    /**
     * Activities somebody can choose.
     *
     * @param int $courseid Course.
     * @param int $userid User.
     * @return string[] Section and name by course module id, in the order of the course page.
     */
    public static function activities(int $courseid, int $userid): array {
        $modinfo = get_fast_modinfo($courseid, $userid);
        $list = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress && !in_array($cm->modname, self::LEFT_OUT, true)) {
                $list[(int)$cm->id] = get_string('write:activity', gate::COMPONENT, [
                    'section' => get_section_name($modinfo->get_course(), $cm->get_section_info()),
                    'name' => $cm->get_formatted_name(['escape' => false]),
                ]);
            }
        }
        return $list;
    }

    /**
     * Read the material for a job.
     *
     * @param \stdClass $job Job.
     * @return self
     */
    public static function read(\stdClass $job): self {
        $sources = [];
        $empty = [];
        foreach ($job->params['cmids'] as $cmid) {
            $context = \context_module::instance($cmid, IGNORE_MISSING);
            // The activity may have been deleted or moved to another course.
            if (!$context || (int)$context->get_course_context()->instanceid !== $job->courseid) {
                continue;
            }
            $name = $context->get_context_name(false, false, false);
            $texts = array_filter(array_column(api::read_activity($context, $job->userid), 'text'), static fn(string $text): bool
                => trim($text) !== '');
            if ($texts) {
                $sources[] = ['label' => $name, 'text' => trim(implode("\n\n", $texts))];
            } else {
                $empty[] = $name;
            }
        }
        if (!$job->params['cmids']) {
            $sources = self::search($job);
        }
        if (!$sources) {
            throw new \moodle_exception('error:nomaterial', gate::COMPONENT);
        }
        return self::shorten($sources, $empty);
    }

    /**
     * Look up a topic in the whole course.
     *
     * @param \stdClass $job Job.
     * @return array[] List of label and text.
     */
    private static function search(\stdClass $job): array {
        $sources = [];
        $passages = api::search($job->params['topic'], ['component' => gate::COMPONENT, 'userid' => $job->userid,
            'courseid' => $job->courseid, 'limit' => self::PASSAGES]);
        foreach ($passages as $passage) {
            $label = (string)$passage['label'];
            $sources[$label] ??= ['label' => $label, 'text' => ''];
            $sources[$label]['text'] = trim($sources[$label]['text'] . "\n\n" . $passage['text']);
        }
        return array_values($sources);
    }

    /**
     * Give every source its share, so that one long document does not push out the others.
     *
     * @param array[] $sources List of label and text.
     * @param string[] $empty Activities without text.
     * @return self
     */
    private static function shorten(array $sources, array $empty): self {
        $lengths = array_map(static fn(array $source): int => \core_text::strlen($source['text']), $sources);
        $incomplete = array_sum($lengths) > self::BUDGET;
        // The shortest come first: what they do not need is left for the others.
        asort($lengths);
        $left = self::BUDGET;
        $open = count($lengths);
        foreach ($lengths as $i => $length) {
            $share = min($length, intdiv($left, $open--));
            $sources[$i]['text'] = \core_text::substr($sources[$i]['text'], 0, $share);
            $left -= $share;
        }
        return new self($sources, $incomplete, $empty);
    }
}
