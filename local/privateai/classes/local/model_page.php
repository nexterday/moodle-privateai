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

use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\ollama_client;

/**
 * Content of the Model Manager page.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_page {
    /**
     * Context for the template local_privateai/models_list.
     *
     * @param int $connectionid Ollama connection, 0 for the main AI server.
     * @return array
     */
    public static function export(int $connectionid): array {
        $operations = array_map([model_manager::class, 'export'], model_manager::operations($connectionid));
        $data = ['build' => index_build::export(), 'operations' => $operations, 'hasoperations' => (bool)$operations];
        try {
            $client = model_manager::client($connectionid);
            $installed = $client->installed_models();
        } catch (\Throwable $e) {
            return $data + ['error' => diagnostics::explain($e)];
        }
        $pulling = array_column(array_filter($operations, fn($o): bool => $o['active']), 'model');
        $names = array_map(fn(array $model): string => model_manager::short_name($model['name']), $installed);
        $rows = array_map(fn(array $model): array => self::installed_row($model, $connectionid), $installed);
        return $data + [
            'error' => '',
            'installed' => $rows,
            'hasinstalled' => (bool)$rows,
            'groups' => self::groups(array_merge($names, $pulling), self::hardware($client)),
        ];
    }

    /**
     * One installed model.
     *
     * @param array $model From ollama_client::installed_models().
     * @param int $connectionid Server.
     * @return array
     */
    private static function installed_row(array $model, int $connectionid): array {
        $c = 'local_privateai';
        $name = model_manager::short_name($model['name']);
        $uses = model_manager::uses($name, $connectionid);
        $choices = array_diff(model_catalogue::purposes($name, $model['family']), $uses);
        return [
            'name' => $name,
            'about' => self::about($name),
            'size' => $model['size'] ? display_size($model['size']) : '',
            'uses' => array_map(fn(string $purpose): string => get_string('models:used_' . $purpose, $c), $uses),
            'choices' => array_map(fn(string $purpose): array => ['purpose' => $purpose, 'name' => $name,
                'label' => get_string('models:use_' . $purpose, $c)], array_values($choices)),
            'removable' => !model_manager::is_needed($name, $connectionid),
            'kept' => !$uses && model_change::keeps($name, $connectionid),
        ];
    }

    /**
     * Models of the catalogue that are not on the server, by purpose.
     *
     * @param string[] $skip Models that are there or on their way.
     * @param array $hardware Keys memory, gpu and profile.
     * @return array[]
     */
    private static function groups(array $skip, array $hardware): array {
        $c = 'local_privateai';
        $recommended = diagnostics::PROFILES[$hardware['profile']] ?? [];
        $groups = [];
        foreach (factory::PURPOSES as $purpose) {
            $models = [];
            foreach (model_catalogue::MODELS as $name => $entry) {
                if ($entry['purposes'][0] !== $purpose || in_array($name, $skip, true)) {
                    continue;
                }
                $models[] = [
                    'name' => $name,
                    'size' => display_size($entry['size'] * 1000 * 1000),
                    'memory' => $entry['memory'] ? get_string('models:memory', $c, $entry['memory'])
                        : get_string('models:needsgpu', $c),
                    'licence' => $entry['licence'],
                    'about' => self::about($name),
                    'tags' => array_map(fn(string $tag): string => get_string('modeltag:' . $tag, $c), $entry['tags']),
                    'recommended' => ($recommended[$purpose . 'model'] ?? '') === $name,
                    'toolarge' => model_catalogue::is_too_large($entry, $hardware['memory'], $hardware['gpu']),
                ];
            }
            // The recommended model first, then those that fit, each by size.
            $rank = fn(array $model): array => [!$model['recommended'], $model['toolarge']];
            usort($models, fn(array $a, array $b): int => $rank($a) <=> $rank($b));
            $groups[] = ['title' => get_string('models:group_' . $purpose, $c), 'about' => get_string('models:group_' . $purpose
                . '_desc', $c), 'models' => $models, 'hasmodels' => (bool)$models];
        }
        return $groups;
    }

    /**
     * What a model is good for, in plain words.
     *
     * @param string $name Model.
     * @return string Empty for models outside the catalogue.
     */
    public static function about(string $name): string {
        $key = 'modelabout:' . model_manager::short_name($name);
        return get_string_manager()->string_exists($key, 'local_privateai') ? get_string($key, 'local_privateai') : '';
    }

    /**
     * What is known about the hardware of an AI server.
     *
     * @param ollama_client $client Server.
     * @return array Keys memory (GB, 0 when unknown), gpu and profile.
     */
    private static function hardware(ollama_client $client): array {
        try {
            $gpu = $client->uses_gpu();
        } catch (\Throwable $e) {
            $gpu = false;
        }
        // Only the memory of this server can be read, so nothing is said about AI servers elsewhere.
        $hardware = $client->is_on_this_host() ? (new detector())->hardware() : ['cores' => 0, 'memory' => 0];
        return ['memory' => $hardware['memory'], 'gpu' => $gpu, 'profile' => (string)config::get('profile', '')
            ?: detector::recommend($hardware, [['gpu' => $gpu]])];
    }
}
