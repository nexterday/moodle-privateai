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
use local_aivideo\local\dialogues;
use local_privateai\api;

/**
 * A dialogue of a learner, going on or finished.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dialogue_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $practice Exercise.
     * @param \stdClass $dialogue Dialogue.
     * @param bool $isready Whether the partner can answer now.
     */
    public function __construct(
        /** @var \stdClass Exercise. */
        private readonly \stdClass $practice,
        /** @var \stdClass Dialogue. */
        private readonly \stdClass $dialogue,
        /** @var bool Whether the partner can answer now. */
        private readonly bool $isready,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $features = $this->isready ? api::get_capabilities()['features'] : [];
        $canlisten = in_array('speak', $features, true);
        $turns = dialogues::turns($this->dialogue->id);
        $isopen = $this->dialogue->status === dialogues::OPEN;
        $feedback = $this->dialogue->feedback;
        $left = $this->practice->maxturns - dialogues::count_learner($turns);
        return [
            'id' => $this->dialogue->id,
            'situation' => $this->practice->situation,
            'role' => $this->practice->role,
            'goals' => $this->practice->goals,
            'lang' => $this->practice->language,
            'about' => get_string('dialogue:about', 'local_aivideo', ['level' => $this->practice->level,
                'language' => captions::language_name($this->practice->language)]),
            'turns' => array_map(fn(\stdClass $turn): array => [
                'id' => (int)$turn->id,
                'text' => $turn->turntext,
                'lang' => $this->practice->language,
                'islearner' => $turn->speaker === dialogues::LEARNER,
                'canlisten' => $canlisten && $turn->speaker === dialogues::PARTNER,
            ], $turns),
            'cantalk' => $isopen && $this->isready,
            'canlisten' => $canlisten,
            'canrecord' => in_array('transcribe', $features, true),
            'maxseconds' => dialogues::MAX_SECONDS,
            'maxtext' => dialogues::MAX_TEXT,
            'left' => max(0, $left),
            'hasspoken' => $left < $this->practice->maxturns,
            'hasfeedback' => (bool)$feedback,
            'feedback' => $feedback ? $feedback + ['hascorrections' => (bool)$feedback['corrections'],
                'lang' => $this->practice->language] : null,
            'backurl' => (new \moodle_url('/local/aivideo/practice.php', ['courseid' => $this->practice->courseid]))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
