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

namespace mod_aisimulator\task;

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\speech;

/**
 * Hands in what was left open when the time was over, and makes sure every attempt is assessed.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class maintain extends \core\task\scheduled_task {
    /** @var int From this age on, an attempt without a waiting task is queued again, for example after a restore. */
    private const LOST = 6 * HOURSECS;

    #[\Override]
    public function get_name(): string {
        return get_string('task:maintain', 'mod_aisimulator');
    }

    #[\Override]
    public function execute(): void {
        mtrace('mod_aisimulator: ' . attempts::submit_overdue() . ' attempts handed in after the end.');
        mtrace('mod_aisimulator: ' . self::queue_lost() . ' assessments queued again.');
        speech::clean_up();
    }

    /**
     * Queue attempts that wait for an assessment nobody works on.
     *
     * @return int How many.
     */
    private static function queue_lost(): int {
        global $DB;
        $ids = $DB->get_fieldset_select(
            attempts::TABLE,
            'id',
            'state = :state AND timemodified < :before',
            ['state' => attempts::SUBMITTED, 'before' => attempts::now() - self::LOST]
        );
        if (!$ids) {
            return 0;
        }
        $queued = array_map(
            static fn(\core\task\adhoc_task $task): int => (int)($task->get_custom_data()->id ?? 0),
            \core\task\manager::get_adhoc_tasks(assess_attempt::class)
        );
        $lost = array_diff(array_map('intval', $ids), $queued);
        array_walk($lost, static fn(int $id) => assess_attempt::queue($id));
        return count($lost);
    }
}
