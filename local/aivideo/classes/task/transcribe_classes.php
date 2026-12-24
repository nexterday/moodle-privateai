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

namespace local_aivideo\task;

use local_aivideo\local\class_recordings;
use local_aivideo\local\class_watcher;
use local_privateai\api;

/**
 * Looks for new recordings of online classes in the courses whose teachers want them transcribed.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transcribe_classes extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:transcribeclasses', 'local_aivideo');
    }

    #[\Override]
    public function execute(): void {
        // Recordings that are not looked at now are found when everything is back.
        if (
            !class_recordings::is_available() || !api::is_available()
                || !in_array('transcribe', api::get_capabilities()['features'], true)
        ) {
            mtrace('local_aivideo: online classes, Private AI or the media worker are not available.');
            return;
        }
        mtrace('local_aivideo: started ' . class_watcher::run() . ' transcripts of online classes.');
    }
}
