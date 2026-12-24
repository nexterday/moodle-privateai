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

namespace tool_privateai_gateway\local;

use tool_privateai_gateway\event\key_changed;

/**
 * Access keys of programs outside of Moodle.
 *
 * A key is shown once, when it is made. Only its hash is stored. A key has 40 random characters, so the hash needs no salt.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class keys {
    /** @var string This plugin. */
    public const COMPONENT = 'tool_privateai_gateway';

    /** @var string Table. */
    public const TABLE = 'tool_privateai_gateway_key';

    /** @var string Capability. */
    public const CAPABILITY = 'tool/privateai_gateway:manage';

    /** @var int Most requests of a key at the same time. Each one keeps a process of the web server busy. */
    public const MAX_PARALLEL = 8;

    /** @var string First characters of every key, so that a lost one is recognised. */
    private const PREFIX = 'pai_';

    /** @var string[] Fields a person can change. */
    private const FIELDS = ['name', 'enabled', 'maychat', 'mayembed', 'dailyrequests', 'dailytokens', 'maxparallel', 'addresses',
        'restsinexams', 'timeexpires'];

    /**
     * Whether the gateway is switched on.
     *
     * @return bool
     */
    public static function is_open(): bool {
        return (bool)get_config(self::COMPONENT, 'open');
    }

    /**
     * Switch the gateway on or off.
     *
     * @param bool $open On.
     */
    public static function set_open(bool $open): void {
        $before = get_config(self::COMPONENT, 'open');
        set_config('open', (int)$open, self::COMPONENT);
        add_to_config_log('open', $before === false ? null : $before, (string)(int)$open, self::COMPONENT);
    }

    /**
     * All keys, by name.
     *
     * @return \stdClass[]
     */
    public static function get_all(): array {
        global $DB;
        return $DB->get_records(self::TABLE, null, 'name, id');
    }

    /**
     * A key.
     *
     * @param int $id Id.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Save a key.
     *
     * @param \stdClass $data Fields of the form.
     * @param int $id Key to change, 0 for a new one.
     * @return array Id, and the key itself when it is new. It cannot be read again.
     */
    public static function save(\stdClass $data, int $id = 0): array {
        global $DB, $USER;
        $record = (object)array_intersect_key((array)$data, array_flip(self::FIELDS));
        $record->addresses = implode(',', self::split((string)($record->addresses ?? '')));
        $record->maxparallel = max(1, min(self::MAX_PARALLEL, (int)($record->maxparallel ?? 2)));
        $record->usermodified = (int)$USER->id;
        $record->timemodified = time();
        if ($id) {
            $record->id = (int)self::get($id)->id;
            $DB->update_record(self::TABLE, $record);
            self::log($id, 'updated');
            return [$id, ''];
        }
        [$key, $secret] = self::make();
        $record = (object)((array)$record + $secret + ['timecreated' => time()]);
        $id = (int)$DB->insert_record(self::TABLE, $record);
        self::log($id, 'created');
        return [$id, $key];
    }

    /**
     * Replace the secret of a key. The old one stops working at once.
     *
     * @param int $id Id.
     * @return string The new key. It cannot be read again.
     */
    public static function renew(int $id): string {
        global $DB, $USER;
        [$key, $secret] = self::make();
        $DB->update_record(self::TABLE, (object)(['id' => (int)self::get($id)->id, 'usermodified' => (int)$USER->id,
            'timemodified' => time()] + $secret));
        self::log($id, 'renewed');
        return $key;
    }

    /**
     * Delete a key and its numbers.
     *
     * @param int $id Id.
     */
    public static function delete(int $id): void {
        global $DB;
        self::get($id);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(quota::TABLE, ['keyid' => $id]);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        $transaction->allow_commit();
        self::log($id, 'deleted');
    }

    /**
     * Find out which key a program sent, and whether it may be used from there now.
     *
     * @param string $sent Key as it was sent.
     * @param string $address Address of the program.
     * @return \stdClass Record of the key.
     * @throws refusal
     */
    public static function check(string $sent, string $address): \stdClass {
        global $DB;
        $key = str_starts_with($sent, self::PREFIX)
            ? $DB->get_record(self::TABLE, ['keyhash' => hash('sha256', $sent)]) : false;
        if (!$key || !$key->enabled) {
            throw new refusal(401, 'invalid_api_key', 'The access key is missing, wrong or switched off.');
        }
        if ((int)$key->timeexpires && (int)$key->timeexpires <= time()) {
            throw new refusal(401, 'expired_api_key', 'The access key has expired. Ask the administrator for a new one.');
        }
        if ((string)$key->addresses !== '' && !address_in_subnet($address, $key->addresses)) {
            throw new refusal(403, 'address_not_allowed', 'This access key cannot be used from this address.');
        }
        return $key;
    }

    /**
     * Addresses in a text, one per line or separated by commas.
     *
     * @param string $text Text.
     * @return string[]
     */
    public static function split(string $text): array {
        return array_values(array_unique(preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY)));
    }

    /**
     * Whether a text is an address or a range of addresses.
     *
     * @param string $text Text.
     * @return bool
     */
    public static function is_address(string $text): bool {
        return \core\ip_utils::is_ip_address($text) || \core\ip_utils::is_ipv4_range($text)
            || \core\ip_utils::is_ipv6_range($text);
    }

    /**
     * Make a secret.
     *
     * @return array The key, and the fields to store.
     */
    private static function make(): array {
        $key = self::PREFIX . random_string(40);
        return [$key, ['keyhash' => hash('sha256', $key), 'hint' => substr($key, -4)]];
    }

    /**
     * Log a change.
     *
     * @param int $id Key.
     * @param string $action created, updated, renewed or deleted.
     */
    private static function log(int $id, string $action): void {
        key_changed::create(['objectid' => $id, 'context' => \context_system::instance(), 'other' => ['action' => $action]])
            ->trigger();
    }
}
