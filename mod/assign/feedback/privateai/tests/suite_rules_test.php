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

namespace assignfeedback_privateai;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/suite_rules_trait.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Pages, rights, web services, events, background work and texts of this plugin keep the rules of the suite.
 *
 * @coversNothing
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class suite_rules_test extends \advanced_testcase {
    use \local_privateai\suite_rules_trait;

    /**
     * Texts named in the code exist. A missing one appears as "[[key]]", mostly in an error message nobody tried.
     */
    public function test_texts_exist(): void {
        $this->check_texts_exist();
    }
}
