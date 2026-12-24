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

/**
 * What the page of the gateway shows.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /**
     * Address programs use.
     *
     * @return string
     */
    public static function address(): string {
        return (new \moodle_url('/admin/tool/privateai_gateway/api.php'))->out(false) . '/v1';
    }

    /**
     * Context of the template tool_privateai_gateway/keys.
     *
     * @param string $newkey Key that was just made, empty for none.
     * @return array
     */
    public static function export(string $newkey = ''): array {
        $numbers = quota::overview();
        $format = static fn(mixed $number): string => number_format((float)$number, 0, '', ' ');
        $keys = [];
        foreach (keys::get_all() as $id => $key) {
            $today = $numbers['today'][$id] ?? null;
            $month = $numbers['month'][$id] ?? null;
            $expired = (int)$key->timeexpires && (int)$key->timeexpires <= time();
            $keys[] = [
                'id' => (int)$id,
                'name' => format_string($key->name, true, ['escape' => false]),
                'hint' => $key->hint,
                'on' => $key->enabled && !$expired,
                'expired' => $expired,
                'expires' => (int)$key->timeexpires
                    ? userdate((int)$key->timeexpires, get_string('strftimedate', 'langconfig')) : '',
                'today' => $format($today->requests ?? 0),
                'limit' => (int)$key->dailyrequests ? $format($key->dailyrequests) : '',
                'month' => $format($month->requests ?? 0),
                'tokens' => $format(($month->tokensin ?? 0) + ($month->tokensout ?? 0)),
                'refused' => $format($month->refused ?? 0),
                'anywhere' => (string)$key->addresses === '',
                'inexams' => !$key->restsinexams,
                'editurl' => (new \moodle_url('/admin/tool/privateai_gateway/edit.php', ['id' => $id]))->out(false),
            ];
        }
        return [
            'open' => keys::is_open(),
            'insecure' => !is_https(),
            'address' => self::address(),
            'chatmodel' => gateway::CHAT,
            'embedmodel' => gateway::EMBED,
            'newkey' => $newkey,
            'keys' => $keys,
            'haskeys' => (bool)$keys,
            'sesskey' => sesskey(),
            'actionurl' => (new \moodle_url('/admin/tool/privateai_gateway/index.php'))->out(false),
            'addurl' => (new \moodle_url('/admin/tool/privateai_gateway/edit.php'))->out(false),
        ];
    }
}
