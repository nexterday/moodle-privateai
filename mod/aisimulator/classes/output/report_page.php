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

namespace mod_aisimulator\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\results;
use mod_aisimulator\local\simulation;

/**
 * Attempts of learners for graders. Those that wait for a teacher come first.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_page implements renderable, templatable {
    /** @var int Attempts on one page. */
    private const PER_PAGE = 50;

    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param int $page Page, starting at 0.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var int Page. */
        private readonly int $page,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $DB;
        [$from, $params] = self::conditions($this->simulation);
        $count = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $records = $DB->get_records_sql(
            "SELECT a.*, $names $from
          ORDER BY CASE WHEN a.state = :assessed THEN 0 WHEN a.state = :submitted THEN 1 ELSE 2 END, u.lastname, u.firstname,
                   a.userid, a.attempt",
            $params + ['assessed' => attempts::ASSESSED, 'submitted' => attempts::SUBMITTED],
            $this->page * self::PER_PAGE,
            self::PER_PAGE
        );
        $url = new \moodle_url('/mod/aisimulator/report.php', ['id' => $this->simulation->cm->id]);
        return [
            'hasrows' => (bool)$records,
            'isgraded' => $this->simulation->is_graded(),
            'rows' => array_map($this->row(...), array_values($records)),
            'paging' => $output->render(new \core\output\paging_bar($count, $this->page, self::PER_PAGE, $url)),
        ];
    }

    /**
     * How many attempts wait for the current user.
     *
     * @param simulation $simulation Simulation.
     * @return int
     */
    public static function count_waiting(simulation $simulation): int {
        global $DB;
        [$from, $params] = self::conditions($simulation);
        return $DB->count_records_sql(
            "SELECT COUNT(1) $from AND a.state = :assessed",
            $params + ['assessed' => attempts::ASSESSED]
        );
    }

    /**
     * Which attempts the current user may see.
     *
     * @param simulation $simulation Simulation.
     * @return array SQL from the tables on, and parameters.
     */
    private static function conditions(simulation $simulation): array {
        $cm = $simulation->cm;
        $from = 'FROM {' . attempts::TABLE . '} a JOIN {user} u ON u.id = a.userid
                WHERE a.aisimulator = :id AND a.preview = 0 AND u.deleted = 0';
        $params = ['id' => $simulation->record->id];
        $group = (int)groups_get_activity_group($cm, true);
        if ($group) {
            $from .= ' AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = a.userid AND gm.groupid = :groupid)';
            $params['groupid'] = $group;
        } else if (
            (int)groups_get_activity_groupmode($cm) === SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $simulation->context)
        ) {
            // A teacher without a group has no learners in separate groups.
            $from .= ' AND 1 = 0';
        }
        return [$from, $params];
    }

    /**
     * One attempt.
     *
     * @param \stdClass $record Attempt with the names of the learner.
     * @return array
     */
    private function row(\stdClass $record): array {
        $attempt = attempts::cast($record);
        $isreleased = $attempt->state === attempts::RELEASED;
        $suggested = $attempt->state === attempts::ASSESSED && $attempt->assessment ? results::percent($attempt->assessment) : null;
        return [
            'learner' => fullname($attempt),
            'attempt' => $attempt->attempt,
            'url' => (new \moodle_url('/mod/aisimulator/review.php', ['id' => $attempt->id]))->out(false),
            'state' => get_string('state:' . $attempt->state, 'mod_aisimulator'),
            'needsteacher' => $attempt->state === attempts::ASSESSED,
            'time' => $attempt->timesubmitted ? userdate($attempt->timesubmitted) : '',
            'percent' => $isreleased ? transcript::percent($attempt->finalpercent) : '',
            'suggested' => $this->simulation->is_graded() ? transcript::percent($suggested) : '',
        ];
    }
}
