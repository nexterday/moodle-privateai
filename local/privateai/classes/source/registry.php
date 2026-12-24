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

namespace local_privateai\source;

use local_privateai\hook\register_extensions;

/**
 * Collects the built-in providers and those registered by other plugins.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var provider_interface[]|null Providers by source type, for this request. */
    private static ?array $providers = null;

    /**
     * All providers, enabled or not, keyed by source type.
     *
     * @return provider_interface[]
     */
    public static function get_all(): array {
        if (self::$providers !== null) {
            return self::$providers;
        }
        $providers = [];
        foreach (
            [new course_provider(), new intro_provider(), new page_provider(), new assign_provider(),
                new forum_provider(), new file_provider(), new companion_provider(), new grades_provider(),
                new paper_provider(), new answer_provider()] as $provider
        ) {
            $providers[$provider->get_sourcetype()] = $provider;
        }
        foreach (register_extensions::dispatch_once()->get_source_providers() as $provider) {
            $type = $provider->get_sourcetype();
            if (isset($providers[$type]) || \core_text::strlen($type) > 40 || $type === '') {
                debugging(
                    "local_privateai: source provider '$type' skipped (duplicate or invalid source type).",
                    DEBUG_DEVELOPER
                );
                continue;
            }
            $providers[$type] = $provider;
        }
        return self::$providers = $providers;
    }

    /**
     * Enabled providers.
     *
     * @return provider_interface[]
     */
    public static function get_enabled(): array {
        return array_filter(self::get_all(), fn(provider_interface $p) => $p->is_enabled());
    }

    /**
     * Enabled providers that handle a module type.
     *
     * @param string $modname Module name.
     * @return provider_interface[]
     */
    public static function for_module(string $modname): array {
        return array_filter(self::get_enabled(), fn(provider_interface $p) => in_array($modname, $p->get_modnames(), true));
    }

    /**
     * Forget the collected providers (tests).
     */
    public static function reset(): void {
        self::$providers = null;
    }
}
