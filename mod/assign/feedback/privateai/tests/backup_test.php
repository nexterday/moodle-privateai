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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * What learners say about AI and the settings survive backup and restore. Drafts stay behind.
 *
 * @coversNothing
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Back up a course with and without users and restore it.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1,
            'assignfeedback_privateai_guidance' => 'Look for erosion.']);
        $submission = $this->submit($assign, $learner);
        ai_log::add($assign, (int)$learner->id, 'Course assistant', 'ideas', 'Asked for topics.');
        (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(criterion::all($assign)[0]);
        // Moodle 4.5 keeps the entries with the grade.
        $assign->get_user_grade((int)$learner->id, true);
        $this->setAdminUser();
        $course = $assign->get_course();
        foreach ([true, false] as $withusers) {
            $bc = new \backup_controller(
                \backup::TYPE_1COURSE,
                $course->id,
                \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id
            );
            $bc->get_plan()->get_setting('users')->set_value($withusers);
            $bc->execute_plan();
            $file = $bc->get_results()['backup_destination'];
            $bc->destroy();
            $backupid = 'apai' . (int)$withusers . random_string(8);
            $file->extract_to_pathname(
                get_file_packer('application/vnd.moodle.backup'),
                make_backup_temp_directory($backupid)
            );
            $newid = \restore_dbops::create_new_course('Restored', 'RESTORED' . (int)$withusers, $course->category);
            $rc = new \restore_controller(
                $backupid,
                $newid,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id,
                \backup::TARGET_NEW_COURSE
            );
            $rc->get_plan()->get_setting('users')->set_value($withusers);
            $this->assertTrue($rc->execute_precheck());
            $rc->execute_plan();
            $rc->destroy();
            $cms = get_fast_modinfo($newid)->get_instances_of('assign');
            $new = gate::assign((int)reset($cms)->id);
            $this->assertSame('Look for erosion.', gate::plugin($new)->get_config('guidance'));
            $entries = array_values(ai_log::entries((int)$new->get_instance()->id, [(int)$learner->id]));
            $this->assertSame($withusers ? ['Asked for topics.'] : [], array_column($entries, 'note'));
            $this->assertSame(1, $DB->count_records(drafts::TABLE));
        }
    }
}
