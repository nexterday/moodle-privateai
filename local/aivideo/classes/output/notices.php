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

namespace local_aivideo\output;

use core\output\notification;
use local_privateai\api;

/**
 * Says why Private AI cannot help right now: it is switched off or resting, or the engine is missing.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notices {
    /**
     * The notice for a place.
     *
     * @param \context $context Place.
     * @param string $task Task of the engine that is needed here, empty for none.
     * @return string HTML, empty when everything is ready.
     */
    public static function html(\context $context, string $task = ''): string {
        $engine = $task === '' ? ['ready' => true] : api::get_engine_state($task);
        $policy = api::get_policy_state($context);
        $message = match (true) {
            !api::is_available() => get_string('notice:off', 'local_aivideo'),
            !$engine['ready'] => $engine['message'],
            $policy['resting'] => $policy['message'],
            default => '',
        };
        return self::explain($message, $task);
    }

    /**
     * A notice with a message. When the engine is the reason, people who can connect one get a link to the page for it.
     *
     * @param string $message Message, may be empty.
     * @param string $task Task of the engine that is needed here, empty for none.
     * @return string HTML, empty without a message.
     */
    public static function explain(string $message, string $task = ''): string {
        global $OUTPUT;
        if ($message === '') {
            return '';
        }
        $engine = $task === '' ? ['ready' => true] : api::get_engine_state($task);
        if (!$engine['ready'] && $engine['url'] && $message === $engine['message']) {
            $label = get_string('notice:connections', 'local_aivideo');
            $message .= ' ' . \html_writer::link($engine['url'], $label, ['class' => 'alert-link']);
        }
        return $OUTPUT->notification($message, notification::NOTIFY_INFO, false);
    }
}
