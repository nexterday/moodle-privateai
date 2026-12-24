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
 * Event: written questions saved in the question bank.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questions_saved extends base {
    /** @var bool A person does it. */
    protected const AUTOMATIC = false;

    #[\Override]
    public static function get_name() {
        return get_string('event:questionssaved', 'qbank_privateai');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' saved '{$this->other['questions']}' written questions in the category with id "
            . "'{$this->other['categoryid']}'.";
    }
}
