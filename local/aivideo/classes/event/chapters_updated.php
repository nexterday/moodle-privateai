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

namespace local_aivideo\event;

/**
 * A teacher changed the chapters of a transcript or their questions.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapters_updated extends base {
    #[\Override]
    public static function get_name() {
        return get_string('event:chaptersupdated', 'local_aivideo');
    }

    #[\Override]
    public function get_description() {
        return $this->actor_text() . " changed the chapters of the transcript with id '{$this->objectid}'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/aivideo/transcript.php', ['id' => $this->objectid]);
    }
}
