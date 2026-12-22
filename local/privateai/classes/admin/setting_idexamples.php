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

use local_privateai\local\scrubber;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Id formats for the scrubber, given as examples, one per line. Examples that would match ordinary words are refused.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_idexamples extends \admin_setting_configtextarea {
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct(
            'local_privateai/scrubberids',
            new \lang_string('scrubberids', 'local_privateai'),
            new \lang_string('scrubberids_desc', 'local_privateai'),
            '',
            PARAM_RAW,
            40,
            4
        );
    }

    /**
     * Refuse examples without a digit, and examples that are too short or too long.
     *
     * @param string $data Submitted value.
     * @return true|string True, or an error message.
     */
    public function validate($data) {
        $bad = [];
        foreach (preg_split('/\R/', (string)$data) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && scrubber::id_pattern($line) === null) {
                $bad[] = $line;
            }
        }
        return $bad ? get_string('scrubberids_invalid', 'local_privateai', s(implode(', ', $bad))) : true;
    }
}
