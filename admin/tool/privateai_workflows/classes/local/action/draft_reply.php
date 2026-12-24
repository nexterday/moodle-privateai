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

namespace tool_privateai_workflows\local\action;

use core_external\external_api;
use tool_privateai_workflows\local\recipe;

/**
 * Drafts a reply to a topic in a forum. The teacher posts it under their own name.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class draft_reply extends model_action {
    /** @var string Task of the engine. */
    protected const TASK = 'draft_reply';

    #[\Override]
    public function prepare(\stdClass $rule, \stdClass $item): array {
        global $DB;
        $post = $DB->get_record_sql(
            'SELECT p.subject, p.message, p.messageformat FROM {forum_posts} p JOIN {forum_discussions} d ON d.firstpost = p.id
              WHERE d.id = :id',
            ['id' => $item->objectid],
            MUST_EXIST
        );
        $question = trim($post->subject . "\n" . content_to_text($post->message, $post->messageformat));
        $question = \core_text::substr($question, 0, 8000);
        $passages = self::passages($rule, $item, $question);
        if (!$passages) {
            return ['html' => '', 'missing' => get_string('nomaterial', recipe::COMPONENT), 'evidence' => [], 'unsupported' => [],
                'exercise' => false];
        }
        $result = self::write($rule, $item, ['question' => $question], $passages);
        $answered = !empty($result['answered']);
        $reply = trim((string)($result['reply'] ?? ''));
        return [
            'html' => $answered ? text_to_html(s($reply), false) : '',
            'missing' => $answered ? '' : $reply,
            'evidence' => array_values(array_filter(array_map(
                static fn(mixed $evidence): ?array => self::evidence($evidence, $passages),
                (array)($result['evidence'] ?? [])
            ))),
            'unsupported' => $answered ? self::unsupported($result) : [],
            'exercise' => !empty($result['exercise']),
        ];
    }

    #[\Override]
    public function release(\stdClass $item, string $html): void {
        global $DB;
        $first = $DB->get_record_sql(
            'SELECT p.id, p.subject FROM {forum_posts} p JOIN {forum_discussions} d ON d.firstpost = p.id WHERE d.id = :id',
            ['id' => $item->objectid],
            MUST_EXIST
        );
        // The forum checks the rights of the teacher itself, and takes care of messages and completion.
        $answer = external_api::call_external_function('mod_forum_add_discussion_post', [
            'postid' => $first->id,
            'subject' => \core_text::substr(get_string('reply:subject', recipe::COMPONENT, $first->subject), 0, 255),
            'message' => $html,
            'messageformat' => FORMAT_HTML,
        ]);
        if (!empty($answer['error'])) {
            throw new \moodle_exception('error:notposted', recipe::COMPONENT, '', $answer['exception']->message ?? '');
        }
    }
}
