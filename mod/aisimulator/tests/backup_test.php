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

namespace mod_aisimulator;

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\simulation;
use mod_aisimulator\output\transcript;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Backup and restore with and without what learners did.
 *
 * @coversNothing
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_test extends \advanced_testcase {
    use testcase_trait;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        parent::setUpBeforeClass();
    }

    /**
     * Settings always travel. Attempts travel with their learners.
     */
    public function test_backup(): void {
        $simulation = $this->simulation(['briefing' => 'She smokes.', 'level' => 'B1', 'grade' => 40, 'intro' => 'Talk to her']);
        $attempt = $this->attempt($simulation, attempts::RELEASED, ['gradedby' => $this->teacher->id]);
        foreach ([1, 0] as $withusers) {
            $copy = $this->copy((bool)$withusers);
            foreach (['briefing', 'level', 'grade', 'criteria', 'template', 'maxturns', 'intro'] as $name) {
                $this->assertSame($simulation->record->$name, $copy->record->$name, $name);
            }
            $all = attempts::of_user($copy, (int)$this->student->id);
            $this->assertCount($withusers, $all);
            if ($withusers) {
                $this->assertSame($attempt->result, $all[0]->result);
                $this->assertSame([attempts::RELEASED, 50.0, (int)$this->teacher->id], [$all[0]->state, $all[0]->finalpercent,
                    $all[0]->gradedby]);
                $texts = static fn(int $id): array => array_column(attempts::turns($id), 'turntext');
                $this->assertSame($texts($attempt->id), $texts($all[0]->id));
            }
        }
    }

    /**
     * Only pages of this site become links, whatever a backup brings.
     */
    public function test_source(): void {
        $this->assertSame('https://www.example.com/moodle/mod/page/view.php?id=5', transcript::source(['number' => 1,
            'label' => 'Page', 'url' => '/mod/page/view.php?id=5'])['url']);
        $urls = ['https://www.example.com/moodle.elsewhere.example/', 'javascript:alert(1)',
            'https://elsewhere.example/', ' javascript:x', ''];
        foreach ($urls as $url) {
            $this->assertSame('', transcript::source(['number' => 1, 'label' => 'Page', 'url' => $url])['url']);
        }
    }

    /**
     * A copy of the activity begins without attempts.
     */
    public function test_duplicate(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $simulation = $this->simulation();
        $this->attempt($simulation);
        $cm = method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($this->course)->duplicate((int)$simulation->cm->id)
            : duplicate_module($this->course, $simulation->cm);
        $copy = simulation::from_instance((int)$cm->instance);
        $this->assertSame($simulation->record->criteria, $copy->record->criteria);
        $this->assertSame([], attempts::of_user($copy, (int)$this->student->id));
    }

    /**
     * Back up the course and restore it as a new one.
     *
     * @param bool $withusers Whether to include user data.
     * @return simulation Restored simulation.
     */
    private function copy(bool $withusers): simulation {
        global $DB, $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($withusers);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $folder = 'asim' . random_string(10);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($folder));
        $courseid = \restore_dbops::create_new_course('Copy', 'COPY' . (int)$withusers, $this->course->category);
        $rc = new \restore_controller(
            $folder,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($withusers);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return simulation::from_instance((int)$DB->get_field('aisimulator', 'id', ['course' => $courseid], MUST_EXIST));
    }
}
