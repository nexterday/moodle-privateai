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

namespace local_aivideo\source;

use local_aivideo\local\captions;
use local_aivideo\local\class_recordings;
use local_aivideo\local\passages;
use local_aivideo\local\recordings;
use local_privateai\api;
use local_privateai\source\document;
use local_privateai\source\provider_interface;

/**
 * Lets the assistant answer from transcripts, and cite the moment in the recording.
 *
 * Every passage is a document of its own, because each one has its own time and link. The hub checks at query time who may
 * see the activity.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcript_provider implements provider_interface {
    /** @var string Source type. */
    public const TYPE = 'local_aivideo_transcript';

    /** @var int Characters of a name in a citation. The hub cuts long labels at the end, where the time is. */
    private const NAME = 200;

    #[\Override]
    public function get_sourcetype(): string {
        return self::TYPE;
    }

    #[\Override]
    public function is_enabled(): bool {
        return api::is_client_enabled('local_aivideo');
    }

    #[\Override]
    public function get_modnames(): array {
        // Any activity can have a recording in its introduction.
        return array_keys(\core_component::get_plugin_list('mod'));
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        $context = \context_course::instance((int)$course->id);
        $modinfo = get_fast_modinfo($course, -1);
        foreach (recordings::searchable($context) as [$job, $file]) {
            $section = $modinfo->get_section_info_by_id((int)$file->get_itemid());
            // The hub does not check access to sections, so only what everybody in the course can see is read.
            $isopen = $section && $section->visible && !$section->component && (string)$section->availability === '';
            if ($isopen) {
                yield from $this->documents($job, 0, get_section_name($course, $section) . ': ' . $job->title, false);
            }
        }
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        foreach (recordings::searchable($cm->context) as [$job, $file]) {
            $name = $cm->get_formatted_name(['escape' => false]);
            // A file activity is the recording, everywhere else there can be several.
            $label = $file->get_component() === 'mod_resource' && $file->get_filearea() === 'content' ? $name
                : $name . ': ' . $job->title;
            yield from $this->documents($job, (int)$cm->id, $label, $isprivate);
        }
        foreach (class_recordings::searchable($cm) as [$job, $groupid]) {
            yield from $this->documents($job, (int)$cm->id, $job->title, $isprivate, $groupid);
        }
    }

    /**
     * The passages of a transcript.
     *
     * @param \stdClass $job Job.
     * @param int $cmid Activity, 0 for a course section.
     * @param string $name Name of the recording in citations.
     * @param bool $isprivate Whether the activity is hidden.
     * @param int $groupid Group it is for, 0 for everybody.
     * @return iterable<document>
     */
    private function documents(\stdClass $job, int $cmid, string $name, bool $isprivate, int $groupid = 0): iterable {
        $name = shorten_text($name, self::NAME, true);
        foreach (passages::from_segments(captions::records($job->id)) as $passage) {
            $timed = $passage['start'] !== null;
            yield new document(
                self::TYPE,
                $passage['id'],
                $job->courseid,
                $cmid,
                $timed ? get_string('citation', 'local_aivideo', ['name' => $name,
                    'time' => captions::short_time($passage['start'])]) : $name,
                $passage['text'],
                '/local/aivideo/transcript.php?id=' . $job->id . ($timed ? '&t=' . $passage['start'] : ''),
                0,
                $groupid,
                $isprivate
            );
        }
    }
}
