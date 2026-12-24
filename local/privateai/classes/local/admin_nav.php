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
 * Connects the Private AI admin pages: a shared section navigation with Mission Control first, a strip with work
 * that is still running, and a "Where to go next" block that leads on to the pages a page depends on or feeds.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class admin_nav {
    /** @var array Pages in navigation order: path, capability, title string. */
    public const PAGES = [
        'missioncontrol' => ['/local/privateai/missioncontrol.php', 'local/privateai:missioncontrol', 'mc:title'],
        'setup' => ['/local/privateai/setup.php', 'moodle/site:config', 'setup:title'],
        'breakers' => ['/local/privateai/breakers.php', 'local/privateai:breakers', 'breakers:title'],
        'xray' => ['/local/privateai/xray.php', 'local/privateai:missioncontrol', 'xray:title'],
        'models' => ['/local/privateai/models.php', 'local/privateai:manage', 'models:title'],
        'evaluation' => ['/local/privateai/evaluation.php', 'local/privateai:manage', 'eval:title'],
        'modelchange' => ['/local/privateai/modelchange.php', 'local/privateai:manage', 'change:title'],
        'connections' => ['/local/privateai/connections.php', 'moodle/site:config', 'conn:title'],
        'clients' => ['/local/privateai/clients.php', 'moodle/site:config', 'clients:title'],
        'usage' => ['/local/privateai/usage.php', 'local/privateai:manage', 'usage:title'],
        'jobs' => ['/local/privateai/jobs.php', 'local/privateai:manage', 'jobs:title'],
        'settings' => ['/local/privateai/settings_studio.php', 'moodle/site:config', 'studio:title'],
    ];

    /** @var array Pages of optional plugins, shown when these are installed: path, capability, component. */
    public const ADDONS = [
        'gateway' => ['/admin/tool/privateai_gateway/index.php', 'tool/privateai_gateway:manage', 'tool_privateai_gateway'],
        'tune' => ['/admin/tool/privateai_tune/index.php', 'tool/privateai_tune:manage', 'tool_privateai_tune'],
    ];

    /** @var array Pages each page leads on to, in the order an administrator usually needs them. */
    public const NEXT = [
        'missioncontrol' => ['setup', 'models', 'xray', 'breakers'],
        'setup' => ['evaluation', 'models', 'connections', 'settings', 'missioncontrol'],
        'breakers' => ['missioncontrol', 'xray'],
        'xray' => ['missioncontrol', 'models', 'breakers'],
        'models' => ['modelchange', 'evaluation', 'setup', 'connections', 'missioncontrol'],
        'evaluation' => ['modelchange', 'models', 'xray', 'missioncontrol'],
        'modelchange' => ['evaluation', 'models', 'missioncontrol'],
        'connections' => ['models', 'setup', 'missioncontrol'],
        'clients' => ['usage', 'connections', 'xray', 'missioncontrol'],
        'usage' => ['clients', 'models', 'missioncontrol'],
        'jobs' => ['xray', 'clients', 'missioncontrol'],
        'settings' => ['missioncontrol', 'models', 'breakers'],
        'gateway' => ['clients', 'xray', 'missioncontrol'],
        'tune' => ['evaluation', 'modelchange', 'models', 'missioncontrol'],
    ];

    /**
     * Pages the current user may open.
     *
     * @param string $current Page key of the page shown.
     * @return array List of ['key', 'url', 'label', 'current'].
     */
    public static function pages(string $current): array {
        $context = \context_system::instance();
        $list = array_map(static fn(array $page): array => [...$page, 'local_privateai'], self::PAGES);
        foreach (self::ADDONS as $key => [$path, $capability, $component]) {
            if (\core_component::get_component_directory($component)) {
                $list[$key] = [$path, $capability, 'pluginname', $component];
            }
        }
        $pages = [];
        foreach ($list as $key => [$path, $capability, $title, $component]) {
            if (!has_capability($capability, $context)) {
                continue;
            }
            $pages[$key] = [
                'key' => $key,
                'url' => (new \moodle_url($path))->out(false),
                'label' => get_string($title, $component),
                'current' => $key === $current,
            ];
        }
        return $pages;
    }

    /**
     * Context of the navigation and the strip of running work.
     *
     * @param string $current Page key.
     * @return array
     */
    public static function export_top(string $current): array {
        $work = [];
        $build = [];
        if (has_capability('local/privateai:manage', \context_system::instance())) {
            // The Model Manager shows both itself, with its buttons.
            $build = $current === 'models' ? [] : index_build::export();
            $work = $current === 'models' ? [] : self::downloads();
        }
        $hasbuild = !empty($build['active']) || !empty($build['failed']);
        return [
            'pages' => array_values(self::pages($current)),
            'hasbuild' => $hasbuild,
            'build' => $build,
            'downloads' => $work,
            'haswork' => $hasbuild || $work,
        ];
    }

    /**
     * Context of the "Where to go next" block.
     *
     * @param string $current Page key.
     * @return array
     */
    public static function export_next(string $current): array {
        $pages = self::pages($current);
        $next = [];
        foreach (self::NEXT[$current] ?? ['missioncontrol'] as $key) {
            if (isset($pages[$key])) {
                $next[] = $pages[$key] + ['about' => get_string('nav:about_' . $key, 'local_privateai')];
            }
        }
        return ['next' => $next, 'hasnext' => (bool)$next];
    }

    /**
     * Navigation and running work, for the top of a page.
     *
     * @param string $current Page key.
     * @return string HTML.
     */
    public static function top(string $current): string {
        global $OUTPUT, $PAGE;
        $data = self::export_top($current);
        if ($data['haswork']) {
            $PAGE->requires->js_call_amd('local_privateai/models', 'init');
        }
        return $OUTPUT->render_from_template('local_privateai/admin_nav', $data);
    }

    /**
     * "Where to go next", for the end of a page.
     *
     * @param string $current Page key.
     * @return string HTML.
     */
    public static function bottom(string $current): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_privateai/admin_next', self::export_next($current));
    }

    /**
     * Model downloads that are not finished, on every AI server.
     *
     * @return array List of model_manager::export() results.
     */
    private static function downloads(): array {
        $downloads = [];
        foreach (array_keys(model_manager::servers()) as $connectionid) {
            foreach (model_manager::operations((int)$connectionid) as $operation) {
                if (model_manager::is_active($operation)) {
                    $downloads[] = model_manager::export($operation);
                }
            }
        }
        return $downloads;
    }
}
