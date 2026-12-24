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
use local_aivideo\local\captions;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;

/**
 * The player above a Page or a chapter, and for teachers the way to an audio version.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class listen_bar implements renderable, templatable {
    /** @var \stdClass|null Audio version the user may listen to. */
    private readonly ?\stdClass $ready;

    /** @var \stdClass|null Latest job, for people who may start one. */
    private readonly ?\stdClass $latest;

    /** @var bool Whether the user may start a job. */
    private readonly bool $canstart;

    /**
     * Constructor.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @param int $userid User.
     */
    public function __construct(
        /** @var \context Activity. */
        private readonly \context $context,
        /** @var int Chapter. */
        private readonly int $chapterid,
        /** @var int User. */
        private readonly int $userid
    ) {
        $jobs = narrations::jobs($context, $chapterid);
        $open = array_filter($jobs, static fn(\stdClass $job): bool => files::can_see_result($job, $context, $userid));
        $this->ready = $open ? reset($open) : null;
        $this->canstart = has_capability(jobs::KINDS['narrate'], $context, $userid) && narrations::is_available();
        $this->latest = $this->canstart && $jobs ? reset($jobs) : null;
    }

    /**
     * Whether there is anything to show.
     *
     * @return bool
     */
    public function is_needed(): bool {
        return $this->ready || $this->canstart;
    }

    /**
     * Whether a job is being worked on.
     *
     * @return bool
     */
    public function is_active(): bool {
        return $this->latest && jobs::is_active($this->latest);
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        // A finished job that cannot be played belongs to an earlier state of the text.
        $changed = !$this->ready && $this->latest?->status === jobs::READY;
        return [
            'audiourl' => $this->ready ? narrations::audio_url($this->ready)->out(false) : '',
            'job' => $this->latest && $this->latest->status !== jobs::READY ? job_status::export($this->latest) : null,
            'changed' => $changed,
            'canstart' => $this->canstart && !$this->ready && !$this->is_active(),
            'isbook' => (bool)$this->chapterid,
            'deletejobid' => $this->ready && jobs::can_control($this->ready, $this->userid) ? $this->ready->id : 0,
            'actionurl' => (new \moodle_url('/local/aivideo/listen.php'))->out(false),
            'cmid' => $this->context->instanceid,
            'chapterid' => $this->chapterid,
            'sesskey' => sesskey(),
            'languages' => $this->canstart ? $this->languages() : [],
        ];
    }

    /**
     * Languages to choose from, with that of the activity chosen.
     *
     * @return array[]
     */
    private function languages(): array {
        $usual = captions::language_code(narrations::language($this->context));
        $languages = [];
        foreach (get_string_manager()->get_list_of_languages() as $code => $name) {
            if (strlen((string)$code) === 2) {
                $languages[] = ['code' => $code, 'name' => $name, 'selected' => $code === $usual];
            }
        }
        return $languages;
    }
}
