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

namespace local_paperexams\task;

use local_paperexams\local\exam;
use local_paperexams\local\pages;
use local_paperexams\local\stack;

/**
 * Takes an uploaded scan apart.
 *
 * Custom data: stackid.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_stack extends \core\task\adhoc_task {
    /**
     * Queue the work on a scan.
     *
     * @param int $stackid Scan.
     * @param int $userid Who uploaded it.
     */
    public static function queue(int $stackid, int $userid): void {
        $task = new self();
        $task->set_custom_data(['stackid' => $stackid, 'userid' => $userid]);
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:import', exam::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $userid = (int)$this->get_custom_data()->userid;
        $stack = $DB->get_record(pages::STACKS, ['id' => (int)$this->get_custom_data()->stackid, 'state' => 0]);
        if (!$stack || !$DB->record_exists('course_modules', ['id' => $stack->cmid, 'deletioninprogress' => 0])) {
            return;
        }
        $exam = exam::open((int)$stack->cmid);
        try {
            if (!$exam->record || !$exam->may_manage($userid)) {
                throw new \moodle_exception('nopermissions', 'error', '', get_string('paperexams:manage', exam::COMPONENT));
            }
            stack::import($exam, $stack);
        } catch (\Throwable $e) {
            mtrace('local_paperexams: scan ' . $stack->id . ' failed: ' . $e->getMessage());
            pages::delete($exam, $DB->get_fieldset_select(pages::TABLE, 'id', 'stackid = ?', [$stack->id]));
            $DB->set_field(pages::STACKS, 'state', 2, ['id' => $stack->id]);
            return;
        }
        if ($stack->reading) {
            read_pages::queue((int)$stack->cmid, $userid, (int)$stack->reading === stack::OUTSIDE);
        }
    }
}
