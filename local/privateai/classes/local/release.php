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

namespace local_privateai\local;

/**
 * Whether Moodle shows a text at this moment. An activity can be open while a part of it is not.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class release {
    /**
     * Whether a person may read a passage now.
     *
     * @param \stdClass $chunk Passage of the index.
     * @param \cm_info $cm Activity it comes from, visible for the person.
     * @param int $userid User.
     * @return bool
     */
    public static function is_open(\stdClass $chunk, \cm_info $cm, int $userid): bool {
        return match (true) {
            $cm->modname === 'assign' => self::shows_task($cm, $userid),
            $chunk->sourcetype === 'forum_discussion' => self::shows_discussion((int)$chunk->sourceid, $cm, $userid),
            default => true,
        };
    }

    /**
     * Whether the text of an assignment is shown. It can stay hidden until submissions open, and its instructions always do.
     *
     * @param \cm_info $cm Assignment.
     * @param int $userid User.
     * @return bool
     */
    private static function shows_task(\cm_info $cm, int $userid): bool {
        global $CFG, $DB;
        $settings = $DB->get_record('assign', ['id' => $cm->instance], 'alwaysshowdescription, activity', MUST_EXIST);
        if (
            ($settings->alwaysshowdescription && trim(strip_tags((string)$settings->activity)) === '')
            || has_capability('mod/assign:grade', $cm->context, $userid)
        ) {
            return true;
        }
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($cm->context, $cm, $cm->get_course());
        // Some learners and groups begin on another day.
        $assign->update_effective_access($userid);
        return $assign->get_instance($userid)->allowsubmissionsfromdate <= time();
    }

    /**
     * Whether a discussion is shown. It can have a first and a last day.
     *
     * @param int $discussionid Discussion.
     * @param \cm_info $cm Forum.
     * @param int $userid User.
     * @return bool
     */
    private static function shows_discussion(int $discussionid, \cm_info $cm, int $userid): bool {
        global $CFG, $DB;
        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], 'userid, timestart, timeend');
        if (!$discussion) {
            return false;
        }
        $now = time();
        return empty($CFG->forum_enabletimedposts) || (int)$discussion->userid === $userid
            || ($discussion->timestart <= $now && (!$discussion->timeend || $discussion->timeend > $now))
            || has_capability('mod/forum:viewhiddentimedposts', $cm->context, $userid);
    }
}
