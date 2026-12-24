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
 * Every setting of the hub with its section, its risk and what it depends on, for the Settings Studio.
 *
 * A setting added to settings.php has to be added here too; settings_catalogue_test fails until it is.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings_catalogue {
    /** @var string Risk: harmless and easy to take back. */
    public const LOW = 'low';

    /** @var string Risk: changes what people see or what the server has to do. */
    public const REVIEW = 'review';

    /** @var string Risk: touches privacy, stored data or the connection everything depends on. */
    public const SERIOUS = 'serious';

    /** @var string Marks a setting whose every change has to be acknowledged. */
    public const ANY = '*';

    /** @var array Sections in the order a request passes them, each with the admin pages that belong to it. */
    public const SECTIONS = [
        'connect' => ['setup', 'models', 'connections'],
        'knowledge' => ['connections', 'missioncontrol'],
        'privacy' => ['breakers', 'xray'],
        'teachers' => ['breakers'],
        'operations' => ['jobs', 'missioncontrol'],
        'storage' => ['missioncontrol'],
    ];

    /** @var array Setting => [section, risk]. The order is the order on the page. */
    public const SETTINGS = [
        'enabled' => ['connect', self::REVIEW],
        'endpoint' => ['connect', self::SERIOUS],
        'embedmodel' => ['connect', self::SERIOUS],
        'embeddingdims' => ['connect', self::SERIOUS],
        'chatmodel' => ['connect', self::REVIEW],
        'visionmodel' => ['connect', self::LOW],
        'temperature' => ['connect', self::LOW],
        'contextchunks' => ['connect', self::LOW],
        'maxquestionlength' => ['connect', self::LOW],
        'timeout' => ['connect', self::LOW],
        'streaming' => ['connect', self::LOW],
        'streamtransport' => ['connect', self::LOW],
        'showdrawer' => ['connect', self::LOW],
        'drawerdashboard' => ['connect', self::LOW],
        'desk' => ['connect', self::LOW],

        'source_hidden' => ['knowledge', self::SERIOUS],
        'source_grades' => ['knowledge', self::SERIOUS],
        'source_courses' => ['knowledge', self::LOW],
        'source_pages' => ['knowledge', self::LOW],
        'source_assignments' => ['knowledge', self::LOW],
        'source_forums' => ['knowledge', self::REVIEW],
        'source_files' => ['knowledge', self::LOW],
        'source_books' => ['knowledge', self::LOW],
        'course_ids' => ['knowledge', self::REVIEW],
        'globalknowledge' => ['knowledge', self::LOW],
        'maxfilesize' => ['knowledge', self::LOW],
        'pathtopdftotext' => ['knowledge', self::REVIEW],

        'scrubber' => ['privacy', self::SERIOUS],
        'historyretention' => ['privacy', self::SERIOUS],
        'usageretention' => ['privacy', self::SERIOUS],
        'scrubbernames' => ['privacy', self::REVIEW],
        'scrubberids' => ['privacy', self::REVIEW],
        'storehistory' => ['privacy', self::REVIEW],
        'historyturns' => ['privacy', self::LOW],
        'insightsquestiontext' => ['privacy', self::REVIEW],
        'toolsenabled' => ['privacy', self::REVIEW],
        'tool_deadlines' => ['privacy', self::LOW],
        'tool_whatsnew' => ['privacy', self::LOW],
        'tool_requirements' => ['privacy', self::LOW],
        'tool_places' => ['privacy', self::LOW],
        'tool_grades' => ['privacy', self::REVIEW],
        'tool_explain' => ['privacy', self::REVIEW],
        'tool_missing' => ['privacy', self::LOW],
        'tool_penalty' => ['privacy', self::LOW],
        'tool_needed' => ['privacy', self::REVIEW],
        'tool_time' => ['privacy', self::LOW],
        'tool_calculate' => ['privacy', self::LOW],

        'coursepolicy' => ['teachers', self::REVIEW],
        'sitefeatures' => ['teachers', self::REVIEW],
        'teacheroverride' => ['teachers', self::REVIEW],
        'default_defaultmode' => ['teachers', self::LOW],
        'default_tone' => ['teachers', self::LOW],
        'default_readinglevel' => ['teachers', self::LOW],
        'default_answerlength' => ['teachers', self::LOW],
        'default_language' => ['teachers', self::LOW],
        'default_grounding' => ['teachers', self::REVIEW],
        'default_integrity' => ['teachers', self::REVIEW],
        'default_instructions' => ['teachers', self::REVIEW],
        'default_blockedtopics' => ['teachers', self::LOW],
        'default_dailylimit' => ['teachers', self::LOW],
        'default_useglobalknowledge' => ['teachers', self::LOW],

        'ratelimit' => ['operations', self::REVIEW],
        'peoplefirst' => ['operations', self::LOW],
        'nightshift' => ['operations', self::LOW],
        'nightshiftstart' => ['operations', self::LOW],
        'nightshiftend' => ['operations', self::LOW],
        'maxruntime' => ['operations', self::LOW],
        'allowed_worker_nodes' => ['operations', self::REVIEW],

        'backend' => ['storage', self::SERIOUS],
        'ext_host' => ['storage', self::SERIOUS],
        'ext_port' => ['storage', self::SERIOUS],
        'ext_dbname' => ['storage', self::SERIOUS],
        'ext_user' => ['storage', self::SERIOUS],
        'ext_pass' => ['storage', self::SERIOUS],
        'ext_prefix' => ['storage', self::SERIOUS],
        'tsconfig' => ['storage', self::REVIEW],
        'scanlimit' => ['storage', self::LOW],
    ];

    /** @var array Setting => [setting it depends on, value that makes it apply]. Mirrors hide_if() in settings.php. */
    public const DEPENDS = [
        'streamtransport' => ['streaming', '1'],
        'scrubbernames' => ['scrubber', '1'],
        'scrubberids' => ['scrubber', '1'],
        'tool_deadlines' => ['toolsenabled', '1'],
        'tool_whatsnew' => ['toolsenabled', '1'],
        'tool_requirements' => ['toolsenabled', '1'],
        'tool_places' => ['toolsenabled', '1'],
        'tool_grades' => ['toolsenabled', '1'],
        'tool_explain' => ['toolsenabled', '1'],
        'tool_missing' => ['toolsenabled', '1'],
        'tool_penalty' => ['toolsenabled', '1'],
        'tool_needed' => ['toolsenabled', '1'],
        'tool_time' => ['toolsenabled', '1'],
        'tool_calculate' => ['toolsenabled', '1'],
        'nightshiftstart' => ['nightshift', '1'],
        'nightshiftend' => ['nightshift', '1'],
        'ext_host' => ['backend', 'external'],
        'ext_port' => ['backend', 'external'],
        'ext_dbname' => ['backend', 'external'],
        'ext_user' => ['backend', 'external'],
        'ext_pass' => ['backend', 'external'],
        'ext_prefix' => ['backend', 'external'],
        'tsconfig' => ['backend', 'external'],
        'scanlimit' => ['backend', 'moodle'],
    ];

    /** @var array Setting => new value that needs "I understand" before it is saved. */
    public const ACKNOWLEDGE = [
        'scrubber' => '0',
        'source_hidden' => '1',
        'source_grades' => '1',
        'backend' => self::ANY,
        'ext_host' => self::ANY,
    ];

    /**
     * Settings of a section.
     *
     * @param string $section Section.
     * @return string[] Names, without the plugin name.
     */
    public static function in_section(string $section): array {
        return array_keys(array_filter(self::SETTINGS, fn(array $entry): bool => $entry[0] === $section));
    }

    /**
     * Whether a change has to be acknowledged one by one.
     *
     * @param string $name Setting.
     * @param string $value New value.
     * @return bool
     */
    public static function needs_acknowledgement(string $name, string $value): bool {
        $trigger = self::ACKNOWLEDGE[$name] ?? null;
        return $trigger === self::ANY || $trigger === $value;
    }

    /**
     * What a change of a serious setting does, in one or two sentences.
     *
     * @param string $name Setting.
     * @return string Empty for settings that are not serious.
     */
    public static function affects(string $name): string {
        if ((self::SETTINGS[$name][1] ?? '') !== self::SERIOUS) {
            return '';
        }
        $key = str_starts_with($name, 'ext_') ? 'ext' : $name;
        return get_string('affects:' . $key, 'local_privateai');
    }
}
