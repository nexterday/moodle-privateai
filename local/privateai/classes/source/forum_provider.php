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

namespace local_privateai\source;

use local_privateai\config;
use local_privateai\helper;

/**
 * Indexes forum discussions, one document per discussion.
 *
 * Q and A forums are skipped because students must post before they may read other answers. Private replies are
 * never indexed. The discussion group is stored so separate-groups forums stay separated at query time.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_provider implements provider_interface {
    /** @var int Maximum posts read per discussion. */
    private const MAX_POSTS = 200;

    #[\Override]
    public function get_sourcetype(): string {
        return 'forum_discussion';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('forums');
    }

    #[\Override]
    public function get_modnames(): array {
        return ['forum'];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        global $DB;
        $forum = $DB->get_record('forum', ['id' => $cm->instance], 'id, type');
        if (!$forum || $forum->type === 'qanda') {
            return;
        }
        $discussions = $DB->get_records('forum_discussions', ['forum' => $forum->id], 'id', 'id, name, groupid, userid');
        foreach ($discussions as $discussion) {
            $posts = $DB->get_records_select(
                'forum_posts',
                'discussion = :d AND privatereplyto = 0 AND deleted = 0',
                ['d' => $discussion->id],
                'created ASC',
                'id, subject, message',
                0,
                self::MAX_POSTS
            );
            $parts = [];
            foreach ($posts as $post) {
                $parts[] = trim(helper::plain_text((string)$post->subject) . "\n" . helper::plain_text((string)$post->message));
            }
            if (!$parts) {
                continue;
            }
            $label = $cm->get_formatted_name() . ': ' . format_string(
                $discussion->name,
                true,
                ['context' => $cm->context]
            );
            $groupid = max(0, (int)$discussion->groupid);
            yield new document(
                'forum_discussion',
                (int)$discussion->id,
                (int)$cm->course,
                (int)$cm->id,
                $label,
                implode("\n\n", $parts),
                '/mod/forum/discuss.php?d=' . $discussion->id,
                (int)$discussion->userid,
                $groupid,
                $isprivate
            );
        }
    }
}
