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

namespace tool_privateai_gateway;

use local_privateai\hook\register_extensions;
use tool_privateai_gateway\local\keys;

/**
 * Hook callbacks of the campus gateway.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Introduce the plugin to the hub, so administrators can switch it off and choose its AI server there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(keys::COMPONENT, get_string('client:about', keys::COMPONENT));
    }
}
