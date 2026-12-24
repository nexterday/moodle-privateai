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

namespace local_privateai\media;

/**
 * What every media worker has in common.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface worker_interface {
    /**
     * Name of the worker in the usage log.
     *
     * @return string
     */
    public function get_id(): string;

    /**
     * Model the worker uses for a purpose.
     *
     * @param string $purpose Purpose, see \local_privateai\local\media::PURPOSES.
     * @return string Empty when the worker does not serve the purpose.
     */
    public function get_model(string $purpose): string;

    /**
     * All models the connection names, for the health check.
     *
     * @return string[]
     */
    public function get_models(): array;

    /**
     * Whether the worker runs on this server or the local network.
     *
     * @return bool
     */
    public function is_local(): bool;

    /**
     * Models the worker has ready. Also shows that the worker answers.
     *
     * @return string[]
     * @throws \moodle_exception When the worker cannot be used.
     */
    public function list_models(): array;
}
