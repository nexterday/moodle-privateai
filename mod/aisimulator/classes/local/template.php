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

namespace mod_aisimulator\local;

/**
 * Ready-made simulations a teacher starts from. All texts are language strings, so they can be translated and adapted.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template {
    /** @var string The learner keeps a logbook, and a coach answers each entry. */
    public const LOGBOOK = 'logbook';

    /** @var string Nothing is filled in. */
    public const OWN = 'own';

    /** @var array[] Settings that differ between the templates, by name. */
    private const SETTINGS = [
        'examiner' => ['maxturns' => 8, 'usecourse' => 1],
        'patient' => ['maxturns' => 12, 'usecourse' => 0],
        'inspector' => ['maxturns' => 8, 'usecourse' => 0],
        'customer' => ['maxturns' => 8, 'usecourse' => 0],
        'language' => ['maxturns' => 8, 'usecourse' => 0],
        self::LOGBOOK => ['maxturns' => 20, 'usecourse' => 1],
        self::OWN => ['maxturns' => 8, 'usecourse' => 0],
    ];

    /** @var string[] Texts of a template. */
    public const TEXTS = ['role', 'situation', 'briefing', 'goals'];

    /**
     * Names of the templates by key.
     *
     * @return string[]
     */
    public static function names(): array {
        $names = [];
        foreach (array_keys(self::SETTINGS) as $key) {
            $names[$key] = get_string('template:' . $key, gate::COMPONENT);
        }
        return $names;
    }

    /**
     * A known key.
     *
     * @param mixed $key Key.
     * @return string
     */
    public static function clean(mixed $key): string {
        return is_string($key) && isset(self::SETTINGS[$key]) ? $key : self::OWN;
    }

    /**
     * Everything a template fills in.
     *
     * @param string $key Key.
     * @return array Keys: about, role, situation, briefing, goals, criteria, maxturns and usecourse.
     */
    public static function get(string $key): array {
        $key = self::clean($key);
        $texts = ['about' => get_string("template:{$key}_about", gate::COMPONENT)];
        foreach (self::TEXTS as $name) {
            $texts[$name] = $key === self::OWN ? '' : get_string("template:{$key}_{$name}", gate::COMPONENT);
        }
        return $texts + self::SETTINGS[$key]
            + ['criteria' => criteria::from_lines(get_string("template:{$key}_criteria", gate::COMPONENT))];
    }
}
