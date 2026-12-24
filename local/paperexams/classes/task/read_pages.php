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
use local_paperexams\local\reader;
use local_privateai\api;
use local_privateai\policy_exception;

/**
 * Has the pages of an exam read, or at night when Night-Shift is on.
 *
 * Custom data: cmid, userid and outside (whether the user knew that pages leave the servers of the institution).
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_pages extends \core\task\adhoc_task {
    /** @var int How long one run lasts before it lets others go first. */
    private const TIME = 5 * MINSECS;

    /** @var int Wait while AI rests. */
    private const DELAY = 10 * MINSECS;

    /**
     * Queue the work on an exam.
     *
     * @param int $cmid Assignment.
     * @param int $userid Who asks for it.
     * @param bool $outside Whether this user agreed that pages leave the servers of the institution.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $cmid, int $userid, bool $outside, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['cmid' => $cmid, 'userid' => $userid, 'outside' => (int)$outside]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:read', exam::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $data = array_map('intval', (array)$this->get_custom_data());
        ['cmid' => $cmid, 'userid' => $userid] = $data;
        $outside = !empty($data['outside']);
        if (!$DB->record_exists('course_modules', ['id' => $cmid, 'deletioninprogress' => 0])) {
            return;
        }
        $exam = exam::open($cmid);
        if (
            !$exam->record || !$exam->may_manage($userid) || reader::obstacle($exam)['message'] !== ''
                || (!$outside && reader::sends_outside())
        ) {
            // The model may have changed since somebody agreed. The pages are offered to be read again, or can be sorted by hand.
            $DB->set_field(pages::TABLE, 'state', pages::UNREAD, ['cmid' => $cmid, 'state' => pages::WAITING]);
            return;
        }
        if (!api::may_run($this, ['userid' => $userid, 'context' => $exam->context, 'heavy' => 'ocr'])) {
            return;
        }
        $lock = \core\lock\lock_config::get_lock_factory(exam::COMPONENT)->get_lock("read$cmid", 0);
        if (!$lock) {
            // Another task is reading. It may be past the pages that came with this one.
            self::queue($cmid, $userid, $outside, MINSECS);
            return;
        }
        try {
            if (!reader::work($exam, $userid, time() + self::TIME)) {
                self::queue($cmid, $userid, $outside);
            }
        } catch (policy_exception) {
            self::queue($cmid, $userid, $outside, self::DELAY);
        } finally {
            $lock->release();
        }
    }
}
