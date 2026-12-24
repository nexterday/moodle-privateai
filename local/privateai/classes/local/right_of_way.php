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

namespace local_privateai\local;

use local_privateai\backend\backend_interface;
use local_privateai\config;

/**
 * Lets people who wait for an answer go before background work.
 *
 * An AI server with one model answers one request after the other, so a long background request keeps everybody waiting. Background
 * work therefore starts no request while somebody waits, and gives up a request it has started and asks again later. Both have a
 * limit: on a busy site, background work gets slower, but it always goes on.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class right_of_way {
    /** @var int Seconds a request waits at most before it starts, and as long again after it was given up. */
    public const LONGEST_WAIT = 120;

    /** @var int How often one request is given up at most. */
    public const MOST_STOPS = 3;

    /** @var float Seconds between two looks at the people who wait. */
    private const PAUSE = 1.0;

    /** @var bool|null What a test says about the current process. */
    private static ?bool $background = null;

    /** @var float Seconds left to wait. */
    private float $left = self::LONGEST_WAIT;

    /** @var int Requests given up. */
    private int $stops = 0;

    /**
     * Constructor.
     *
     * @param \Closure|null $sleep Waits for a number of seconds, for tests.
     */
    public function __construct(
        /** @var \Closure|null Waits. */
        private readonly ?\Closure $sleep = null
    ) {
    }

    /**
     * Whether this process works in the background and nobody looks at it.
     *
     * @return bool
     */
    public static function is_background(): bool {
        return self::$background ?? (CLI_SCRIPT && !PHPUNIT_TEST);
    }

    /**
     * Say in a test whether the process works in the background.
     *
     * @param bool|null $background Null for the usual check.
     */
    public static function set_background(?bool $background): void {
        if (!PHPUNIT_TEST) {
            throw new \coding_exception('Only for tests');
        }
        self::$background = $background;
    }

    /**
     * Whether this process has to let people go first.
     *
     * @return bool
     */
    private static function applies(): bool {
        return self::is_background() && config::get('peoplefirst', 1);
    }

    /**
     * Wait until nobody waits for an answer, or the time is up.
     */
    public function wait(): void {
        while ($this->left > 0 && self::applies() && waiting_line::is_anybody()) {
            $this->left -= self::PAUSE;
            $this->sleep ? ($this->sleep)(self::PAUSE) : usleep((int)(self::PAUSE * 1000000));
        }
    }

    /**
     * Put messages to a model, and give way to people who start to wait in the meantime.
     *
     * @param backend_interface $backend Backend.
     * @param array $messages Messages.
     * @param array $options Options for the model.
     * @return array Result, see backend_interface::chat().
     */
    public function chat(backend_interface $backend, array $messages, array $options): array {
        // Not every server can write the call of a tool in pieces.
        while (self::applies() && empty($options['tools']) && $this->stops < self::MOST_STOPS && $this->left > 0) {
            $looked = microtime(true);
            try {
                // The answer comes in pieces, because only then the server notices that nobody wants the rest.
                return $backend->chat_stream($messages, static function () use (&$looked): void {
                    if (microtime(true) - $looked < self::PAUSE && !PHPUNIT_TEST) {
                        return;
                    }
                    $looked = microtime(true);
                    if (waiting_line::is_anybody()) {
                        throw new gave_way();
                    }
                }, $options);
            } catch (gave_way) {
                // Nothing keeps the exception, so the connection is closed here and the server stops writing.
                $this->stops++;
                $this->wait();
            }
        }
        return $backend->chat($messages, $options);
    }
}
