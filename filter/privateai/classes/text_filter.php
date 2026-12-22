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

namespace filter_privateai;

use local_privateai\local\context_settings;

/**
 * Turns [privateai ...] codes in any text into small AI checkpoints and question boxes.
 *
 * Examples:
 *   [privateai prompt="Explain in your own words why the median is robust against outliers."]
 *   [privateai mode="socratic" label="Stuck? Ask for a hint"]
 *
 * The codes are removed for people who cannot use the assistant, and where a teacher switched checkpoints off.
 *
 * @package    filter_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_filter extends \core_filters\text_filter {
    /** @var string Code pattern. Attributes end at the first closing bracket. */
    public const PATTERN = '/\[privateai(\s[^\]]*)?\]/iu';

    /** @var string[] Allowed modes. */
    public const MODES = ['checkpoint', 'socratic', 'tutor'];

    /** @var bool Whether the JavaScript was requested on this page. */
    private static bool $jsadded = false;

    /**
     * Replace codes with widgets.
     *
     * @param string $text Text.
     * @param array $options Options.
     * @return string
     */
    public function filter($text, array $options = []) {
        if (!is_string($text) || stripos($text, '[privateai') === false) {
            return $text;
        }
        $available = $this->is_available();
        return preg_replace_callback(self::PATTERN, function (array $match) use ($available): string {
            if (!$available) {
                return '';
            }
            return $this->render(self::parse_attributes($match[1] ?? ''));
        }, $text) ?? $text;
    }

    /**
     * Whether the current user can use checkpoints in this context.
     *
     * @return bool
     */
    private function is_available(): bool {
        if (
            !class_exists(\local_privateai\api::class) || !\local_privateai\config::is_enabled()
                || !isloggedin() || isguestuser()
        ) {
            return false;
        }
        $course = $this->context->get_course_context(false);
        if (!$course || (int)$course->instanceid === (int)SITEID) {
            return false;
        }
        return has_capability('local/privateai:use', $this->context)
            && context_settings::is_available($this->context, 'checkpoints');
    }

    /**
     * Parse code attributes.
     *
     * @param string $raw Attribute text, possibly HTML encoded by the editor.
     * @return array Attributes: mode, prompt, label.
     */
    public static function parse_attributes(string $raw): array {
        $raw = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Editors often turn straight quotes into typographic ones.
        $raw = str_replace(["\u{201C}", "\u{201D}", "\u{201E}", "\u{2018}", "\u{2019}"], ['"', '"', '"', "'", "'"], $raw);
        $attrs = [];
        preg_match_all('/(\w+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/u', $raw, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $attrs[strtolower($m[1])] = trim(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
        }
        $prompt = \core_text::substr((string)($attrs['prompt'] ?? ''), 0, 1000);
        $mode = strtolower((string)($attrs['mode'] ?? ''));
        if (!in_array($mode, self::MODES, true)) {
            $mode = $prompt !== '' ? 'checkpoint' : 'socratic';
        }
        return [
            'mode' => $mode,
            'prompt' => $prompt,
            'label' => \core_text::substr((string)($attrs['label'] ?? ''), 0, 120),
        ];
    }

    /**
     * Render a widget.
     *
     * @param array $attrs Parsed attributes.
     * @return string
     */
    private function render(array $attrs): string {
        global $OUTPUT, $PAGE;
        $course = $this->context->get_course_context();
        $cmid = $this->context->contextlevel == CONTEXT_MODULE ? (int)$this->context->instanceid : 0;
        if (!self::$jsadded || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            $PAGE->requires->js_call_amd('filter_privateai/widget', 'init');
            self::$jsadded = true;
        }
        $ischeckpoint = $attrs['mode'] === 'checkpoint' && $attrs['prompt'] !== '';
        return $OUTPUT->render_from_template('filter_privateai/widget', [
            'uniqid' => \html_writer::random_id('fpai'),
            'courseid' => (int)$course->instanceid,
            'cmid' => $cmid,
            'mode' => $ischeckpoint ? 'checkpoint' : $attrs['mode'],
            'prompt' => $attrs['prompt'],
            'checkpoint' => $ischeckpoint,
            'resting' => \local_privateai\api::get_policy_state($this->context)['message'],
            'label' => $attrs['label'] !== '' ? $attrs['label']
                : get_string($ischeckpoint ? 'checkanswer' : 'askbutton', 'filter_privateai'),
        ]);
    }
}
