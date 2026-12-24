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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\requests;

/**
 * Event observer.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Drafts quote the work, so they go when it is removed.
     *
     * @param \mod_assign\event\submission_removed $event Event.
     */
    public static function submission_removed(\mod_assign\event\submission_removed $event): void {
        global $DB;
        $DB->delete_records(drafts::TABLE, ['submission' => $event->objectid]);
        requests::forget((int)$event->objectid);
    }
}
