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

namespace block_privateai_welcome\privacy;

use block_privateai_welcome\local\welcome;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Privacy provider: the block remembers only whether a person has hidden the first steps.
 *
 * @package    block_privateai_welcome
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * What is stored.
     *
     * @param collection $collection Collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        return $collection->add_user_preference(welcome::HIDDEN, 'privacy:metadata:hidden');
    }

    /**
     * Export the preference.
     *
     * @param int $userid User.
     */
    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences(welcome::HIDDEN, null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'block_privateai_welcome',
                welcome::HIDDEN,
                transform::yesno($value),
                get_string('privacy:metadata:hidden', 'block_privateai_welcome')
            );
        }
    }
}
