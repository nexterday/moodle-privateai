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

use local_privateai\local\concept_map;
use local_privateai\local\context_settings;

/**
 * Turns [privateai ...] codes in any text into small AI checkpoints and question boxes.
 *
 * Examples:
 *   [privateai prompt="Explain in your own words why the median is robust against outliers."]
 *   [privateai mode="socratic" label="Stuck? Ask for a hint"]
 *   [privateai mode="flashcards" prompt="Median and mean"]
 *   [privateai mode="map" map="Sun > warms > Water; Water > becomes > Vapour"]
 *
 * A concept map with its links in the code needs no AI, so everyone who can read the text sees it. The other codes are
 * removed for people who cannot use the assistant, and where a teacher switched checkpoints off.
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
    public const MODES = ['checkpoint', 'socratic', 'tutor', 'flashcards', 'map'];

    /** @var string[] Modes that make something from the material. */
    private const STUDY = ['flashcards', 'map'];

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
            $attrs = self::parse_attributes($match[1] ?? '');
            if ($attrs['mode'] === 'map' && $attrs['links']) {
                return $this->render_map($attrs);
            }
            if (!$available) {
                return '';
            }
            return in_array($attrs['mode'], self::STUDY, true) ? $this->render_study($attrs) : $this->render($attrs);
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
     * @return array Attributes: mode, prompt, label and links (of a concept map).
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
            'links' => concept_map::from_code(\core_text::substr((string)($attrs['map'] ?? ''), 0, 4000)),
        ];
    }

    /**
     * Draw the concept map a teacher wrote or checked.
     *
     * @param array $attrs Parsed attributes.
     * @return string
     */
    private function render_map(array $attrs): string {
        global $PAGE;
        $PAGE->requires->js_call_amd('local_privateai/concept_map', 'init');
        return concept_map::render($attrs['links'], $attrs['label']);
    }

    /**
     * Render a box that makes flashcards or a concept map when the learner asks for it.
     *
     * @param array $attrs Parsed attributes.
     * @return string
     */
    private function render_study(array $attrs): string {
        global $OUTPUT;
        if (!context_settings::is_available($this->context, 'studytools')) {
            return '';
        }
        $this->require_js();
        $mode = $attrs['mode'];
        $scope = $this->scope();
        if ($mode === 'map' && $scope['resting'] === '') {
            $scope['resting'] = \local_privateai\api::get_engine_state(concept_map::TASK)['message'];
        }
        return $OUTPUT->render_from_template('filter_privateai/study', $scope + [
            'tool' => $mode,
            'topic' => $attrs['prompt'],
            'heading' => get_string($mode, 'filter_privateai'),
            'label' => $attrs['label'] !== '' ? $attrs['label'] : get_string('make' . $mode, 'filter_privateai'),
        ]);
    }

    /**
     * Where a widget is and whether AI rests there.
     *
     * @return array Keys courseid, cmid and resting.
     */
    private function scope(): array {
        return [
            'courseid' => (int)$this->context->get_course_context()->instanceid,
            'cmid' => $this->context->contextlevel == CONTEXT_MODULE ? (int)$this->context->instanceid : 0,
            'resting' => \local_privateai\api::get_policy_state($this->context)['message'],
        ];
    }

    /**
     * Load the JavaScript of the widgets once per page.
     */
    private function require_js(): void {
        global $PAGE;
        if (!self::$jsadded || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            $PAGE->requires->js_call_amd('filter_privateai/widget', 'init');
            self::$jsadded = true;
        }
    }

    /**
     * Render a widget.
     *
     * @param array $attrs Parsed attributes.
     * @return string
     */
    private function render(array $attrs): string {
        global $OUTPUT;
        $this->require_js();
        $ischeckpoint = $attrs['mode'] === 'checkpoint' && $attrs['prompt'] !== '';
        return $OUTPUT->render_from_template('filter_privateai/widget', $this->scope() + [
            'uniqid' => \html_writer::random_id('fpai'),
            'mode' => $ischeckpoint ? 'checkpoint' : $attrs['mode'],
            'prompt' => $attrs['prompt'],
            'checkpoint' => $ischeckpoint,
            'label' => $attrs['label'] !== '' ? $attrs['label']
                : get_string($ischeckpoint ? 'checkanswer' : 'askbutton', 'filter_privateai'),
        ]);
    }
}
