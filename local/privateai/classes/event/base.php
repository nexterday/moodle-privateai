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

namespace local_privateai\event;

/**
 * Base class for the plugin's events.
 *
 * Events from cron and CLI carry userid 0 and other['automatic'] = true, so the log never attributes automatic
 * work to the administrator account.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /** @var string[] Keys required in other. */
    protected const REQUIRED_OTHER = [];

    /**
     * Name string key, defaults to "event" followed by the class name.
     *
     * @return string
     */
    protected static function name_key(): string {
        $parts = explode('\\', static::class);
        return 'event' . str_replace('_', '', end($parts));
    }

    #[\Override]
    public static function get_name() {
        return get_string(static::name_key(), 'local_privateai');
    }

    /**
     * Who did it, for descriptions.
     *
     * @return string
     */
    protected function actor_text(): string {
        return !empty($this->other['automatic']) || empty($this->userid)
            ? 'An automatic process'
            : "The user with id '{$this->userid}'";
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (static::REQUIRED_OTHER as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }
}
