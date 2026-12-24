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

/**
 * Web services of the classroom block.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'block_privateai_brief' => [
        'classname' => '\block_privateai\external\brief',
        'description' => 'Suggest what to do about the questions a class found difficult.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        // A model needs time, and the teacher wants to go on working.
        'readonlysession' => true,
        'capabilities' => 'block/privateai:teach',
    ],
    'block_privateai_draft_ticket' => [
        'classname' => '\block_privateai\external\draft_ticket',
        'description' => 'Draft the questions of an exit ticket from an activity.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        // A model needs time, and the teacher wants to go on working.
        'readonlysession' => true,
        'capabilities' => 'block/privateai:teach',
    ],
    'block_privateai_find_themes' => [
        'classname' => '\block_privateai\external\find_themes',
        'description' => 'Find the themes in what people answered to a question of a feedback activity.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        // A model needs time, and the teacher wants to go on working.
        'readonlysession' => true,
        'capabilities' => 'block/privateai:teach, mod/feedback:viewreports',
    ],
    'block_privateai_summarise' => [
        'classname' => '\block_privateai\external\summarise',
        'description' => 'Summarise a discussion in a forum.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        // A model needs time, and the teacher wants to go on working.
        'readonlysession' => true,
        'capabilities' => 'block/privateai:teach',
    ],
];
