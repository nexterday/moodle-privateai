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

/**
 * Writes the package list for Composer from the zips of the releases.
 *
 * Usage: php bin/composer-packages.php <folder with one folder per tag, holding the zips> <target file>
 *
 * The workflow "Documentation site" runs it and puts the list on the website of the guides.
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    fwrite(STDERR, "Usage: php bin/composer-packages.php <folder of the releases> <target file>\n");
    exit(1);
}

$repository = 'https://github.com/nexterday/moodle-privateai';
$suite = 'nexterday/moodle-privateai-suite';
$packages = [];

foreach (glob($argv[1] . '/v*', GLOB_ONLYDIR) as $folder) {
    $tag = basename($folder);
    $release = substr($tag, 1);
    $common = ['version' => $release, 'license' => ['GPL-3.0-or-later'], 'homepage' => $repository,
        'authors' => [['name' => 'Nexterday', 'homepage' => 'https://github.com/nexterday']]];
    $all = [];
    foreach (glob("$folder/*.zip") as $file) {
        if (str_starts_with(basename($file), 'moodle-privateai-suite')) {
            continue;
        }
        $zip = new ZipArchive();
        $zip->open($file) === true || throw new RuntimeException("$file cannot be opened");
        $path = strstr($zip->getNameIndex(0), '/', true);
        $code = (string)$zip->getFromName("$path/version.php");
        $zip->close();
        if (!preg_match("/^\\\$plugin->component\s*=\s*'([a-z]+)_([a-z0-9_]+)'/m", $code, $component)) {
            throw new RuntimeException("$file holds no plugin");
        }
        preg_match('/^\$plugin->requires\s*=\s*(\d+)/m', $code, $requires);
        preg_match('/^\$plugin->dependencies\s*=\s*\[(.*?)\];/ms', $code, $needs);
        preg_match_all("/'([a-z0-9_]+)'\s*=>/", $needs[1] ?? '', $needs);
        $name = "nexterday/moodle-$component[1]_$component[2]";
        // All plugins of a release belong together, so they need each other in the same version.
        $packages[$name][$release] = ['name' => $name] + $common + [
            'description' => "Private AI for Moodle: $component[1]_$component[2]",
            'type' => "moodle-$component[1]",
            'extra' => ['installer-name' => $component[2]],
            'require' => (object)array_fill_keys(array_map(fn($need) => "nexterday/moodle-$need", $needs[1]), $release),
            'conflict' => ['moodle/moodle' => (int)$requires[1] >= 2025041400 ? '<5.0' : '<4.5'],
            'dist' => [
                'type' => 'zip',
                'url' => "$repository/releases/download/$tag/" . rawurlencode(basename($file)),
                'shasum' => sha1_file($file),
            ],
        ];
        $all[$name] = $release;
    }
    if ($all) {
        $packages[$suite][$release] = ['name' => $suite] + $common + [
            'description' => 'Private AI for Moodle: all plugins',
            'type' => 'metapackage',
            'require' => $all,
            'conflict' => ['moodle/moodle' => '<5.0'],
        ];
    }
}

$packages || throw new RuntimeException('No release found');
ksort($packages);
file_put_contents($argv[2], json_encode(['packages' => $packages], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo count($packages) . " packages written.\n";
