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

namespace block_privateai\privacy;

use block_privateai\local\tickets;
use block_privateai\local\warmup;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider of the classroom block. What is sent to a model is described by the hub.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] People of a course, one query for each field that names somebody. */
    private const PEOPLE = [
        'SELECT userid, courseid FROM {' . warmup::TABLE . '}',
        'SELECT userid, courseid FROM {' . tickets::TABLE . '}',
        'SELECT a.userid, t.courseid FROM {' . tickets::ANSWERS . '} a JOIN {' . tickets::TABLE . '} t ON t.id = a.ticketid',
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(warmup::TABLE, [
            'userid' => 'privacy:userid',
            'questionid' => 'privacy:card:questionid',
            'step' => 'privacy:card:step',
            'timedue' => 'privacy:card:timedue',
            'timemodified' => 'privacy:card:timemodified',
        ], 'privacy:card');
        $collection->add_database_table(tickets::TABLE, [
            'userid' => 'privacy:ticket:userid',
            'title' => 'privacy:ticket:title',
            'questions' => 'privacy:ticket:questions',
            'timecreated' => 'privacy:ticket:timecreated',
        ], 'privacy:ticket');
        $collection->add_database_table(tickets::ANSWERS, [
            'userid' => 'privacy:userid',
            'choices' => 'privacy:answer:choices',
            'timecreated' => 'privacy:answer:timecreated',
        ], 'privacy:answer');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::PEOPLE as $people) {
            $list->add_from_sql(
                "SELECT ctx.id FROM {context} ctx JOIN ($people) p ON p.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND p.userid = :userid",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            foreach (self::PEOPLE as $people) {
                $userlist->add_from_sql(
                    'userid',
                    "SELECT p.userid FROM ($people) p WHERE p.courseid = :courseid AND p.userid > 0",
                    ['courseid' => $context->instanceid]
                );
            }
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $person = ['courseid' => $context->instanceid, 'userid' => $userid];
            $answers = $DB->get_records_sql('SELECT a.id, a.choices, a.timecreated, t.title, t.questions
                   FROM {' . tickets::ANSWERS . '} a JOIN {' . tickets::TABLE . '} t ON t.id = a.ticketid
                  WHERE t.courseid = :courseid AND a.userid = :userid ORDER BY a.id', $person);
            writer::with_context($context)->export_data([get_string('pluginname', 'block_privateai')], (object)[
                'warmup' => array_values(array_map(static fn(\stdClass $card): array => [
                    'question' => (int)$card->questionid,
                    'known' => (int)$card->step,
                    'due' => $card->timedue ? transform::datetime($card->timedue) : '',
                    'time' => transform::datetime($card->timemodified),
                ], $DB->get_records(warmup::TABLE, $person, 'id'))),
                'tickets' => array_values(array_map(static fn(\stdClass $ticket): array => [
                    'title' => $ticket->title,
                    'questions' => json_decode($ticket->questions, true),
                    'time' => transform::datetime($ticket->timecreated),
                ], $DB->get_records(tickets::TABLE, $person, 'id'))),
                'answers' => array_values(array_map(static function (\stdClass $answer): array {
                    $questions = json_decode($answer->questions, true);
                    $chosen = [];
                    foreach (json_decode($answer->choices, true) as $i => $choice) {
                        $chosen[] = ['question' => $questions[$i]['text'], 'answer' => $questions[$i]['options'][$choice] ?? ''];
                    }
                    return ['title' => $answer->title, 'answers' => $chosen, 'time' => transform::datetime($answer->timecreated)];
                }, $answers)),
            ]);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \context_course) {
            warmup::forget((int)$context->instanceid);
            tickets::forget((int)$context->instanceid);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::remove($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::remove($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete what learners did, and forget who opened a ticket.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function remove(\context $context, array $userids): void {
        global $DB;
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select(warmup::TABLE, "courseid = :courseid AND userid $sql", $params);
        $DB->delete_records_select(
            tickets::ANSWERS,
            'ticketid IN (SELECT id FROM {' . tickets::TABLE . "} WHERE courseid = :courseid) AND userid $sql",
            $params
        );
        $DB->set_field_select(tickets::TABLE, 'userid', 0, "courseid = :courseid AND userid $sql", $params);
    }
}
