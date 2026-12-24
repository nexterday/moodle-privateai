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

namespace qbank_privateai\event;

/**
 * Event: questions of a quiz checked.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_checked extends base {
    #[\Override]
    public static function get_name() {
        return get_string('event:quizchecked', 'qbank_privateai');
    }

    #[\Override]
    public function get_description() {
        return "An automatic process checked the quiz with course module id '{$this->contextinstanceid}' for the user with id "
            . "'{$this->relateduserid}' and found '{$this->other['findings']}' things to look at.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/question/bank/privateai/check.php', ['cmid' => $this->contextinstanceid]);
    }
}
