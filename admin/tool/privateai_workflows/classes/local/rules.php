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
 * The recipes that are set up in courses.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rules {
    /** @var string Table. */
    public const TABLE = 'tool_privateai_workflows_rule';

    /**
     * The recipe of a course.
     *
     * @param int $courseid Course.
     * @param string $key Recipe.
     * @return \stdClass|null With decoded settings, or null when it was never set up.
     */
    public static function get(int $courseid, string $key): ?\stdClass {
        global $DB;
        $rule = $DB->get_record(self::TABLE, ['courseid' => $courseid, 'recipe' => $key]);
        return $rule ? self::decode($rule) : null;
    }

    /**
     * A rule by its id.
     *
     * @param int $id Rule.
     * @return \stdClass|null
     */
    public static function by_id(int $id): ?\stdClass {
        global $DB;
        $rule = $DB->get_record(self::TABLE, ['id' => $id]);
        return $rule ? self::decode($rule) : null;
    }

    /**
     * All rules that are switched on.
     *
     * @return \stdClass[]
     */
    public static function active(): array {
        global $DB;
        return array_map(self::decode(...), $DB->get_records(self::TABLE, ['active' => 1], 'id'));
    }

    /**
     * Fill in the blanks and switch a recipe on. What happened before does not count.
     *
     * @param int $courseid Course.
     * @param recipe $recipe Recipe.
     * @param array $values Blanks.
     * @param int $userid Teacher. The recipe sees no more than this person.
     * @return \stdClass
     */
    public static function switch_on(int $courseid, recipe $recipe, array $values, int $userid): \stdClass {
        global $DB;
        $rule = (object)['courseid' => $courseid, 'recipe' => $recipe->key, 'userid' => $userid, 'active' => 1, 'ownerleft' => 0,
            'settings' => json_encode($recipe->fill($values)), 'timeactive' => time(), 'timechecked' => time()];
        $id = $DB->get_field(self::TABLE, 'id', ['courseid' => $courseid, 'recipe' => $recipe->key]);
        if ($id) {
            $rule->id = $id;
            $DB->update_record(self::TABLE, $rule);
        } else {
            $rule->id = $DB->insert_record(self::TABLE, $rule);
        }
        self::log($rule, true, $userid);
        return self::by_id((int)$rule->id);
    }

    /**
     * Pause a recipe. Drafts that are ready stay.
     *
     * @param \stdClass $rule Rule.
     * @param int $userid Who pauses it, 0 for the system.
     * @param bool $ownerleft Whether it is paused because its owner lost access.
     */
    public static function pause(\stdClass $rule, int $userid, bool $ownerleft = false): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)['id' => $rule->id, 'active' => 0, 'ownerleft' => (int)$ownerleft]);
        $DB->delete_records(items::TABLE, ['ruleid' => $rule->id, 'status' => items::WAITING]);
        self::log($rule, false, $userid);
    }

    /**
     * Forget everything about a course.
     *
     * @param int $courseid Course.
     */
    public static function forget(int $courseid): void {
        global $DB;
        $DB->delete_records_select(
            items::TABLE,
            'ruleid IN (SELECT id FROM {' . self::TABLE . '} WHERE courseid = :courseid)',
            ['courseid' => $courseid]
        );
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Whether the person who switched it on may still do that.
     *
     * @param \stdClass $rule Rule.
     * @return bool
     */
    public static function owner_may(\stdClass $rule): bool {
        $context = \context_course::instance($rule->courseid, IGNORE_MISSING);
        $user = \core_user::get_user($rule->userid);
        return $context && $user && !$user->deleted && !$user->suspended
            && has_capability(recipe::CAPABILITY, $context, $user)
            && (is_enrolled($context, $user, '', true) || is_viewing($context, $user));
    }

    /**
     * Decode the settings of a rule.
     *
     * @param \stdClass $rule Row.
     * @return \stdClass
     */
    private static function decode(\stdClass $rule): \stdClass {
        $rule->settings = recipe::get($rule->recipe)->fill((array)json_decode($rule->settings, true));
        return $rule;
    }

    /**
     * Log that a recipe was switched.
     *
     * @param \stdClass $rule Rule.
     * @param bool $on On or off.
     * @param int $userid Who did it, 0 for the system.
     */
    private static function log(\stdClass $rule, bool $on, int $userid): void {
        \tool_privateai_workflows\event\recipe_switched::create(['context' => \context_course::instance($rule->courseid),
            'objectid' => $rule->id, 'userid' => $userid, 'other' => ['recipe' => $rule->recipe, 'on' => $on]])->trigger();
    }
}
