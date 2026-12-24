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

namespace mod_aisimulator\local;

/**
 * Opening and closing of a simulation in the calendar.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar {
    /** @var string[] Names of the strings by field. */
    public const EVENTS = ['timeopen' => 'calendar:opens', 'timeclose' => 'calendar:closes'];

    /**
     * Bring the events of a simulation up to date.
     *
     * @param \stdClass $record Settings.
     * @param int $cmid Course module.
     */
    public static function update(\stdClass $record, int $cmid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        foreach (self::EVENTS as $type => $string) {
            $id = $DB->get_field('event', 'id', ['modulename' => 'aisimulator', 'instance' => $record->id, 'eventtype' => $type]);
            if (empty($record->$type)) {
                if ($id) {
                    \calendar_event::load($id)->delete();
                }
                continue;
            }
            // Only one of the two asks for something: the last one.
            $isaction = $type === 'timeclose' || empty($record->timeclose);
            $data = (object)[
                'name' => get_string($string, gate::COMPONENT, $record->name),
                'description' => format_module_intro('aisimulator', $record, $cmid, false),
                'format' => FORMAT_HTML,
                'courseid' => $record->course,
                'groupid' => 0,
                'userid' => 0,
                'modulename' => 'aisimulator',
                'instance' => $record->id,
                'eventtype' => $type,
                'type' => $isaction ? CALENDAR_EVENT_TYPE_ACTION : CALENDAR_EVENT_TYPE_STANDARD,
                'timestart' => $record->$type,
                'timesort' => $record->$type,
                'timeduration' => 0,
                'visible' => instance_is_visible('aisimulator', $record),
            ];
            if ($id) {
                \calendar_event::load($id)->update($data, false);
            } else {
                \calendar_event::create($data, false);
            }
        }
    }
}
