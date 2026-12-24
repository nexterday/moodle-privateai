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

namespace mod_aisimulator\completion;

use core_completion\activity_custom_completion;
use mod_aisimulator\local\attempts;

/**
 * Completion rules: hand in an attempt, or say or write something a number of times.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $params = ['id' => $this->cm->instance, 'userid' => $this->userid];
        if ($rule === 'completionfinish') {
            $isdone = $DB->record_exists_select(
                attempts::TABLE,
                'aisimulator = :id AND userid = :userid AND preview = 0 AND state <> :open',
                $params + ['open' => attempts::OPEN]
            );
        } else {
            $isdone = $DB->count_records_sql(
                'SELECT COUNT(1)
                   FROM {' . attempts::TURNS . '} t
                   JOIN {' . attempts::TABLE . '} a ON a.id = t.attemptid
                  WHERE a.aisimulator = :id AND a.userid = :userid AND a.preview = 0 AND t.speaker = :speaker',
                $params + ['speaker' => attempts::LEARNER]
            ) >= $this->needed();
        }
        return $isdone ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * How often the learner has to say or write something.
     *
     * @return int
     */
    private function needed(): int {
        return (int)($this->cm->customdata['customcompletionrules']['completionentries'] ?? 0);
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionfinish', 'completionentries'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        return [
            'completionfinish' => get_string('completion:finish_detail', 'mod_aisimulator'),
            'completionentries' => get_string('completion:entries_detail', 'mod_aisimulator', $this->needed()),
        ];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionentries', 'completionfinish', 'completionusegrade', 'completionpassgrade'];
    }
}
