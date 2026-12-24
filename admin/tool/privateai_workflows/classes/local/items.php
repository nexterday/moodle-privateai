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
 * What recipes found and prepared.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class items {
    /** @var string Table. */
    public const TABLE = 'tool_privateai_workflows_item';

    /** @var string Found, and nothing was prepared yet. */
    public const WAITING = 'waiting';

    /** @var string Waits for a teacher. */
    public const READY = 'ready';

    /** @var string Posted, sent or checked. */
    public const DONE = 'done';

    /** @var string A teacher threw it away. */
    public const DISMISSED = 'dismissed';

    /** @var string No longer needed, for example because somebody has answered. */
    public const DROPPED = 'dropped';

    /** @var string It did not work. */
    public const FAILED = 'failed';

    /**
     * Note what a trigger found. What is known already is left alone.
     *
     * @param \stdClass $rule Rule.
     * @param occurrence[] $found Occurrences.
     */
    public static function add(\stdClass $rule, array $found): void {
        global $DB;
        foreach ($found as $occurrence) {
            if ($DB->record_exists(self::TABLE, ['ruleid' => $rule->id, 'itemkey' => $occurrence->key])) {
                continue;
            }
            $DB->insert_record(self::TABLE, (object)[
                'ruleid' => $rule->id,
                'itemkey' => $occurrence->key,
                'userid' => $occurrence->userid,
                'cmid' => $occurrence->cmid,
                'objectid' => $occurrence->objectid,
                'label' => \core_text::substr($occurrence->label, 0, 255),
                'status' => self::WAITING,
                'timecreated' => time(),
            ]);
        }
    }

    /**
     * Items of a rule with one of some statuses.
     *
     * @param \stdClass $rule Rule.
     * @param string[] $statuses Statuses.
     * @param string $sort Order.
     * @param int $most Highest number.
     * @return \stdClass[]
     */
    public static function of(\stdClass $rule, array $statuses, string $sort = 'id', int $most = 0): array {
        global $DB;
        [$sql, $params] = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED);
        $params['rule'] = $rule->id;
        return $DB->get_records_select(self::TABLE, "ruleid = :rule AND status $sql", $params, $sort, '*', 0, $most);
    }

    /**
     * An item with its rule and decoded content.
     *
     * @param int $id Item.
     * @return \stdClass[] Item and rule.
     */
    public static function get(int $id): array {
        global $DB;
        $item = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $item->content = (array)json_decode((string)$item->content, true);
        return [$item, rules::by_id((int)$item->ruleid) ?? throw new \moodle_exception('error:recipe', recipe::COMPONENT)];
    }

    /**
     * Change an item.
     *
     * @param \stdClass $item Item.
     * @param array $changes Changed fields. The content is encoded here.
     */
    public static function update(\stdClass $item, array $changes): void {
        global $DB;
        if (isset($changes['content'])) {
            $changes['content'] = json_encode($changes['content'], JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $DB->update_record(self::TABLE, (object)(['id' => $item->id] + $changes));
    }

    /**
     * Post or send a draft, once.
     *
     * @param \stdClass $item Item with decoded content.
     * @param \stdClass $rule Rule.
     * @param string $html Text of the teacher.
     * @param int $userid Teacher, the current user.
     */
    public static function release(\stdClass $item, \stdClass $rule, string $html, int $userid): void {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory(recipe::COMPONENT)->get_lock('item' . $item->id, 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if ($DB->get_field(self::TABLE, 'status', ['id' => $item->id]) !== self::READY) {
                throw new \moodle_exception('error:done', recipe::COMPONENT);
            }
            $action = recipe::get($rule->recipe)->action;
            $reason = $action->hold($item);
            if ($reason !== '') {
                throw new \moodle_exception('error:hold', recipe::COMPONENT, '', $reason);
            }
            $html = clean_text($html, FORMAT_HTML);
            $action->release($item, $html);
            self::update($item, ['status' => self::DONE, 'content' => ['html' => $html], 'doneby' => $userid,
                'timedone' => time()]);
        } finally {
            $lock->release();
        }
        self::log($item, $rule, \tool_privateai_workflows\event\draft_released::class, $userid);
    }

    /**
     * Throw a draft away.
     *
     * @param \stdClass $item Item.
     * @param \stdClass $rule Rule.
     * @param int $userid Teacher.
     */
    public static function dismiss(\stdClass $item, \stdClass $rule, int $userid): void {
        if (!in_array($item->status, [self::READY, self::FAILED], true)) {
            throw new \moodle_exception('error:done', recipe::COMPONENT);
        }
        self::update($item, ['status' => self::DISMISSED, 'content' => [], 'doneby' => $userid, 'timedone' => time()]);
        self::log($item, $rule, \tool_privateai_workflows\event\draft_dismissed::class, $userid);
    }

    /**
     * Delete old items. A question that was handled is so old by then that it is not found again.
     */
    public static function clean(): void {
        global $DB;
        // Triggers look back one day and at most two weeks of waiting, so a month is the least.
        $days = max(30, (int)(get_config(recipe::COMPONENT, 'keepdays') ?: 180));
        $DB->delete_records_select(self::TABLE, 'timecreated < :old', ['old' => time() - $days * DAYSECS]);
    }

    /**
     * Log what a teacher did with a draft.
     *
     * @param \stdClass $item Item.
     * @param \stdClass $rule Rule.
     * @param string $event Class of the event.
     * @param int $userid Teacher.
     */
    private static function log(\stdClass $item, \stdClass $rule, string $event, int $userid): void {
        $event::create(['context' => \context_course::instance($rule->courseid), 'objectid' => $item->id, 'userid' => $userid,
            'relateduserid' => $item->userid ?: null, 'other' => ['recipe' => $rule->recipe]])->trigger();
    }
}
