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

use local_privateai\config;

/**
 * An answer while it is being written, for sites whose web server holds streamed text back.
 *
 * The request that writes the answer saves the text so far a few times per second, and the browser asks for it once per
 * second. The text stays in the cache for a few minutes at most and only its owner can read it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partial_answer {
    /** @var string Nothing was written yet. */
    public const WAITING = 'waiting';

    /** @var string The answer is being written. */
    public const WRITING = 'writing';

    /** @var string The answer is complete. */
    public const DONE = 'done';

    /** @var string The request failed. */
    public const FAILED = 'failed';

    /** @var string Ending of the key that asks the writer to stop. */
    private const STOP = '_stop';

    /** @var float Seconds between two saves. */
    private const INTERVAL = 0.4;

    /** @var array State shared with the reader. */
    private array $data = ['state' => self::WRITING, 'text' => '', 'html' => '', 'message' => '', 'sources' => [],
        'nosource' => false, 'cards' => []];

    /** @var float Time of the last save. */
    private float $saved = 0.0;

    /**
     * Constructor.
     *
     * @param int $userid Owner.
     * @param string $pollid Random id chosen by the browser, see is_valid_id().
     */
    public function __construct(
        /** @var int Owner. */
        private readonly int $userid,
        /** @var string Random id. */
        private readonly string $pollid
    ) {
    }

    /**
     * Whether an id has the expected form.
     *
     * @param string $pollid Id.
     * @return bool
     */
    public static function is_valid_id(string $pollid): bool {
        return (bool)preg_match('/^[a-z0-9]{16,64}$/i', $pollid);
    }

    /**
     * Take an event of the answer.
     *
     * @param string $type Event: sources, cards, token or tool.
     * @param mixed $data Data.
     * @throws \moodle_exception When the owner stopped the answer.
     */
    public function event(string $type, mixed $data): void {
        if ($type === 'token') {
            $this->data['text'] .= $data;
            if (microtime(true) - $this->saved < self::INTERVAL) {
                return;
            }
        } else if ($type === 'sources' || $type === 'cards') {
            $this->data[$type] = $data;
        }
        if (self::cache()->get(self::key($this->userid, $this->pollid) . self::STOP)) {
            self::cache()->delete(self::key($this->userid, $this->pollid) . self::STOP);
            throw new \moodle_exception('error:answerstopped', 'local_privateai');
        }
        $this->save();
    }

    /**
     * The answer is complete.
     *
     * @param string $html Cleaned HTML.
     * @param array[] $sources Sources, cleaned.
     * @param bool $nosource Whether the answer names none.
     */
    public function finish(string $html, array $sources = [], bool $nosource = false): void {
        $this->data = ['state' => self::DONE, 'html' => $html, 'sources' => $sources, 'nosource' => $nosource] + $this->data;
        $this->save();
    }

    /**
     * The request failed.
     *
     * @param string $message Message for the user.
     */
    public function fail(string $message): void {
        $this->data = ['state' => self::FAILED, 'message' => $message] + $this->data;
        $this->save();
    }

    /**
     * Ask the request that writes an answer to end. It does so with the next word of the model.
     *
     * @param int $userid Owner.
     * @param string $pollid Id.
     */
    public static function stop(int $userid, string $pollid): void {
        self::cache()->set(self::key($userid, $pollid) . self::STOP, 1);
    }

    /**
     * Read an answer. It is forgotten as soon as its last state was read, or after ten minutes when it is kept.
     *
     * @param int $userid Owner.
     * @param string $pollid Id.
     * @param bool $keep Keep it for a caller that can lose the answer on its way, such as a phone.
     * @return array Keys: state, text, html, message, sources, nosource, cards.
     */
    public static function read(int $userid, string $pollid, bool $keep = false): array {
        $cache = self::cache();
        $key = self::key($userid, $pollid);
        $data = $cache->get($key);
        if (!is_array($data)) {
            return ['state' => self::WAITING, 'text' => '', 'html' => '', 'message' => '', 'sources' => [],
                'nosource' => false, 'cards' => []];
        }
        if ($data['state'] === self::WRITING && $data['time'] < time() - config::timeout() - MINSECS) {
            // The request ended without a word, for example because the web server stopped it.
            $data = ['state' => self::FAILED, 'message' => get_string('error:generic', 'local_privateai')] + $data;
        }
        if ($data['state'] !== self::WRITING && !$keep) {
            $cache->delete($key);
        }
        unset($data['time']);
        return $data;
    }

    /**
     * Save the current state.
     */
    private function save(): void {
        $this->saved = microtime(true);
        self::cache()->set(self::key($this->userid, $this->pollid), $this->data + ['time' => time()]);
    }

    /**
     * Cache key.
     *
     * @param int $userid Owner.
     * @param string $pollid Id.
     * @return string
     */
    private static function key(int $userid, string $pollid): string {
        return $userid . '_' . $pollid;
    }

    /**
     * Cache.
     *
     * @return \cache_application
     */
    private static function cache(): \cache_application {
        return \cache::make('local_privateai', 'partialanswers');
    }
}
