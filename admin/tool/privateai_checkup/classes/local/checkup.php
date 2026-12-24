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

namespace tool_privateai_checkup\local;

use local_privateai\api;
use tool_privateai_checkup\task;

/**
 * Runs the checks of a course and keeps what they found.
 *
 * Quick checks run at once. Links to other servers and the hints of the model follow in the background.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checkup {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'tool_privateai_checkup';

    /** @var string Capability to check a course. */
    public const CAPABILITY = 'tool/privateai_checkup:check';

    /** @var string Table of the last check-up of each course. */
    public const RUNS = 'tool_privateai_checkup_run';

    /** @var string Table of findings. */
    public const FINDINGS = 'tool_privateai_checkup_find';

    /** @var int A part was not asked for. */
    public const NONE = 0;

    /** @var int A part waits or runs. */
    public const WAITING = 1;

    /** @var int A part is done. */
    public const DONE = 2;

    /** @var int A part failed. */
    public const FAILED = 3;

    /** @var int Findings of one kind that are kept. */
    private const MAX_FINDINGS = 200;

    /**
     * Check a course.
     *
     * @param \stdClass $course Course.
     * @param int $userid Who asked for it.
     * @param bool $hints Whether to look for contradictions with a model.
     * @return \stdClass The check-up.
     */
    public static function start(\stdClass $course, int $userid, bool $hints): \stdClass {
        global $DB;
        $links = (bool)get_config(self::COMPONENT, 'checklinks');
        $hints = $hints && self::obstacle(\context_course::instance($course->id), $userid)['message'] === '';
        $old = self::get_run((int)$course->id);
        $run = (object)[
            'courseid' => (int)$course->id,
            'userid' => $userid,
            'linkstate' => $links ? self::WAITING : self::NONE,
            'linkschecked' => 0,
            'linksunknown' => 0,
            'hintstate' => $hints ? self::WAITING : self::NONE,
            'hintscut' => 0,
            // Every check-up needs its own time, because it tells old findings from new ones.
            'timestarted' => max(time(), ($old->timestarted ?? 0) + 1),
        ];
        if ($old) {
            $run->id = $old->id;
            $DB->update_record(self::RUNS, $run);
        } else {
            $run->id = $DB->insert_record(self::RUNS, $run);
        }
        $scan = new course_scan($course);
        $found = array_merge(...array_map(
            static fn(string $check): array => $check::run($scan),
            [check\dates::class, check\links::class, check\files::class, check\sections::class, check\reading::class]
        ));
        self::keep($run, finding::QUICK, $found);
        if ($links) {
            task\check_links::queue($run);
        } else {
            self::keep($run, finding::LINKS, []);
        }
        if ($hints) {
            task\find_contradictions::queue($run);
        }
        \tool_privateai_checkup\event\checkup_run::create([
            'context' => \context_course::instance($course->id),
            'objectid' => $run->id,
            'userid' => $userid,
            'other' => ['findings' => count($found), 'hints' => $hints],
        ])->trigger();
        return $run;
    }

    /**
     * The last check-up of a course.
     *
     * @param int $courseid Course.
     * @return \stdClass|null
     */
    public static function get_run(int $courseid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::RUNS, ['courseid' => $courseid]) ?: null;
    }

    /**
     * Whether a part of a check-up still runs. After an hour something went wrong, and the course can be checked again.
     *
     * @param \stdClass|null $run Check-up.
     * @return bool
     */
    public static function is_running(?\stdClass $run): bool {
        return $run && $run->timestarted > time() - HOURSECS
            && in_array(self::WAITING, [(int)$run->linkstate, (int)$run->hintstate], true);
    }

    /**
     * Replace the findings of some kinds. A finding that was dismissed stays dismissed as long as nothing about it changes.
     *
     * @param \stdClass $run Check-up.
     * @param string[] $types Kinds that were checked.
     * @param finding[] $found Findings.
     */
    public static function keep(\stdClass $run, array $types, array $found): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $known = $DB->get_records_menu(self::FINDINGS, ['courseid' => $run->courseid], '', 'fingerprint, id');
        $counts = [];
        foreach ($found as $finding) {
            $counts[$finding->type] = ($counts[$finding->type] ?? 0) + 1;
            if ($counts[$finding->type] > self::MAX_FINDINGS) {
                continue;
            }
            $fingerprint = $finding->fingerprint();
            if (isset($known[$fingerprint])) {
                $row = ['id' => $known[$fingerprint], 'timeseen' => $run->timestarted, 'detail' => json_encode($finding->detail)];
                $DB->update_record(self::FINDINGS, (object)$row);
                continue;
            }
            $known[$fingerprint] = $DB->insert_record(self::FINDINGS, (object)[
                'courseid' => $run->courseid,
                'type' => $finding->type,
                'cmid' => $finding->cmid,
                'sectionid' => $finding->sectionid,
                'fix' => $finding->fix,
                'detail' => json_encode($finding->detail),
                'fingerprint' => $fingerprint,
                'timeseen' => $run->timestarted,
            ]);
        }
        [$sql, $params] = $DB->get_in_or_equal($types, SQL_PARAMS_NAMED);
        // What was dismissed is kept out of sight, so that it does not come back as new when a server fails for a day.
        $DB->delete_records_select(
            self::FINDINGS,
            "courseid = :courseid AND timedismissed = 0 AND timeseen < :started AND type $sql",
            $params + ['courseid' => $run->courseid, 'started' => $run->timestarted]
        );
        $transaction->allow_commit();
    }

    /**
     * Write down how a part of a check-up went, unless a new one has started since.
     *
     * @param \stdClass $run Check-up.
     * @param array $changes Changed fields.
     */
    public static function update(\stdClass $run, array $changes): void {
        global $DB;
        foreach ($changes as $field => $value) {
            $DB->set_field(self::RUNS, $field, $value, ['id' => $run->id, 'timestarted' => $run->timestarted]);
        }
    }

    /**
     * Findings of the last check-up.
     *
     * @param \stdClass $run Check-up.
     * @return \stdClass[] Findings with decoded details, the dismissed ones too.
     */
    public static function get_findings(\stdClass $run): array {
        global $DB;
        // Hints stay until they are looked for again, and links while they are checked again.
        $findings = $DB->get_records_select(
            self::FINDINGS,
            'courseid = :courseid AND (timedismissed = 0 OR timeseen >= :started OR type = :hint)',
            ['courseid' => $run->courseid, 'started' => $run->timestarted, 'hint' => finding::CONTRADICTION],
            'id'
        );
        foreach ($findings as $finding) {
            $finding->detail = json_decode($finding->detail, true) ?: [];
        }
        return $findings;
    }

    /**
     * Dismiss a finding, or take that back.
     *
     * @param \context_course $context Course.
     * @param int $id Finding.
     * @param int $userid User.
     * @param bool $dismiss Whether to dismiss it.
     */
    public static function dismiss(\context_course $context, int $id, int $userid, bool $dismiss): void {
        global $DB;
        $finding = $DB->get_record(self::FINDINGS, ['id' => $id, 'courseid' => $context->instanceid], '*', MUST_EXIST);
        if ((bool)$finding->timedismissed === $dismiss) {
            return;
        }
        $DB->update_record(self::FINDINGS, (object)[
            'id' => $finding->id,
            'dismissedby' => $dismiss ? $userid : 0,
            'timedismissed' => $dismiss ? time() : 0,
        ]);
        $event = $dismiss ? \tool_privateai_checkup\event\finding_dismissed::class
            : \tool_privateai_checkup\event\finding_restored::class;
        $event::create(['context' => $context, 'objectid' => $finding->id, 'userid' => $userid,
            'other' => ['type' => $finding->type]])->trigger();
    }

    /**
     * Forget everything about a course.
     *
     * @param int $courseid Course.
     */
    public static function forget(int $courseid): void {
        global $DB;
        $DB->delete_records(self::FINDINGS, ['courseid' => $courseid]);
        $DB->delete_records(self::RUNS, ['courseid' => $courseid]);
    }

    /**
     * Why the model cannot be asked right now. All other checks work without it.
     *
     * @param \context $context Course.
     * @param int $userid User.
     * @param string $task Task of the engine.
     * @return array Keys message (empty when it can be asked) and url (page where the user can change that, or null).
     */
    public static function obstacle(\context $context, int $userid, string $task = check\contradictions::TASK): array {
        if (!api::is_enabled_for($context, 'teachertools') || !api::is_client_enabled(self::COMPONENT)) {
            return ['message' => get_string($task === picture::TASK ? 'alt:off' : 'hints:off', self::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state($task);
        if (!$engine['ready']) {
            return ['message' => $engine['message'], 'url' => $engine['url']];
        }
        $state = api::get_policy_state($context, $userid);
        return ['message' => $state['resting'] ? $state['message'] : '', 'url' => null];
    }
}
