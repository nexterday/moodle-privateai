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

use local_privateai\source\connection_source;

/**
 * What an import would bring, from the first page of the list. Nothing is stored.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preview {
    /** @var int Papers shown. */
    private const SAMPLES = 5;

    /**
     * Read the first page.
     *
     * @param \stdClass $connection Connection with config and mapping, saved or not.
     * @return array Keys: total (null when the repository does not say), toolarge, read, kept, nodescription, licence, other,
     *               samples.
     */
    public static function read(\stdClass $connection): array {
        $page = (new client($connection))->records((int)($connection->config['from'] ?? 0));
        $selection = new selection($connection->mapping);
        $result = ['total' => $page['total'], 'toolarge' => (int)$page['total'] > connection_source::MAX_RECORDS, 'read' => 0,
            'kept' => 0, selection::NODESCRIPTION => 0, selection::LICENCE => 0, selection::OTHER => 0, 'samples' => []];
        foreach ($page['records'] as $record) {
            if ($record['deleted']) {
                continue;
            }
            $result['read']++;
            $reason = $selection->reason($record);
            $result[$reason ?: 'kept']++;
            if ($reason === '' && count($result['samples']) < self::SAMPLES) {
                $result['samples'][] = self::sample((object)($record + ['pubyear' => $record['year']]));
            }
        }
        return $result;
    }

    /**
     * A paper for a template.
     *
     * @param \stdClass $paper Paper with title, authors, pubyear, description, licence and url.
     * @return array
     */
    public static function sample(\stdClass $paper): array {
        return ['title' => $paper->title, 'authors' => shorten_text((string)$paper->authors, 200), 'url' => (string)$paper->url,
            'year' => (int)$paper->pubyear ?: '', 'licence' => licences::label((string)$paper->licence),
            'description' => shorten_text((string)$paper->description, 400)];
    }
}
