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

use local_privateai\form\breaker_form;

/**
 * The breaker deck: the three site-wide breakers as switch cards, shared by the Safety controls page and Mission Control.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class breaker_deck {
    /**
     * Handle a click on a card and come back to the page. Returns when there was none.
     *
     * Needs local/privateai:breakers, which the caller checks.
     *
     * @param \moodle_url $url Page.
     */
    public static function handle(\moodle_url $url): void {
        $c = 'local_privateai';
        $action = optional_param('breakeraction', '', PARAM_ALPHA);
        if ($action === '') {
            return;
        }
        require_sesskey();
        $breaker = required_param('breaker', PARAM_ALPHA);
        if ($action === 'off') {
            policy::set($breaker, false);
            redirect($url, get_string('breaker:turnedoff', $c), null, \core\output\notification::NOTIFY_SUCCESS);
        }
        if ($action === 'undo') {
            policy::undo($breaker);
            redirect($url, get_string('breaker:undone', $c), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    }

    /**
     * Cards of the breakers. A submitted form switches its breaker on and comes back to the page.
     *
     * @param \moodle_url $url Page.
     * @param bool $canchange Whether the user may switch breakers; otherwise the cards only show the state.
     * @return array List of cards for local_privateai/breaker_card.
     */
    public static function cards(\moodle_url $url, bool $canchange): array {
        global $OUTPUT;
        $c = 'local_privateai';
        $cards = [];
        foreach (policy::BREAKERS as $breaker) {
            $state = policy::get($breaker);
            $form = null;
            if ($canchange) {
                // Three forms share the page, so their element ids have to differ.
                $form = new breaker_form($url, ['state' => $state], 'post', '', ['data-random-ids' => 1]);
                if ($data = $form->get_data()) {
                    policy::set($breaker, true, (array)$data);
                    redirect($url, get_string('breaker:turnedon', $c), null, \core\output\notification::NOTIFY_SUCCESS);
                }
            }
            $user = $state['by'] ? \core_user::get_user($state['by']) : null;
            $cards[] = [
                'breaker' => $breaker,
                'name' => get_string('breaker_' . $breaker, $c),
                'help' => $OUTPUT->help_icon('breaker_' . $breaker, $c),
                'what' => get_string('breaker_' . $breaker . '_what', $c),
                'why' => get_string('breaker_' . $breaker . '_why', $c),
                'impact' => get_string('breaker_' . $breaker . '_impact', $c),
                'on' => $state['on'],
                'summary' => $state['on'] ? breaker_notice::summary($state) : '',
                'reason' => $state['on'] ? $state['reason'] : '',
                'changed' => $state['since'] ? get_string('breaker:changed', $c, ['time' => userdate($state['since']),
                    'user' => $user ? fullname($user) : get_string('breaker:automatic', $c)]) : '',
                'canchange' => $canchange,
                'canundo' => $canchange && policy::can_undo($breaker),
                'open' => $form && $form->is_submitted(),
                'form' => $form ? $form->render() : '',
                'sesskey' => sesskey(),
                'actionurl' => $url->out(false),
            ];
        }
        return $cards;
    }
}
