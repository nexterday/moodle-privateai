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

namespace local_paperexams\local;

/**
 * An assignment whose answers are written on paper.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exam {
    /** @var string Component. */
    public const COMPONENT = 'local_paperexams';

    /** @var string Table. */
    public const TABLE = 'local_paperexams_exam';

    /** @var string Capability to prepare an exam and to sort the pages. */
    public const MANAGE = 'local/paperexams:manage';

    /** @var string Capability of learners to ask for a second look. */
    public const ASK = 'local/paperexams:askreview';

    /** @var int Most pages of a booklet. */
    public const LONGEST = 40;

    /**
     * Constructor.
     *
     * @param \stdClass $course Course.
     * @param \cm_info $cm Assignment.
     * @param \context_module $context Context.
     * @param \assign $assign Assignment.
     * @param \stdClass|null $record Settings, null when nothing was prepared yet.
     */
    private function __construct(
        /** @var \stdClass Course. */
        public readonly \stdClass $course,
        /** @var \cm_info Assignment. */
        public readonly \cm_info $cm,
        /** @var \context_module Context. */
        public readonly \context_module $context,
        /** @var \assign Assignment. */
        public readonly \assign $assign,
        /** @var \stdClass|null Settings. */
        public ?\stdClass $record
    ) {
    }

    /**
     * Open the exam of an assignment. The caller checks who may use it.
     *
     * @param int $cmid Assignment.
     * @return self
     */
    public static function open(int $cmid): self {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $context = \context_module::instance($cmid);
        $record = $DB->get_record(self::TABLE, ['cmid' => $cmid]) ?: null;
        return new self($course, $cm, $context, new \assign($context, $cm, $course), $record);
    }

    /**
     * Page of this plugin that is of use for somebody in an assignment.
     *
     * @param \context_module $context Assignment.
     * @param int $userid User.
     * @return string index, reviews or an empty string.
     */
    public static function page_for(\context_module $context, int $userid): string {
        global $DB;
        if (has_capability(self::MANAGE, $context, $userid)) {
            return 'index';
        }
        if (!$DB->record_exists(self::TABLE, ['cmid' => $context->instanceid])) {
            return '';
        }
        if (has_capability('mod/assign:grade', $context, $userid)) {
            return 'index';
        }
        return has_capability(self::ASK, $context, $userid, false)
            && reviews::is_visible(self::open((int)$context->instanceid), $userid) ? 'reviews' : '';
    }

    /**
     * Save the settings.
     *
     * @param int $length Pages of each booklet.
     * @param int $reviewuntil Until when learners may ask for a second look, 0 for never.
     * @param int|null $suggest 0, suggestions::SHOWN or suggestions::COMPARED, null to leave it.
     * @param string $questions Questions and expected answers for the model. Not used when $suggest is null.
     */
    public function save(int $length, int $reviewuntil, ?int $suggest = null, string $questions = ''): void {
        global $DB;
        $values = ['length' => max(1, min(self::LONGEST, $length)), 'reviewuntil' => max(0, $reviewuntil)];
        if ($suggest !== null) {
            $values += ['suggest' => $suggest, 'questions' => trim($questions)];
        }
        if ($this->record) {
            $DB->update_record(self::TABLE, (object)(['id' => $this->record->id] + $values));
        } else {
            $DB->insert_record(self::TABLE, (object)($values + ['cmid' => $this->cm->id, 'timecreated' => time()]));
        }
        $this->record = $DB->get_record(self::TABLE, ['cmid' => $this->cm->id], '*', MUST_EXIST);
        suggestions::reveal($this);
    }

    /**
     * Why this assignment cannot be used for an exam on paper.
     *
     * @return string Empty when it can.
     */
    public function problem(): string {
        $instance = $this->assign->get_instance();
        if ($instance->teamsubmission) {
            return get_string('problem:teams', self::COMPONENT);
        }
        $several = method_exists($this->assign, 'is_using_multiple_marking') && $this->assign->is_using_multiple_marking();
        return $several ? get_string('problem:markers', self::COMPONENT) : '';
    }

    /**
     * Whether somebody may prepare the exam and sort pages. Nobody knows whose a page is before it is sorted, so this needs access
     * to all groups.
     *
     * @param int $userid User.
     * @return bool
     */
    public function may_manage(int $userid): bool {
        return has_capability(self::MANAGE, $this->context, $userid) && $this->groups($userid) === null;
    }

    /**
     * Whether somebody may give points.
     *
     * @param int $userid User.
     * @return bool
     */
    public function may_mark(int $userid): bool {
        return has_capability('mod/assign:grade', $this->context, $userid);
    }

    /**
     * Whether somebody may see names next to numbers.
     *
     * @param int $userid User.
     * @return bool
     */
    public function shows_names(int $userid): bool {
        return !$this->assign->is_blind_marking() || has_capability('mod/assign:viewblinddetails', $this->context, $userid);
    }

    /**
     * Groups a teacher is limited to.
     *
     * @param int $userid Teacher.
     * @return int[]|null Null when the teacher may see everybody. An empty list means nobody.
     */
    public function groups(int $userid): ?array {
        if (
            (int)groups_get_activity_groupmode($this->cm, $this->course) !== SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $this->context, $userid)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_all_groups(
            $this->course->id,
            $userid,
            $this->cm->groupingid,
            'g.id',
            false,
            true
        )));
    }

    /**
     * Learners who take part and whom somebody may see.
     *
     * @param int $userid Who asks, 0 for everybody.
     * @return \stdClass[] Users by id.
     */
    public function learners(int $userid = 0): array {
        $groups = $userid ? $this->groups($userid) : null;
        // Moodle reads an empty list of groups as everybody.
        if ($groups === []) {
            return [];
        }
        $fields = 'u.id, ' . implode(', ', array_map(
            static fn(string $field): string => 'u.' . $field,
            \core_user\fields::get_name_fields()
        ));
        $users = get_enrolled_users($this->context, 'mod/assign:submit', $groups ?? 0, $fields, null, 0, 0, true);
        $users = (new \core_availability\info_module($this->cm))->filter_user_list($users);
        $allocated = $userid ? $this->allocated($userid) : null;
        return $allocated === null ? $users : array_intersect_key($users, array_flip($allocated));
    }

    /**
     * Learners a teacher was chosen to mark, when the assignment gives learners to teachers.
     *
     * @param int $userid Teacher.
     * @return int[]|null Null when the teacher may mark everybody.
     */
    private function allocated(int $userid): ?array {
        global $DB;
        $instance = $this->assign->get_instance();
        if (
            !$instance->markingworkflow || !$instance->markingallocation
                || has_capability('mod/assign:manageallocations', $this->context, $userid)
        ) {
            return null;
        }
        // Moodle 5.2 moved this into a table of its own.
        return array_map('intval', $DB->get_manager()->table_exists('assign_allocated_marker')
            ? $DB->get_fieldset_select('assign_allocated_marker', 'student', 'assignment = ? AND marker = ?', [
                $instance->id, $userid])
            : $DB->get_fieldset_select('assign_user_flags', 'userid', 'assignment = ? AND allocatedmarker = ?', [
                $instance->id, $userid]));
    }

    /**
     * Delete everything about assignments that are gone. Moodle does not announce the activities of a course it deletes.
     */
    public static function delete_orphans(): void {
        global $DB;
        foreach ([self::TABLE, pages::TABLE, pages::STACKS, booklets::TABLE, reviews::TABLE, suggestions::TABLE] as $table) {
            $DB->delete_records_select($table, 'cmid NOT IN (SELECT id FROM {course_modules})');
        }
    }

    /**
     * Delete everything about an assignment.
     *
     * @param int $cmid Assignment.
     * @param bool $settings Whether the settings go too.
     */
    public static function delete(int $cmid, bool $settings = true): void {
        global $DB;
        $context = \context_module::instance($cmid, IGNORE_MISSING);
        if ($context) {
            get_file_storage()->delete_area_files($context->id, self::COMPONENT);
        }
        $tables = [pages::TABLE, pages::STACKS, booklets::TABLE, reviews::TABLE, suggestions::TABLE];
        foreach ($settings ? [...$tables, self::TABLE] : $tables as $table) {
            $DB->delete_records($table, ['cmid' => $cmid]);
        }
    }
}
