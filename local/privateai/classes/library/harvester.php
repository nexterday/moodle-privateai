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

namespace local_privateai\library;

use local_privateai\local\connections;
use local_privateai\local\policy;
use local_privateai\server_exception;
use local_privateai\source\connection_source;

/**
 * Imports the records of a repository in slices: a slice ends with its time, and the next one goes on at the same page.
 *
 * After a complete import, later ones only ask for what changed. Deleted records are announced by repositories that keep
 * track of them. For others, a complete import every three months finds what is gone.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class harvester {
    /** @var int Seconds between two requests. */
    private const PAUSE = 1;

    /** @var int Problems in a row after which an import gives up. */
    public const MAX_TRIES = 5;

    /** @var int Seconds before an import that failed tries again, times the number of failures. */
    private const RETRY_DELAY = 10 * MINSECS;

    /** @var int Seconds an import that gave up rests. */
    private const REST = DAYSECS;

    /** @var int Seconds after which a repository that forgets deletions is read completely again. */
    private const FULL_EVERY = 90 * DAYSECS;

    /**
     * @var int Seconds an import looks back before the last one. Repositories offer changes hours after they were made,
     * with the time of the change, so without this some would never be seen.
     */
    private const OVERLAP = 2 * DAYSECS;

    /** @var array State: run (null between imports), last (date, full, fingerprint), number, rest. */
    private array $state;

    /** @var client Client. */
    private readonly client $client;

    /** @var selection Rules. */
    private readonly selection $selection;

    /**
     * Constructor.
     *
     * @param \stdClass $connection Decoded connection.
     */
    public function __construct(
        /** @var \stdClass Connection. */
        private readonly \stdClass $connection,
    ) {
        $this->state = $connection->state + ['run' => null, 'last' => null, 'number' => 0, 'rest' => 0];
        $this->client = new client($connection);
        $this->selection = new selection($connection->mapping);
    }

    /**
     * Whether an import should start or go on.
     *
     * @param \stdClass $connection Decoded connection.
     * @return bool
     */
    public static function is_due(\stdClass $connection): bool {
        if (($connection->state['rest'] ?? 0) > time()) {
            return false;
        }
        $interval = max(1, (int)($connection->mapping['interval'] ?? 168)) * HOURSECS;
        return !empty($connection->state['run']) || $connection->lastsync + $interval <= time() + 60;
    }

    /**
     * Read pages until the time is up or the import is finished.
     *
     * @param int $deadline When to stop.
     * @param callable $log Called with progress lines.
     * @return int|null Seconds to wait before the next slice, null when the import is finished or gave up.
     */
    public function work(int $deadline, callable $log): ?int {
        if (($this->state['run']['fingerprint'] ?? '') !== $this->fingerprint()) {
            $this->begin();
        }
        do {
            try {
                $finished = $this->read_page();
            } catch (busy_exception $e) {
                return $this->failed($e, $e->delay, $log);
            } catch (\Throwable $e) {
                return $this->failed($e, self::RETRY_DELAY * ($this->state['run']['tries'] + 1), $log);
            }
            $log($this->progress());
            if ($finished) {
                $this->finish();
                return null;
            }
            $this->save();
            if (!\local_privateai\local\transport::get_mock()) {
                sleep(self::PAUSE);
            }
        } while (time() < $deadline && !policy::is_paused_now());
        connections::set_status($this->connection->id, $this->progress());
        return 0;
    }

    /**
     * Start an import: a complete one, or one for the changes since the last.
     */
    private function begin(): void {
        $last = $this->state['last'];
        $fingerprint = $this->fingerprint();
        $forgetful = ($this->connection->config['deletions'] ?? '') !== 'persistent';
        $full = !$last || $last['fingerprint'] !== $fingerprint || ($forgetful && $last['full'] < time() - self::FULL_EVERY);
        $from = (int)($this->connection->config['from'] ?? 0);
        $this->state['number']++;
        $this->state['run'] = [
            'fingerprint' => $fingerprint,
            'full' => $full,
            'from' => $full ? $from : max($from, $last['date'] - self::OVERLAP),
            'date' => 0,
            'started' => time(),
            'tries' => 0,
        ] + self::counters();
    }

    /**
     * Counters and place of an import that has read nothing yet.
     *
     * @return array
     */
    private static function counters(): array {
        return ['token' => '', 'total' => null, 'seen' => 0, 'kept' => 0, 'deleted' => 0, selection::NODESCRIPTION => 0,
            selection::LICENCE => 0, selection::OTHER => 0];
    }

    /**
     * Read a page.
     *
     * @return bool True when it was the last one.
     */
    private function read_page(): bool {
        $run = &$this->state['run'];
        $page = $this->client->records($run['from'], $run['token']);
        if ($run['token'] !== '' && $page['token'] === $run['token']) {
            // The same page for ever.
            throw new \moodle_exception('error:librarytoken', 'local_privateai');
        }
        [$keep, $gone] = $this->sort_out($page['records']);
        $run['deleted'] += papers::store($this->connection->id, $keep, $gone, $this->state['number']);
        $run['kept'] += count($keep);
        $run['total'] ??= $page['total'];
        $run['date'] = $run['date'] ?: ((int)strtotime($page['date']) ?: $run['started']);
        $run['token'] = $page['token'];
        $run['tries'] = 0;
        return $page['token'] === '' || $run['seen'] >= connection_source::MAX_RECORDS;
    }

    /**
     * Decide which records of a page are kept, and count the others.
     *
     * @param array[] $records Records.
     * @return array Records to keep, and identifiers of papers that do not belong into the library.
     */
    private function sort_out(array $records): array {
        $keep = [];
        $gone = [];
        foreach ($records as $record) {
            if ($record['identifier'] === '') {
                continue;
            }
            $this->state['run']['seen']++;
            $reason = $record['deleted'] ? '' : $this->selection->reason($record);
            if ($reason !== '') {
                $this->state['run'][$reason]++;
            }
            if ($record['deleted'] || $reason !== '') {
                $gone[] = $record['identifier'];
            } else {
                $keep[] = $record;
            }
        }
        return [$keep, $gone];
    }

    /**
     * Clean up after the last page and remember where the next import starts.
     */
    private function finish(): void {
        $run = $this->state['run'];
        // A list that was cut off says nothing about the papers that were not on it.
        if ($run['full'] && $run['token'] === '') {
            $run['deleted'] += papers::remove_unseen($this->connection->id, $this->state['number']);
        }
        $this->state['last'] = ['date' => $run['date'], 'fingerprint' => $run['fingerprint'],
            'full' => $run['full'] ? $run['started'] : $this->state['last']['full']];
        $this->state['run'] = null;
        $this->state['rest'] = 0;
        $this->save();
        $status = get_string($run['token'] === '' ? 'library:status' : 'library:statuscut', 'local_privateai', $run);
        connections::set_status($this->connection->id, $status, true);
    }

    /**
     * Wait after a problem, or give up after too many.
     *
     * @param \Throwable $e Problem.
     * @param int $delay Seconds to wait.
     * @param callable $log Called with progress lines.
     * @return int|null Seconds to wait, null when the import gave up.
     */
    private function failed(\Throwable $e, int $delay, callable $log): ?int {
        $run = &$this->state['run'];
        $tries = ++$run['tries'];
        $log('  ' . server_exception::detail_of($e));
        if ($e instanceof \moodle_exception && $e->errorcode === 'error:librarytoken') {
            // The repository forgot where the import was. Papers that are here already stay.
            $run = self::counters() + $run;
        }
        $over = $tries >= self::MAX_TRIES;
        if ($over) {
            $this->state['run'] = null;
            $this->state['rest'] = time() + self::REST;
        }
        $this->save();
        $waits = $e instanceof busy_exception && !$over;
        connections::set_status($this->connection->id, $waits
            ? get_string('library:waiting', 'local_privateai', userdate(time() + $delay))
            : get_string('conn:syncfailed', 'local_privateai', server_exception::detail_of($e)));
        return $over ? null : $delay;
    }

    /**
     * What an import did so far.
     *
     * @return string
     */
    private function progress(): string {
        $run = $this->state['run'];
        return get_string('library:progress', 'local_privateai', ['total' => $run['total'] ?? '?'] + $run);
    }

    /**
     * Identifies the selection. Another one needs a complete import.
     *
     * @return string
     */
    private function fingerprint(): string {
        $config = array_intersect_key($this->connection->config, array_flip(['url', 'format', 'set', 'from']));
        $rules = array_diff_key($this->connection->mapping, ['interval' => 1, 'papertext' => 1]);
        ksort($config);
        ksort($rules);
        return sha1(json_encode([$config, $rules]));
    }

    /**
     * Keep the state.
     */
    private function save(): void {
        connections::set_state($this->connection->id, $this->state);
    }
}
