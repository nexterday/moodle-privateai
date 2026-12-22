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

namespace local_privateai;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\context_settings;
use local_privateai\local\golden_set;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Course and activity AI settings, test questions and conversations survive backup and restore.
 *
 * @coversNothing
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Back up a course and restore it into a new course, with and without user data.
     */
    public function test_backup_restore(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $cm, , $student] = $this->course_with_page();
        context_settings::save_overrides(\context_course::instance($course->id), ['tone' => 'encouraging']);
        context_settings::save_overrides(\context_module::instance($cm->id), ['defaultmode' => 'socratic']);
        golden_set::save((int)$course->id, 'What is the median?', (int)$cm->id);
        $this->pai()->create_message(['userid' => $student->id, 'courseid' => $course->id]);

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
            $backupid = 'lpai' . (int)$withusers . random_string(8);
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

            context_settings::reset();
            $newctx = \context_course::instance($newid);
            $this->assertSame('encouraging', context_settings::get_overrides((int)$newctx->id)['tone'] ?? null);
            $newcm = array_values(get_fast_modinfo($newid)->get_instances_of('page'))[0];
            $this->assertSame(
                'socratic',
                context_settings::get_overrides((int)\context_module::instance($newcm->id)->id)['defaultmode'] ?? null
            );
            [$question] = array_values(golden_set::get_all($newid));
            $this->assertSame(['What is the median?', (int)$newcm->id], [$question->question, (int)$question->cmid]);
            $this->assertSame($withusers ? 1 : 0, $DB->count_records('local_privateai_messages', ['courseid' => $newid]));
        }
    }
}
