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

use local_privateai\config;

/**
 * A password that is stored encrypted and never sent to a browser again.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_password extends \admin_setting_configpasswordunmask {
    #[\Override]
    public function get_setting() {
        $stored = $this->config_read($this->name);
        return $stored === null ? null : config::get_secret($this->name);
    }

    #[\Override]
    public function write_setting($data) {
        // The field is always shown empty, so an empty one means that nothing was typed.
        if ((string)$data === '' && $this->get_setting() !== null) {
            return '';
        }
        $valid = $this->validate($data);
        if ($valid !== true) {
            return $valid;
        }
        config::set_secret($this->name, (string)$data);
        return '';
    }

    #[\Override]
    public function output_html($data, $query = '') {
        return parent::output_html('', $query);
    }
}
