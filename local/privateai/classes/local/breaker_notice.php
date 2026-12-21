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

namespace local_privateai\local;

/**
 * Describes breakers for staff: the notice on every page and the cards of the safety controls page.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class breaker_notice {
    /**
     * Notice for the current user.
     *
     * @param \context $context Page context.
     * @return array|null Context for local_privateai/breaker_notice, null when nothing is on or the user is not staff.
     */
    public static function export(\context $context): ?array {
        $items = [];
        foreach (policy::BREAKERS as $breaker) {
            $state = policy::get($breaker);
            if ($state['on']) {
                $items[] = ['name' => get_string('breaker_' . $breaker, 'local_privateai'), 'summary' => self::summary($state),
                    'reason' => $state['reason']];
            }
        }
        if (!$items || !self::is_staff($context)) {
            return null;
        }
        $canmanage = has_capability('local/privateai:breakers', \context_system::instance());
        return [
            'items' => $items,
            'manageurl' => $canmanage ? (new \moodle_url('/local/privateai/breakers.php'))->out(false) : '',
        ];
    }

    /**
     * When and where a breaker applies, in one or two sentences.
     *
     * @param array $state State from policy::get().
     * @return string
     */
    public static function summary(array $state): string {
        $c = 'local_privateai';
        $parts = [];
        if (!$state['active']) {
            $parts[] = get_string('breaker:startsat', $c, userdate($state['from']));
        }
        $parts[] = $state['until'] ? get_string('breaker:endsat', $c, userdate($state['until']))
            : get_string('breaker:endsmanually', $c);
        if ($state['breaker'] === policy::LOCKDOWN) {
            $parts[] = get_string('breaker:scopeis_' . $state['scope'], $c);
            $parts[] = get_string($state['teachers'] ? 'breaker:teacherskeep' : 'breaker:everyone', $c);
        }
        return implode(' ', $parts);
    }

    /**
     * Whether the current user should know about breakers. Teachers count wherever they are on the site.
     *
     * @param \context $context Page context.
     * @return bool
     */
    private static function is_staff(\context $context): bool {
        global $USER;
        if (has_any_capability(['local/privateai:breakers', 'local/privateai:manage'], \context_system::instance())) {
            return true;
        }
        if ($context->get_course_context(false) && has_capability('local/privateai:useteachertools', $context)) {
            return true;
        }
        $cache = \cache::make('local_privateai', 'staff');
        $staff = $cache->get((int)$USER->id);
        if ($staff === false) {
            $courses = get_user_capability_course('local/privateai:useteachertools', (int)$USER->id, true, '', '', 1);
            $staff = $courses ? 1 : 0;
            $cache->set((int)$USER->id, $staff);
        }
        return (bool)$staff;
    }
}
