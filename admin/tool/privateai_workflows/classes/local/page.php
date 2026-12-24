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

namespace tool_privateai_workflows\local;

/**
 * Data for the pages of the recipes.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /** @var int Finished items shown on the page. */
    private const HISTORY = 20;

    /** @var int Entries of the preview. */
    private const EXAMPLES = 10;

    /**
     * Page of a course.
     *
     * @param int $courseid Course.
     * @return \moodle_url
     */
    public static function url(int $courseid): \moodle_url {
        return new \moodle_url('/admin/tool/privateai_workflows/index.php', ['courseid' => $courseid]);
    }

    /**
     * Recipes, drafts and history of a course.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher who looks at it.
     * @return array
     */
    public static function export(\context_course $context, int $userid): array {
        $courseid = (int)$context->instanceid;
        $data = ['actionurl' => self::url($courseid)->out(false), 'courseid' => $courseid, 'sesskey' => sesskey(),
            'paused' => recipe::is_paused(), 'recipes' => [], 'drafts' => [], 'history' => []];
        foreach (recipe::KEYS as $key) {
            $rule = rules::get($courseid, $key);
            if (!$rule && !recipe::is_allowed($key)) {
                continue;
            }
            $recipe = recipe::get($key);
            $data['recipes'][] = self::recipe($context, $recipe, $rule);
            if ($rule) {
                $open = self::items($rule, $recipe, $userid, [items::READY, items::FAILED], 0);
                $data['drafts'] = array_merge($data['drafts'], $open);
                $data['history'] = array_merge($data['history'], self::items(
                    $rule,
                    $recipe,
                    $userid,
                    [items::DONE, items::DISMISSED, items::DROPPED],
                    self::HISTORY
                ));
            }
        }
        usort($data['history'], static fn(array $a, array $b): int => $b['sort'] <=> $a['sort']);
        $data['history'] = array_slice($data['history'], 0, self::HISTORY);
        return $data + ['hasdrafts' => (bool)$data['drafts'], 'hashistory' => (bool)$data['history']];
    }

    /**
     * What a recipe would have done in the last seven days.
     *
     * @param recipe $recipe Recipe.
     * @param int $courseid Course.
     * @param array $settings Filled blanks.
     * @param int $userid Teacher.
     * @return array
     */
    public static function preview(recipe $recipe, int $courseid, array $settings, int $userid): array {
        $found = $recipe->trigger->find($courseid, $settings, $userid, time() - WEEKSECS, time());
        $days = array_count_values(array_map(
            static fn(occurrence $occurrence): string => userdate($occurrence->time, '%Y%m%d'),
            $found
        ));
        $busiest = $days ? max($days) : 0;
        $examples = array_slice(array_reverse($found), 0, self::EXAMPLES);
        return [
            'sentence' => $recipe->sentence($settings),
            'count' => count($found),
            'any' => (bool)$found,
            'busiest' => $busiest,
            'toomany' => $busiest > $settings['limit'],
            'limit' => $settings['limit'],
            'examples' => array_map(static fn(occurrence $occurrence): array => [
                'label' => $occurrence->label,
                'person' => $occurrence->userid ? self::person($occurrence->userid) : '',
                'time' => userdate($occurrence->time, get_string('strftimedatetimeshort', 'langconfig')),
            ], $examples),
            'more' => max(0, count($found) - self::EXAMPLES),
        ];
    }

    /**
     * What a teacher needs to judge a draft.
     *
     * @param \stdClass $item Item with decoded content.
     * @param \stdClass $rule Rule.
     * @return array
     */
    public static function draft(\stdClass $item, \stdClass $rule): array {
        global $DB;
        $data = ['label' => $item->label, 'person' => self::person((int)$item->userid), 'question' => '', 'questionurl' => '',
            'missing' => (string)($item->content['missing'] ?? ''), 'exercise' => !empty($item->content['exercise']),
            'unsupported' => implode(', ', (array)($item->content['unsupported'] ?? [])),
            'evidence' => array_values((array)($item->content['evidence'] ?? [])),
            'outdated' => !recipe::get($rule->recipe)->trigger->still_holds($item, $rule->settings),
            'issheet' => $rule->recipe === 'sheet', 'error' => (string)($item->content['error'] ?? '')];
        if ($rule->recipe === 'reply') {
            $post = $DB->get_record_sql(
                'SELECT p.* FROM {forum_posts} p JOIN {forum_discussions} d ON d.firstpost = p.id WHERE d.id = :id',
                ['id' => $item->objectid]
            );
            if ($post) {
                $context = \context_module::instance($item->cmid);
                $message = file_rewrite_pluginfile_urls(
                    $post->message,
                    'pluginfile.php',
                    $context->id,
                    'mod_forum',
                    'post',
                    $post->id
                );
                $data['question'] = format_text($message, $post->messageformat, ['context' => $context]);
                $data['questionurl'] = (new \moodle_url('/mod/forum/discuss.php', ['d' => $item->objectid]))->out(false);
            }
        }
        return $data + ['hasevidence' => (bool)$data['evidence']];
    }

    /**
     * A recipe on the page.
     *
     * @param \context_course $context Course.
     * @param recipe $recipe Recipe.
     * @param \stdClass|null $rule Rule, or null when it was never set up.
     * @return array
     */
    private static function recipe(\context_course $context, recipe $recipe, ?\stdClass $rule): array {
        $c = recipe::COMPONENT;
        $allowed = recipe::is_allowed($recipe->key);
        $obstacle = $allowed ? $recipe->action->obstacle($context) : ['message' => get_string('notallowed', $c), 'url' => null];
        $active = $rule && $rule->active;
        return [
            'key' => $recipe->key,
            'title' => get_string('recipe:' . $recipe->key, $c),
            'about' => get_string('about:' . $recipe->key, $c),
            'sentence' => $rule ? $recipe->sentence($rule->settings) : '',
            'active' => $active,
            'known' => (bool)$rule,
            'owner' => $rule ? self::person((int)$rule->userid) : '',
            'ownerleft' => $rule && $rule->ownerleft,
            'obstacle' => $obstacle['message'],
            'obstacleurl' => $obstacle['url'] ? (string)$obstacle['url'] : '',
            'editurl' => $allowed ? (new \moodle_url('/admin/tool/privateai_workflows/edit.php', [
                'courseid' => $context->instanceid, 'recipe' => $recipe->key]))->out(false) : '',
        ];
    }

    /**
     * Items a teacher may see.
     *
     * @param \stdClass $rule Rule.
     * @param recipe $recipe Recipe.
     * @param int $userid Teacher.
     * @param string[] $statuses Statuses.
     * @param int $most Highest number, 0 for all.
     * @return array[]
     */
    private static function items(\stdClass $rule, recipe $recipe, int $userid, array $statuses, int $most): array {
        $c = recipe::COMPONENT;
        $list = [];
        foreach (items::of($rule, $statuses, 'timeready DESC, id DESC', $most) as $item) {
            if (!$recipe->trigger->may_see($item, $userid)) {
                continue;
            }
            $time = (int)($item->timedone ?: $item->timeready);
            $list[] = [
                'id' => (int)$item->id,
                'label' => $item->label,
                'person' => $item->userid ? self::person((int)$item->userid) : '',
                'kind' => get_string('recipe:' . $recipe->key, $c),
                'failed' => $item->status === items::FAILED,
                'state' => get_string('state:' . ($item->status === items::DONE ? 'done_' . $recipe->key : $item->status), $c),
                'by' => $item->doneby ? self::person((int)$item->doneby) : '',
                'time' => userdate($time, get_string('strftimedatetimeshort', 'langconfig')),
                'sort' => $time,
                'url' => (new \moodle_url('/admin/tool/privateai_workflows/review.php', ['id' => $item->id]))->out(false),
            ];
        }
        return $list;
    }

    /**
     * Name of a person.
     *
     * @param int $userid Person.
     * @return string
     */
    private static function person(int $userid): string {
        $user = $userid ? \core_user::get_user($userid) : null;
        return $user && !$user->deleted ? fullname($user) : get_string('somebody', recipe::COMPONENT);
    }
}
