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

namespace aiprovider_privateai;

use core_ai\process_base;
use local_privateai\server_exception;

/**
 * Shared processing of text actions through the Private AI API.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class abstract_processor extends process_base {
    /**
     * System instruction for the action, from the action settings or the core default.
     *
     * @return string
     */
    protected function get_system_instruction(): string {
        $settings = $this->provider->actionconfig[$this->action::class]['settings'] ?? [];
        $instruction = trim((string)($settings['systeminstruction'] ?? ''));
        return $instruction !== '' ? $instruction : $this->action::get_system_instruction();
    }

    /**
     * Send the prompt to Private AI.
     *
     * @return array Response data for the action, or error details.
     */
    protected function query_ai_api(): array {
        $prompt = (string)$this->action->get_configuration('prompttext');
        $userid = (int)$this->action->get_configuration('userid');
        $contextid = (int)$this->action->get_configuration('contextid');
        $context = $contextid ? \context::instance_by_id($contextid, IGNORE_MISSING) : null;
        // The buttons of Moodle for AI texts follow the same rule as the assistant: no help during a test.
        $courseid = (int)($context?->get_course_context(false)?->instanceid ?? 0);
        if (\local_privateai\assistant::has_open_quiz_attempt($userid, $courseid)) {
            $message = get_string('error:assessmentactive', 'local_privateai');
            return ['success' => false, 'errorcode' => 403, 'error' => $message, 'errormessage' => $message];
        }
        $messages = [];
        $system = $this->get_system_instruction();
        if ($system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];
        try {
            $result = \local_privateai\api::chat($messages, [
                'component' => 'aiprovider_privateai',
                'purpose' => $this->action::get_basename(),
                'userid' => $userid,
                'context' => $context ?: null,
            ]);
        } catch (\moodle_exception $e) {
            $message = server_exception::message_for_user($e);
            return ['success' => false, 'errorcode' => 503, 'error' => $message, 'errormessage' => $message];
        } catch (\Throwable $e) {
            debugging('aiprovider_privateai: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $message = get_string('error:generic', 'local_privateai');
            return ['success' => false, 'errorcode' => 500, 'error' => $message, 'errormessage' => $message];
        }
        return [
            'success' => true,
            'generatedcontent' => trim((string)($result['content'] ?? '')),
            'finishreason' => 'stop',
            'prompttokens' => (int)($result['prompttokens'] ?? 0),
            'completiontokens' => (int)($result['completiontokens'] ?? 0),
            'model' => (string)($result['model'] ?? ''),
        ];
    }
}
