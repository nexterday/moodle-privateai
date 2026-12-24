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

namespace local_privateai\library;

/**
 * Repositories that are known to work, with a small collection to start with.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class presets {
    /**
     * @var array Settings by preset. "licensedonly" follows the terms of each repository: EPFL releases all metadata under
     * CC0, ETH Zurich does the same except for descriptions, which keep the licence of their paper.
     */
    public const ALL = [
        'epfl' => ['url' => 'https://infoscience.epfl.ch/server/oai/openaire4', 'format' => 'oai_openaire',
            'set' => 'col_20.500.14299_5', 'licensedonly' => 0],
        'eth' => ['url' => 'https://www.research-collection.ethz.ch/server/oai/request', 'format' => 'oai_dc',
            'set' => 'com_20.500.11850_20', 'licensedonly' => 1],
    ];

    /** @var string[] Formats Private AI can read, best first. Every repository offers the last one. */
    public const FORMATS = ['oai_openaire', 'oai_dc'];

    /**
     * A new connection to a repository, with what the repository says about itself.
     *
     * @param string $preset Preset, or anything else for another repository.
     * @param string $url Address of another repository.
     * @param bool $allowremote Whether a host outside the network is allowed.
     * @param string $contact Contact address the administrator wants to send, or empty.
     * @return \stdClass Connection for connections::save(), switched off.
     */
    public static function discover(string $preset, string $url, bool $allowremote, string $contact): \stdClass {
        $known = self::ALL[$preset] ?? ['url' => trim($url), 'format' => '', 'set' => '', 'licensedonly' => 1];
        $connection = (object)['name' => '', 'kind' => 'source', 'driver' => 'oaipmh', 'enabled' => 0,
            'allowremote' => (int)$allowremote, 'config' => ['url' => $known['url'], 'contact' => $contact]];
        $client = new client($connection);
        $about = $client->identify();
        $formats = array_values(array_intersect(self::FORMATS, $client->formats()));
        if (!$formats) {
            throw new \moodle_exception('error:libraryformat', 'local_privateai');
        }
        $sets = $client->sets();
        $connection->name = $about['name'] ?: \local_privateai\backend\base::host_of($known['url']);
        $connection->config += [
            'sets' => $sets,
            'formats' => $formats,
            'granularity' => $about['granularity'],
            'deletions' => $about['deletions'],
            'format' => in_array($known['format'], $formats, true) ? $known['format'] : $formats[0],
            'set' => isset($sets[$known['set']]) ? $known['set'] : '',
            'from' => 0,
        ];
        $connection->mapping = ['interval' => 168, 'topics' => '', 'yearfrom' => 0, 'yearto' => 0, 'languages' => '',
            'licences' => licences::DEFAULTS, 'licensedonly' => $known['licensedonly'], 'papertext' => 0];
        return $connection;
    }
}
