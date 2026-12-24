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

namespace block_privateai\local;

/**
 * Discussions in the forums of a course that a teacher can have summarised.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class discussions {
    /** @var int Posts from which on a summary saves time. */
    public const LEAST = 5;

    /** @var int Discussions on the page. */
    private const SHOWN = 30;

    /** @var int Posts the engine takes. */
    private const MOST_POSTS = 150;

    /** @var int Characters of all posts together, so that models with a small memory can read them. */
    private const BUDGET = 24000;

    /** @var int Characters at least for each post. */
    private const LEAST_CHARACTERS = 160;

    /**
     * Long discussions somebody may read, the newest first.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher, who must be the current user.
     * @return array[] Keys: id, name, forum, posts, time, url.
     */
    public static function find(\stdClass $course, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $forums = array_filter(get_fast_modinfo($course, $userid)->get_instances_of('forum'), static fn(\cm_info $cm): bool
            => $cm->uservisible && has_capability('mod/forum:viewdiscussion', $cm->context, $userid));
        if (!$forums) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal(array_map(static fn(\cm_info $cm): int => (int)$cm->instance, $forums));
        $rows = $DB->get_records_sql("SELECT d.id, COUNT(p.id) AS posts, MAX(p.modified) AS lasttime
               FROM {forum_discussions} d JOIN {forum_posts} p ON p.discussion = d.id
              WHERE d.forum $sql AND p.deleted = 0 AND p.privatereplyto = 0
           GROUP BY d.id HAVING COUNT(p.id) >= " . self::LEAST . '
           ORDER BY lasttime DESC', $params);
        $found = [];
        foreach ($rows as $row) {
            $discussion = self::open((int)$row->id, $course, $userid);
            if ($discussion) {
                $found[] = [
                    'id' => (int)$row->id,
                    'name' => $discussion['name'],
                    'forum' => $discussion['cm']->get_formatted_name(),
                    'posts' => (int)$row->posts,
                    'time' => (int)$row->lasttime,
                    'url' => self::url((int)$row->id),
                ];
            }
            if (count($found) >= self::SHOWN) {
                break;
            }
        }
        return $found;
    }

    /**
     * The posts of a discussion for the model. Names of the people who take part are taken out.
     *
     * @param int $id Discussion.
     * @param \stdClass $course Course.
     * @param int $userid Teacher, who must be the current user.
     * @return array Keys: title, posts (text and answers), urls (by number of the post, from 1), total.
     */
    public static function read(int $id, \stdClass $course, int $userid): array {
        $found = self::open($id, $course, $userid);
        if (!$found) {
            throw new \moodle_exception('noviewdiscussionspermission', 'forum');
        }
        ['forum' => $forum, 'record' => $discussion, 'cm' => $cm] = $found;
        $all = array_filter(forum_get_all_discussion_posts($id, 'p.created ASC, p.id ASC'), static fn(\stdClass $post): bool
            => !$post->deleted && !$post->privatereplyto && forum_user_can_see_post($forum, $discussion, $post, null, $cm));
        // The children of a post are references, which is why only what is needed is copied.
        $shown = array_slice($all, 0, self::MOST_POSTS, true);
        $names = self::names($shown);
        $length = max(self::LEAST_CHARACTERS, intdiv(self::BUDGET, max(1, count($shown))));
        $posts = $urls = $numbers = [];
        foreach ($shown as $post) {
            $text = html_to_text((string)$post->message, 0, false);
            $text = trim((string)preg_replace('/\s+/u', ' ', $names ? preg_replace($names, '…', $text) : $text));
            // A post can be a picture only.
            if ($text !== '') {
                $posts[] = ['text' => shorten_text($text, $length), 'answers' => $numbers[$post->parent] ?? 0];
                $numbers[$post->id] = count($posts);
                $urls[count($posts)] = self::url($id) . '#p' . $post->id;
            }
        }
        return [
            'title' => $names ? preg_replace($names, '…', $found['name']) : $found['name'],
            'posts' => $posts,
            'urls' => $urls,
            'total' => count($all),
        ];
    }

    /**
     * Address of a discussion.
     *
     * @param int $id Discussion.
     * @return string
     */
    private static function url(int $id): string {
        return (new \moodle_url('/mod/forum/discuss.php', ['d' => $id]))->out(false);
    }

    /**
     * A discussion, if somebody may read it.
     *
     * @param int $id Discussion.
     * @param \stdClass $course Course.
     * @param int $userid Teacher, who must be the current user.
     * @return array|null Keys: record, forum, cm and name.
     */
    private static function open(int $id, \stdClass $course, int $userid): ?array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $record = $DB->get_record('forum_discussions', ['id' => $id, 'course' => $course->id]);
        $cm = $record ? get_fast_modinfo($course, $userid)->get_instances_of('forum')[$record->forum] ?? null : null;
        if (!$cm || !$cm->uservisible) {
            return null;
        }
        $forum = $DB->get_record('forum', ['id' => $record->forum], '*', MUST_EXIST);
        return forum_user_can_see_discussion($forum, $record, $cm->context, $USER) ? ['record' => $record, 'forum' => $forum,
            'cm' => $cm, 'name' => format_string($record->name, true, ['context' => $cm->context, 'escape' => false])] : null;
    }

    /**
     * Patterns for the names of the people who wrote.
     *
     * @param \stdClass[] $posts Posts with the names of their authors.
     * @return string[]
     */
    private static function names(array $posts): array {
        $names = [];
        foreach ($posts as $post) {
            foreach (['firstname', 'lastname', 'alternatename'] as $field) {
                $name = trim((string)$post->$field);
                if (\core_text::strlen($name) > 1) {
                    $names[$name] = '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u';
                }
            }
        }
        return array_values($names);
    }
}
