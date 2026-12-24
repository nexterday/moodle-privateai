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

namespace tool_privateai_workflows\local\trigger;

use tool_privateai_workflows\local\audience;
use tool_privateai_workflows\local\occurrence;

/**
 * A learner starts a topic in a forum and nobody else writes there for some hours.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unanswered_question implements trigger {
    /** @var string[] Forums where learners start topics to ask something. In others the first post is no question. */
    private const TYPES = ['general', 'blog', 'eachuser'];

    /** @var string Capability that teachers of all kinds have and learners do not. */
    private const STAFF = 'moodle/course:viewhiddenactivities';

    #[\Override]
    public function find(int $courseid, array $settings, int $teacherid, int $from, int $to): array {
        global $DB;
        $wait = (int)$settings['hours'] * HOURSECS;
        [$types, $params] = $DB->get_in_or_equal(self::TYPES, SQL_PARAMS_NAMED);
        $posts = $DB->get_records_sql(
            "SELECT d.id, d.name, p.userid, p.created, cm.id AS cmid
               FROM {forum_discussions} d
               JOIN {forum_posts} p ON p.id = d.firstpost
               JOIN {forum} f ON f.id = d.forum
               JOIN {course_modules} cm ON cm.instance = f.id
               JOIN {modules} m ON m.id = cm.module AND m.name = 'forum'
              WHERE f.course = :courseid AND f.type $types AND p.deleted = 0 AND p.created > :fromtime AND p.created <= :totime
                    AND d.timestart <= :begun AND (d.timeend = 0 OR d.timeend > :ended)
                    AND NOT EXISTS (
                        SELECT 1 FROM {forum_posts} r
                         WHERE r.discussion = d.id AND r.deleted = 0 AND r.userid <> p.userid AND r.created <= p.created + :wait)
           ORDER BY p.created, d.id",
            $params + ['courseid' => $courseid, 'fromtime' => $from - $wait, 'totime' => $to - $wait, 'wait' => $wait,
                'begun' => $to, 'ended' => $to]
        );
        $found = [];
        foreach ($posts as $post) {
            $context = \context_module::instance($post->cmid);
            // What teachers write is no question to teachers.
            if (
                !has_capability(self::STAFF, $context, $post->userid)
                && self::sees((int)$post->id, (int)$post->cmid, $teacherid, (int)$post->userid)
            ) {
                $found[] = new occurrence(
                    'd' . $post->id,
                    $post->created + $wait,
                    format_string($post->name, true, ['context' => $context, 'escape' => false]),
                    (int)$post->id,
                    (int)$post->cmid,
                    (int)$post->userid
                );
            }
        }
        return $found;
    }

    #[\Override]
    public function still_holds(\stdClass $item, array $settings): bool {
        global $DB;
        return $DB->record_exists('forum_discussions', ['id' => $item->objectid])
            && !$DB->record_exists_select(
                'forum_posts',
                'discussion = :discussion AND deleted = 0 AND userid <> :userid',
                ['discussion' => $item->objectid, 'userid' => $item->userid]
            );
    }

    #[\Override]
    public function may_see(\stdClass $item, int $teacherid): bool {
        return self::sees((int)$item->objectid, (int)$item->cmid, $teacherid, (int)$item->userid);
    }

    /**
     * Whether a teacher can open a topic. A learner can write in more groups than the teacher sees.
     *
     * @param int $id Discussion.
     * @param int $cmid Forum.
     * @param int $teacherid Teacher.
     * @param int $learnerid Who asked.
     * @return bool
     */
    private static function sees(int $id, int $cmid, int $teacherid, int $learnerid): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $discussion = $DB->get_record('forum_discussions', ['id' => $id]);
        if (!$discussion || !audience::allows($cmid, $teacherid, $learnerid, 'mod/forum:viewdiscussion')) {
            return false;
        }
        // The forum has a function for this, but it asks for the groups of the current user, and tasks run as somebody else.
        $context = \context_module::instance($cmid);
        $cm = get_coursemodule_from_id('forum', $cmid, 0, false, MUST_EXIST);
        return forum_user_can_see_timed_discussion($discussion, \core_user::get_user($teacherid), $context)
            && ((int)$discussion->groupid <= 0 || (int)groups_get_activity_groupmode($cm) !== SEPARATEGROUPS
                || groups_is_member((int)$discussion->groupid, $teacherid)
                || has_capability('moodle/site:accessallgroups', $context, $teacherid));
    }
}
