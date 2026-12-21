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

namespace local_privateai\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\detector;

/**
 * Look at the hardware and for AI servers nearby, for the setup wizard (local_privateai_probe).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class probe extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Detect.
     *
     * @return array
     */
    public static function execute(): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        $c = 'local_privateai';
        $detector = new detector();
        $hardware = $detector->hardware();
        $servers = $detector->servers();
        $profile = detector::recommend($hardware, $servers);
        foreach ($servers as $i => $server) {
            $key = $server['status'] === detector::BLOCKED ? 'detect:blocked' : 'detect:' . $server['kind'];
            $servers[$i]['message'] = get_string($key, $c, $server)
                . ($server['gpu'] ? ' ' . get_string('detect:gpu', $c) : '');
            $servers[$i]['connecturl'] = $server['kind'] === 'openai' ? (new \moodle_url(
                '/local/privateai/connections.php',
                ['action' => 'edit', 'kind' => 'backend', 'driver' => 'openai', 'endpoint' => $server['url']]
            ))->out(false) : '';
        }
        return $hardware + [
            'message' => $hardware['memory'] ? get_string('detect:hardware', $c, $hardware) : get_string('detect:nohardware', $c),
            'profile' => $profile,
            'servers' => $servers,
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cores' => new external_value(PARAM_INT, 'Processor cores, 0 when unknown'),
            'memory' => new external_value(PARAM_INT, 'Memory in GB, 0 when unknown'),
            'message' => new external_value(PARAM_TEXT, 'Hardware in plain language'),
            'profile' => new external_value(PARAM_ALPHA, 'Recommended hardware profile, empty when unknown'),
            'servers' => new external_multiple_structure(new external_single_structure([
                'kind' => new external_value(PARAM_ALPHA, 'ollama or openai'),
                'url' => new external_value(PARAM_URL, 'Address'),
                'status' => new external_value(PARAM_ALPHA, 'ready or blocked'),
                'version' => new external_value(PARAM_TEXT, 'Version, empty when unknown'),
                'models' => new external_value(PARAM_INT, 'Number of installed models'),
                'gpu' => new external_value(PARAM_BOOL, 'Whether a loaded model uses a graphics card'),
                'message' => new external_value(PARAM_TEXT, 'Server in plain language'),
                'connecturl' => new external_value(PARAM_URL, 'Page that adds the server, empty for Ollama'),
            ])),
        ]);
    }
}
