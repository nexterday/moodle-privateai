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
use local_aivideo\local\recordings;
use local_privateai\api;

/**
 * The recordings of a course with the state of their transcripts.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recordings_page implements renderable, templatable {
    /** @var int Recordings on one page. */
    public const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param \stdClass $course Course.
     * @param array[] $recordings From recordings::in_course() and class_recordings::in_course().
     * @param bool $canstart Whether the user may start transcripts and a worker is there.
     * @param int $page Page, from 0.
     */
    public function __construct(
        /** @var \stdClass Course. */
        private readonly \stdClass $course,
        /** @var array[] Recordings. */
        private readonly array $recordings,
        /** @var bool Whether transcripts can be started. */
        private readonly bool $canstart,
        /** @var int Page. */
        private readonly int $page = 0,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $rows = array_map($this->export_row(...), array_slice($this->recordings, $this->page * self::PER_PAGE, self::PER_PAGE));
        $url = new \moodle_url('/local/aivideo/recordings.php', ['courseid' => $this->course->id]);
        $languages = [];
        foreach (get_string_manager()->get_list_of_languages() as $code => $name) {
            if (strlen((string)$code) === 2) {
                $languages[] = ['code' => $code, 'name' => $name];
            }
        }
        return [
            'actionurl' => (new \moodle_url($url, ['page' => $this->page]))->out(false),
            'jobsurl' => (new \moodle_url('/local/aivideo/index.php', ['courseid' => $this->course->id]))->out(false),
            'sesskey' => sesskey(),
            'hasrows' => (bool)$rows,
            'canstart' => $this->canstart && in_array(true, array_column($rows, 'canselect'), true),
            'rows' => $rows,
            'languages' => $languages,
            'paging' => $output->paging_bar(count($this->recordings), $this->page, self::PER_PAGE, $url),
        ];
    }

    /**
     * One recording.
     *
     * @param array $row From recordings::in_course() or class_recordings::in_course().
     * @return array
     */
    private function export_row(array $row): array {
        $isclass = isset($row['recordingid']);
        $name = $isclass ? $row['name'] : $row['file']->filename;
        $reachable = $row['reachable'] ?? true;
        return [
            'input' => $isclass ? 'classids' : 'fileids',
            'value' => $isclass ? $row['recordingid'] : (int)$row['file']->id,
            'name' => $name,
            'detail' => match (true) {
                !$reachable => get_string('recordings:unreachable', 'local_aivideo'),
                $isclass => userdate($row['time'], get_string('strftimedatetimeshort', 'langconfig')),
                default => display_size((int)$row['file']->filesize),
            },
            'place' => $row['place'],
            'placeurl' => $row['cmid']
                ? (new \moodle_url('/course/view.php', ['id' => $this->course->id], 'module-' . $row['cmid']))->out(false) : '',
            'canselect' => $this->canstart && $reachable && !recordings::is_current($row['job']),
            'selectlabel' => get_string('recordings:select', 'local_aivideo', $name),
            'job' => $row['job'] ? job_status::export($row['job']) : null,
        ];
    }

    /**
     * Whether transcripts can be started right now.
     *
     * @return bool
     */
    public static function worker_ready(): bool {
        return api::is_available() && in_array('transcribe', api::get_capabilities()['features'], true);
    }
}
