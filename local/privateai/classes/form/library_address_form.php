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

namespace local_privateai\form;

use local_privateai\library\presets;
use local_privateai\server_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * First step of a research library: which repository.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library_address_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $presets = [];
        foreach (array_keys(presets::ALL) as $preset) {
            $presets[$preset] = get_string('library:preset_' . $preset, $c);
        }
        $mform->addElement('select', 'preset', get_string('library:preset', $c), $presets + [
            'other' => get_string('library:preset_other', $c)]);
        $mform->addHelpButton('preset', 'library:preset', $c);
        $mform->addElement('text', 'url', get_string('library:url', $c), ['size' => 60]);
        $mform->setType('url', PARAM_URL);
        $mform->addHelpButton('url', 'library:url', $c);
        $mform->hideIf('url', 'preset', 'neq', 'other');
        $mform->addElement('advcheckbox', 'allowremote', get_string('conn:allowremote', $c), get_string('library:allowremote', $c));
        self::contact($mform);
        $this->add_action_buttons(true, get_string('library:connect', $c));
    }

    /**
     * Field for the contact address, which stays empty until somebody types one.
     *
     * @param \MoodleQuickForm $mform Form.
     */
    public static function contact(\MoodleQuickForm $mform): void {
        $mform->addElement('text', 'contact', get_string('library:contact', 'local_privateai'), ['size' => 40]);
        $mform->setType('contact', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('contact', 'library:contact', 'local_privateai');
    }

    /**
     * Check the contact address.
     *
     * @param array $data Submitted data.
     * @return string[] Messages by field.
     */
    public static function contact_errors(array $data): array {
        return $data['contact'] === '' || validate_email($data['contact']) ? [] : ['contact' => get_string('invalidemail')];
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files) + self::contact_errors($data);
        $preset = presets::ALL[$data['preset']] ?? null;
        // A hidden field is not sent.
        $url = $preset['url'] ?? $data['url'] ?? '';
        if ($url === '') {
            return $errors + ['url' => get_string('required')];
        }
        try {
            $data['allowremote'] ? \local_privateai\backend\base::host_of($url)
                : \local_privateai\backend\base::validate_local_endpoint($url);
        } catch (\moodle_exception $e) {
            $errors[$preset ? 'allowremote' : 'url'] = server_exception::detail_of($e);
        }
        return $errors;
    }
}
