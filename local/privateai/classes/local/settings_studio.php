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

use local_privateai\config;

/**
 * Settings Studio: shows, checks and saves the settings of the hub, section by section.
 *
 * The settings themselves stay defined in settings.php. Reading, validating and writing goes through those objects,
 * so forced values, the config log, callbacks and admin search behave the same as on the core settings pages.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings_studio {
    /** @var string Config with the sections an administrator has confirmed and the settings they had then. */
    private const REVIEWED = 'studio_reviewed';

    /**
     * The setting objects of the plugin, from every settings page in its admin category.
     *
     * @return \admin_setting[] By name without the plugin name.
     */
    public static function settings(): array {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $category = admin_get_root()->locate('local_privateai');
        $settings = [];
        foreach ($category instanceof \admin_category ? $category->get_children() : [] as $page) {
            if (!$page instanceof \admin_settingpage) {
                continue;
            }
            foreach ((array)$page->settings as $setting) {
                if (!$setting instanceof \admin_setting_heading && !$setting instanceof \admin_setting_description) {
                    $settings[$setting->name] = $setting;
                }
            }
        }
        return $settings;
    }

    /**
     * Context of the local_privateai/settings_studio template.
     *
     * @param string $current Section to open.
     * @return array
     */
    public static function export(string $current): array {
        $settings = self::settings();
        if (!isset(settings_catalogue::SECTIONS[$current])) {
            $current = array_key_first(settings_catalogue::SECTIONS);
        }
        $pages = admin_nav::pages('settings');
        $sections = [];
        $step = 0;
        foreach (settings_catalogue::SECTIONS as $section => $links) {
            $fresh = self::fresh($section);
            $rows = [];
            foreach (settings_catalogue::in_section($section) as $name) {
                if (isset($settings[$name])) {
                    $rows[] = self::export_setting($settings[$name], in_array($name, $fresh, true));
                }
            }
            $serious = array_values(array_filter($rows, fn(array $row): bool => $row['serious']));
            $sections[] = [
                'key' => $section,
                'step' => ++$step,
                'title' => get_string('studio:section_' . $section, 'local_privateai'),
                'about' => get_string('studio:about_' . $section, 'local_privateai'),
                'current' => $section === $current,
                'pills' => self::pills($section),
                'serious' => $serious,
                'hasserious' => (bool)$serious,
                'settings' => array_values(array_filter($rows, fn(array $row): bool => !$row['serious'])),
                'links' => array_values(array_intersect_key($pages, array_flip($links))),
            ];
        }
        return ['sections' => $sections];
    }

    /**
     * One setting with its form field.
     *
     * @param \admin_setting $setting Setting.
     * @param bool $fresh Whether an upgrade added it since the section was confirmed.
     * @return array
     */
    private static function export_setting(\admin_setting $setting, bool $fresh): array {
        $name = $setting->name;
        $risk = settings_catalogue::SETTINGS[$name][1];
        [$depends, $dependsvalue] = settings_catalogue::DEPENDS[$name] ?? ['', ''];
        $value = $setting->get_setting();
        return [
            'name' => $name,
            'risk' => $risk,
            'risklabel' => $risk === settings_catalogue::LOW ? '' : get_string('studio:risk_' . $risk, 'local_privateai'),
            'serious' => $risk === settings_catalogue::SERIOUS,
            'affects' => settings_catalogue::affects($name),
            'changed' => self::is_changed($setting),
            'fresh' => $fresh,
            'depends' => $depends,
            'dependsvalue' => $dependsvalue,
            'html' => $setting->output_html($value ?? $setting->get_defaultsetting()),
        ];
    }

    /**
     * State of a section for the rail.
     *
     * @param string $section Section.
     * @return array List of ['style', 'label'].
     */
    public static function pills(string $section): array {
        $c = 'local_privateai';
        $pills = [];
        if (!isset(self::reviewed()[$section])) {
            $pills[] = ['style' => 'warning', 'label' => get_string('studio:pill_review', $c)];
        } else if ($fresh = self::fresh($section)) {
            $pills[] = ['style' => 'info', 'label' => get_string('studio:pill_new', $c, count($fresh))];
        }
        $settings = array_intersect_key(self::settings(), array_flip(settings_catalogue::in_section($section)));
        $changed = count(array_filter($settings, [self::class, 'is_changed']));
        $pills[] = ['style' => 'secondary', 'label' => $changed
            ? get_string('studio:pill_changed', $c, $changed) : get_string('studio:pill_default', $c)];
        return $pills;
    }

    /**
     * Settings that were added to a section after an administrator confirmed it.
     *
     * @param string $section Section.
     * @return string[] Names; empty when the section was never confirmed.
     */
    public static function fresh(string $section): array {
        $reviewed = self::reviewed();
        return isset($reviewed[$section])
            ? array_values(array_diff(settings_catalogue::in_section($section), $reviewed[$section]['settings'] ?? [])) : [];
    }

    /**
     * The first section with settings an upgrade added.
     *
     * @return string Section, or empty.
     */
    public static function first_fresh_section(): string {
        foreach (array_keys(settings_catalogue::SECTIONS) as $section) {
            if (self::fresh($section)) {
                return $section;
            }
        }
        return '';
    }

    /**
     * Remember that an administrator looked through a section.
     *
     * @param string $section Section.
     */
    public static function mark_reviewed(string $section): void {
        if (!isset(settings_catalogue::SECTIONS[$section])) {
            throw new \invalid_parameter_exception('Unknown section');
        }
        $reviewed = self::reviewed();
        $reviewed[$section] = ['time' => time(), 'settings' => settings_catalogue::in_section($section)];
        set_config(self::REVIEWED, json_encode($reviewed), 'local_privateai');
    }

    /**
     * Confirmed sections.
     *
     * @return array Section => ['time', 'settings'].
     */
    private static function reviewed(): array {
        return json_decode((string)config::get(self::REVIEWED, ''), true) ?: [];
    }

    /**
     * Check changes and describe them, without saving anything.
     *
     * @param array $changes Setting name => submitted form data, URL encoded as a browser would send it.
     * @return array List of changes, serious ones first; values that stay the same are left out. Keys name, label,
     *     section, serious, acknowledge, affects, before, after, error.
     */
    public static function plan(array $changes): array {
        $settings = self::settings();
        $plan = [];
        foreach (array_keys(settings_catalogue::SETTINGS) as $name) {
            if (!isset($changes[$name], $settings[$name])) {
                continue;
            }
            $setting = $settings[$name];
            $data = setting_value::decode($setting, $changes[$name]);
            $before = setting_value::canonical($setting, $setting->get_setting());
            $after = setting_value::canonical($setting, $data);
            if ($before === $after || ($after === '' && $setting instanceof \local_privateai\admin\setting_password)) {
                // The field of a password is always empty, so an empty one is no change.
                continue;
            }
            [$section, $risk] = settings_catalogue::SETTINGS[$name];
            $plan[] = [
                'name' => $name,
                'label' => (string)$setting->visiblename,
                'section' => $section,
                'serious' => $risk === settings_catalogue::SERIOUS,
                'acknowledge' => settings_catalogue::needs_acknowledgement($name, $after),
                'affects' => settings_catalogue::affects($name),
                'before' => setting_value::display($setting, $before),
                'after' => setting_value::display($setting, $after),
                'error' => setting_value::problem($setting, $data, $after),
            ];
        }
        usort($plan, fn(array $a, array $b): int => $b['serious'] <=> $a['serious']);
        return $plan;
    }

    /**
     * Save changes. Nothing is saved when one of them is not valid or a needed acknowledgement is missing.
     *
     * @param array $changes Setting name => submitted form data, see plan().
     * @param string[] $acknowledged Settings the administrator ticked "I understand" for.
     * @return array Keys ok, saved (number of saved settings), message and changes, see plan().
     */
    public static function save(array $changes, array $acknowledged): array {
        $c = 'local_privateai';
        $plan = self::plan($changes);
        if (array_filter(array_column($plan, 'error'))) {
            return ['ok' => false, 'saved' => 0, 'message' => get_string('studio:invalid', $c), 'changes' => $plan];
        }
        foreach ($plan as $change) {
            if ($change['acknowledge'] && !in_array($change['name'], $acknowledged, true)) {
                return ['ok' => false, 'saved' => 0, 'message' => get_string('studio:notacknowledged', $c, $change['label']),
                    'changes' => $plan];
            }
        }
        $settings = self::settings();
        $saved = 0;
        // The order of the catalogue, not of the plan: a search model is set before its vector size.
        $positions = array_flip(array_keys(settings_catalogue::SETTINGS));
        $order = array_keys($plan);
        usort($order, fn(int $a, int $b): int => $positions[$plan[$a]['name']] <=> $positions[$plan[$b]['name']]);
        foreach ($order as $i) {
            $setting = $settings[$plan[$i]['name']];
            $original = $setting->get_setting();
            $plan[$i]['error'] = (string)$setting->write_setting(setting_value::decode($setting, $changes[$setting->name]));
            if ($plan[$i]['error'] === '') {
                $setting->post_write_settings($original);
                $saved++;
            }
        }
        $ok = $saved === count($plan);
        return ['ok' => $ok, 'saved' => $saved, 'changes' => $plan,
            'message' => $ok ? get_string('studio:saved', $c, $saved) : get_string('studio:partlysaved', $c, $saved)];
    }

    /**
     * Whether a setting differs from its default.
     *
     * @param \admin_setting $setting Setting.
     * @return bool
     */
    private static function is_changed(\admin_setting $setting): bool {
        $value = $setting->get_setting();
        return $value !== null
            && setting_value::canonical($setting, $value) !== setting_value::canonical($setting, $setting->get_defaultsetting());
    }
}
