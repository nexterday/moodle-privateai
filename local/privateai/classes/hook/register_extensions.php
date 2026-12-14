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

namespace local_privateai\hook;

use local_privateai\job\handler_interface;
use local_privateai\source\provider_interface;
use local_privateai\tool\tool_interface;

/**
 * Lets other plugins add content extractors, live tools and background job handlers.
 *
 * Register a listener in your plugin's db/hooks.php:
 *
 *     $callbacks = [[
 *         'hook' => \local_privateai\hook\register_extensions::class,
 *         'callback' => [\mod_example\privateai::class, 'register'],
 *     ]];
 *
 * and call add_client(), add_source_provider(), add_tool() or add_job_handler() on the hook.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Register Private AI source providers, live tools and background job handlers')]
#[\core\attribute\tags('local_privateai', 'ai')]
final class register_extensions {
    /** @var self|null Dispatched instance for this request. */
    private static ?self $instance = null;

    /** @var provider_interface[] Source providers. */
    private array $providers = [];

    /** @var tool_interface[] Tools. */
    private array $tools = [];

    /** @var handler_interface[] Job handlers by job type. */
    private array $handlers = [];

    /** @var array Client plugins by component. */
    private array $clients = [];

    /**
     * Dispatch the hook once per request and return the result.
     *
     * @return self
     */
    public static function dispatch_once(): self {
        if (self::$instance === null) {
            $hook = new self();
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$instance = $hook;
        }
        return self::$instance;
    }

    /**
     * Forget the dispatched instance (tests).
     */
    public static function reset(): void {
        self::$instance = null;
    }

    /**
     * Add a content extractor.
     *
     * @param provider_interface $provider Provider.
     */
    public function add_source_provider(provider_interface $provider): void {
        $this->providers[] = $provider;
    }

    /**
     * Add a live tool the model may call.
     *
     * @param tool_interface $tool Tool.
     */
    public function add_tool(tool_interface $tool): void {
        $this->tools[] = $tool;
    }

    /**
     * Add a handler for a background job type.
     *
     * @param string $jobtype Job type; prefix it with your component.
     * @param handler_interface $handler Handler.
     */
    public function add_job_handler(string $jobtype, handler_interface $handler): void {
        $this->handlers[$jobtype] = $handler;
    }

    /**
     * Declare that your plugin uses the Private AI API, so administrators see it on the Connected plugins page and can
     * switch it off, route it to another backend or give it a quota.
     *
     * @param string $component Your component, for example mod_example.
     * @param string $description Short description of what the plugin does with AI.
     */
    public function add_client(string $component, string $description = ''): void {
        if (\core_component::normalize_componentname($component) === $component) {
            $this->clients[$component] = $description;
        }
    }

    /**
     * Registered clients.
     *
     * @return array Description by component.
     */
    public function get_clients(): array {
        return $this->clients;
    }

    /**
     * Registered providers.
     *
     * @return provider_interface[]
     */
    public function get_source_providers(): array {
        return $this->providers;
    }

    /**
     * Registered tools.
     *
     * @return tool_interface[]
     */
    public function get_tools(): array {
        return $this->tools;
    }

    /**
     * Registered job handlers.
     *
     * @return handler_interface[]
     */
    public function get_job_handlers(): array {
        return $this->handlers;
    }
}
