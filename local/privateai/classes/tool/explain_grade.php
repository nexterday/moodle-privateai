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

namespace local_privateai\tool;

use local_privateai\context_collector;
use local_privateai\local\calculation;
use local_privateai\local\desk\places;
use local_privateai\local\grade_breakdown;
use local_privateai\local\stated_facts;

/**
 * Shows how a course total comes about. The model never gets the grades, because the card answers the question alone.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class explain_grade extends calculation_base {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = 'explain';

    #[\Override]
    public function get_name(): string {
        return 'explain_grade';
    }

    #[\Override]
    public function get_description(): string {
        return 'Show the user how their course total comes about: the parts, their weight and what each adds. Always use this for '
            . '"why is my total 64?" or "how is my grade calculated?".';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => ['course' => ['type' => 'string', 'description' => 'Name of the course, if the user names one']],
        ];
    }

    #[\Override]
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation {
        $courseids = array_filter(
            context_collector::resolve_scope($userid, $courseid),
            static fn(int $id): bool => $id !== (int)SITEID && grade_breakdown::is_open($id, $userid)
        );
        $names = [];
        foreach ($courseids as $id) {
            $names[$id] = format_string(get_course($id)->fullname, true, ['context' => \context_course::instance($id)]);
        }
        if (count($names) > 1) {
            $names = places::best((string)($arguments['course'] ?? ''), $names);
        }
        if (!$names) {
            $card = $this->impossible(get_string('calc:nogrades', 'local_privateai'));
            $card->isowndata = true;
            return $card;
        }
        if (count($names) > 1) {
            $card = $this->impossible(get_string('why:whichcourse', 'local_privateai', implode(', ', $names)));
            $card->isowndata = true;
            return $card;
        }
        return $this->card((int)array_key_first($names), $userid);
    }

    /**
     * The explanation for one course.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return calculation
     */
    public function card(int $courseid, int $userid): calculation {
        $name = format_string(get_course($courseid)->fullname, true, ['context' => \context_course::instance($courseid)]);
        $breakdown = grade_breakdown::for_learner($courseid, $userid);
        $card = $breakdown
            ? $this->done(get_string('why:total', 'local_privateai', (object)['course' => $name,
                'total' => $breakdown->get_total()]), $breakdown->get_rows())
            : $this->impossible(get_string('why:cannot', 'local_privateai', $name));
        $card->isowndata = true;
        $url = new \moodle_url('/grade/report/user/index.php', ['id' => $courseid]);
        return $card->from(get_string('calc:report', 'local_privateai'), '', $url->out(false));
    }
}
