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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\criterion;
use core\hook\output\before_footer_html_generation;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\hook_callbacks::class)]
/**
 * The hub knows the plugin, and empty grading editors offer a draft.
 *
 * @covers     \assignfeedback_privateai\hook_callbacks
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Html the hook adds to a page.
     *
     * @param \context $context Page context.
     * @param string $pagetype Page type.
     * @return string
     */
    private function footer(\context $context, string $pagetype): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context($context);
        $PAGE->set_pagetype($pagetype);
        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_footer_html_generation($hook);
        return $hook->get_output();
    }

    /**
     * The offer is made for empty editors only.
     */
    public function test_offer(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        $context = $assign->get_context();
        $page = 'grade-grading-form-rubric-edit';
        $this->assertStringContainsString('gradingform.php', $this->footer($context, $page));
        $this->assertSame('', $this->footer($context, 'mod-assign-view'));
        $this->assertSame('', $this->footer(\context_course::instance($assign->get_course()->id), $page));
        [$used] = $this->assignment([], criterion::RUBRIC);
        $this->assertSame('', $this->footer($used->get_context(), $page));
        $this->setUser($learner);
        $this->assertSame('', $this->footer($context, $page));
    }

    /**
     * Administrators find the plugin in the hub.
     */
    public function test_registered(): void {
        $this->resetAfterTest();
        $this->mock();
        $this->assertTrue(\local_privateai\api::is_client_enabled('assignfeedback_privateai'));
        $hook = new \local_privateai\hook\register_extensions();
        hook_callbacks::register_extensions($hook);
        $this->assertArrayHasKey('assignfeedback_privateai', $hook->get_clients());
    }
}
