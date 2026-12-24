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

namespace local_aivideo\local;

use local_aivideo\pipeline\chapters;
use local_aivideo\pipeline\create;
use local_aivideo\pipeline\narrate;
use local_aivideo\pipeline\pipeline_interface;
use local_aivideo\pipeline\transcribe;

/**
 * Knows which kinds of jobs this version can do.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pipelines {
    /** @var string[] Pipeline class by kind of job. */
    private const CLASSES = ['transcribe' => transcribe::class, 'chapters' => chapters::class, 'create' => create::class,
        'narrate' => narrate::class];

    /** @var pipeline_interface[] Pipelines set by tests, by kind of job. */
    private static array $replaced = [];

    /**
     * The pipeline for a kind of job.
     *
     * @param string $kind Kind of job, see jobs::KINDS.
     * @return pipeline_interface|null Null when this version cannot do it.
     */
    public static function get(string $kind): ?pipeline_interface {
        if (isset(self::$replaced[$kind])) {
            return self::$replaced[$kind];
        }
        $class = self::CLASSES[$kind] ?? null;
        return $class ? new $class() : null;
    }

    /**
     * Use another pipeline, for tests.
     *
     * @param string $kind Kind of job.
     * @param pipeline_interface $pipeline Pipeline.
     */
    public static function replace(string $kind, pipeline_interface $pipeline): void {
        self::$replaced[$kind] = $pipeline;
    }

    /**
     * Forget the pipelines set by tests.
     */
    public static function reset(): void {
        self::$replaced = [];
    }
}
