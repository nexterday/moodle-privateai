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

namespace local_privateai\admin;

/**
 * On/off setting that explains itself: what it does, why to turn it on or off, and what it costs the server.
 *
 * The texts come from the language strings <key>, <key>_what, <key>_why and <key>_impact. A help popup is added
 * when <key>_help exists.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_toggle extends \admin_setting_configcheckbox {
    /** @var string String key and setting name without the plugin name. */
    private string $key;

    /**
     * Constructor.
     *
     * @param string $key Setting name without the plugin name, also the base of the language strings.
     * @param int $default 1 for on, 0 for off.
     */
    public function __construct(string $key, int $default) {
        $this->key = $key;
        parent::__construct(
            'local_privateai/' . $key,
            new \lang_string($key, 'local_privateai'),
            new \lang_string($key . '_what', 'local_privateai'),
            $default
        );
    }

    /**
     * Context for the local_privateai/toggle template.
     *
     * @param mixed $data Current value.
     * @return array
     */
    public function export_toggle(mixed $data): array {
        global $OUTPUT;
        $help = get_string_manager()->string_exists($this->key . '_help', 'local_privateai')
            ? $OUTPUT->help_icon($this->key, 'local_privateai') : '';
        return [
            'id' => $this->get_id(),
            'name' => $this->get_full_name(),
            'no' => $this->no,
            'value' => $this->yes,
            'checked' => (string)$data === $this->yes,
            'readonly' => $this->is_readonly(),
            'label' => '',
            'what' => get_string($this->key . '_what', 'local_privateai'),
            'why' => get_string($this->key . '_why', 'local_privateai'),
            'impact' => get_string($this->key . '_impact', 'local_privateai'),
            'help' => $help,
        ];
    }

    /**
     * Render the switch with its three lines.
     *
     * @param mixed $data Current value.
     * @param string $query Admin search query.
     * @return string
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;
        $default = (string)$this->get_defaultsetting() === $this->yes ? 'checkboxyes' : 'checkboxno';
        $element = $OUTPUT->render_from_template('local_privateai/toggle', $this->export_toggle($data));
        // The template already shows the description, next to the reasons and the server impact.
        return format_admin_setting($this, $this->visiblename, $element, '', true, '', get_string($default, 'admin'), $query);
    }
}
