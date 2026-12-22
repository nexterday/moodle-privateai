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

namespace local_privateai\task;

/**
 * Runs a full index pass straight away (queued from the setup and the health dashboard).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_all extends \core\task\adhoc_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:indexall', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (!\local_privateai\node_guard::enforce_or_requeue($this)) {
            return;
        }
        if (\local_privateai\local\policy::defer_when_paused($this)) {
            return;
        }
        if (!\local_privateai\local\schedule_guard::enforce_or_defer($this, 'index')) {
            return;
        }
        (new index_content())->execute();
    }
}
