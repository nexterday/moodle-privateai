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

use local_privateai\local\index_build;
use local_privateai\server_exception;

/**
 * Search model or its vector size. A change does not touch the index in use: a new one is prepared first, and the
 * setting changes together with it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_searchmodel extends \admin_setting_configtext {
    /**
     * Constructor.
     *
     * @param string $key Setting: embedmodel or embeddingdims.
     * @param string|int $default Default.
     * @param string $type Parameter type.
     * @param int|null $size Width of the field.
     */
    public function __construct(
        /** @var string Setting without the plugin name. */
        private readonly string $key,
        string|int $default,
        string $type,
        ?int $size = null
    ) {
        parent::__construct(
            'local_privateai/' . $key,
            new \lang_string($key, 'local_privateai'),
            new \lang_string($key . '_desc', 'local_privateai'),
            $default,
            $type,
            $size
        );
    }

    /**
     * The value, or the one it is going to have when the new index is ready.
     *
     * @return mixed
     */
    #[\Override]
    public function get_setting() {
        $value = parent::get_setting();
        $build = $value === null ? null : index_build::pending();
        if (!$build || $build['connectionid']) {
            return $value;
        }
        return $this->key === 'embedmodel' ? $build['model'] : ($build['dims'] ?: $value);
    }

    #[\Override]
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }
        if ($this->key === 'embeddingdims' && ((int)$data < 8 || (int)$data > 4096)) {
            return get_string('error:dimsrange', 'local_privateai');
        }
        return $data === '' ? get_string('required') : true;
    }

    #[\Override]
    public function write_setting($data) {
        $before = $this->get_setting();
        // Nothing is indexed yet while the plugin is being installed.
        if ($before === null) {
            return parent::write_setting($data);
        }
        $data = trim((string)$data);
        if ($data === (string)$before) {
            return '';
        }
        $valid = $this->validate($data);
        if ($valid !== true) {
            return $valid;
        }
        try {
            if ($this->key === 'embedmodel') {
                index_build::change_main_model($data);
            } else {
                index_build::change_dims((int)$data);
            }
        } catch (\moodle_exception $e) {
            return server_exception::detail_of($e);
        }
        add_to_config_log($this->key, (string)$before, $data, 'local_privateai');
        return '';
    }
}
