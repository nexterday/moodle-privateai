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

namespace local_aitranslate\task;

use local_aitranslate\local\material;
use local_aitranslate\local\materials;
use local_aitranslate\local\messenger;
use local_aitranslate\local\translations;
use local_aitranslate\local\translator;
use local_privateai\api;
use local_privateai\policy_exception;
use local_privateai\server_exception;

/**
 * Translates one text in the background, or at night when Night-Shift is on.
 *
 * Custom data: itemid.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class translate_item extends \core\task\adhoc_task {
    /** @var int Tries before a text is given up. */
    private const MAX_ATTEMPTS = 3;

    /** @var int Wait after an error, or while AI rests. */
    private const DELAY = 10 * MINSECS;

    /** @var int How long one run lasts before it lets others go first. */
    private const TIME = 5 * MINSECS;

    /**
     * Queue the work on a text.
     *
     * @param int $itemid Translation.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $itemid, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['itemid' => $itemid]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:translate', translations::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        $item = translations::by_id((int)$this->get_custom_data()->itemid);
        if (!$item || $item->status !== translations::QUEUED) {
            return;
        }
        $material = self::material($item);
        if (!$material) {
            translations::forget(['id' => (int)$item->id]);
            return;
        }
        $context = $material->cm->context;
        if (!api::may_run($this, ['userid' => (int)$item->userid, 'context' => $context, 'heavy' => 'translation'])) {
            return;
        }
        try {
            if (!translator::work($item, $material, time() + self::TIME)) {
                self::queue((int)$item->id);
                return;
            }
            translations::update($item, ['status' => translations::DRAFT, 'error' => null, 'timemodified' => time()]);
        } catch (policy_exception) {
            self::queue((int)$item->id, self::DELAY);
            return;
        } catch (\Throwable $e) {
            mtrace('local_aitranslate: translation ' . $item->id . ' failed: ' . server_exception::detail_of($e));
            $attempts = $item->attempts + 1;
            if ($attempts < self::MAX_ATTEMPTS) {
                translations::update($item, ['attempts' => $attempts]);
                self::queue((int)$item->id, self::DELAY);
                return;
            }
            translations::update($item, ['attempts' => $attempts, 'status' => translations::FAILED, 'timemodified' => time(),
                'error' => \core_text::substr(server_exception::message_for_user($e), 0, 1000)]);
        }
        messenger::finished($item);
    }

    /**
     * Original of a translation.
     *
     * @param \stdClass $item Translation.
     * @return material|null Null when it is gone.
     */
    private static function material(\stdClass $item): ?material {
        $cm = get_fast_modinfo((int)$item->courseid)->get_cms()[(int)$item->cmid] ?? null;
        return $cm && !$cm->deletioninprogress ? materials::get($cm, (int)$item->partid) : null;
    }
}
