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

use local_privateai\backend\base;

/**
 * Lets Moodle reach one local AI server without opening anything else in the HTTP security settings.
 *
 * The address is cut out of the blocked ranges (127.0.0.0/8 becomes the ranges around 127.0.0.1) and the port joins the
 * allowed ports. The exact change can be shown first, is written to the configuration log and can be taken back.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class http_security {
    /** @var string Core setting with blocked hosts. */
    public const HOSTS = 'curlsecurityblockedhosts';

    /** @var string Core setting with allowed ports. */
    public const PORTS = 'curlsecurityallowedport';

    /** @var string Own setting that remembers the last change. */
    private const UNDO = 'httpsecurity_previous';

    /**
     * Whether Moodle blocks requests to an address.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_blocked(string $url): bool {
        return (new \core\files\curl_security_helper())->url_is_blocked($url);
    }

    /**
     * What allow() would change.
     *
     * @param string $url Address of a local AI server.
     * @return array[] By setting name, only for settings that change: before, after, removed and added (lists of entries).
     * @throws \moodle_exception When the address is not local.
     */
    public static function plan(string $url): array {
        base::validate_local_endpoint($url);
        if (!self::is_blocked($url)) {
            return [];
        }
        $host = base::host_of($url);
        $hosts = self::entries(self::HOSTS);
        $ports = self::entries(self::PORTS);
        $port = (string)(parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80));
        // An empty list of ports allows every port.
        $newports = $ports && !in_array($port, $ports, true) ? array_merge($ports, [$port]) : $ports;
        $plan = [
            self::HOSTS => [$hosts, self::without($hosts, $host, self::addresses($host))],
            self::PORTS => [$ports, $newports],
        ];
        $changes = [];
        foreach ($plan as $name => [$before, $after]) {
            if ($before !== $after) {
                $changes[$name] = ['before' => $before, 'after' => $after,
                    'removed' => array_values(array_diff($before, $after)),
                    'added' => array_values(array_diff($after, $before))];
            }
        }
        return $changes;
    }

    /**
     * Allow an AI server.
     *
     * @param string $url Address.
     * @return bool Whether anything changed.
     * @throws \moodle_exception When the address is not local or config.php fixes the settings.
     */
    public static function allow(string $url): bool {
        $changes = self::plan($url);
        if (!$changes) {
            return false;
        }
        self::require_writable(array_keys($changes));
        $undo = [];
        foreach ($changes as $name => $change) {
            $undo[$name] = ['before' => self::raw($name), 'after' => implode("\n", $change['after'])];
            self::write($name, $undo[$name]['after']);
        }
        set_config(self::UNDO, json_encode($undo), 'local_privateai');
        return true;
    }

    /**
     * Whether the last change can be taken back. It cannot when somebody edited the settings since.
     *
     * @return bool
     */
    public static function can_undo(): bool {
        $undo = self::last_change();
        foreach ($undo as $name => $change) {
            if (self::raw($name) !== $change['after']) {
                return false;
            }
        }
        return (bool)$undo;
    }

    /**
     * Take back the last change.
     *
     * @throws \moodle_exception When that is no longer possible.
     */
    public static function undo(): void {
        if (!self::can_undo()) {
            throw new \moodle_exception('error:cannotundo', 'local_privateai');
        }
        $undo = self::last_change();
        self::require_writable(array_keys($undo));
        foreach ($undo as $name => $change) {
            self::write($name, $change['before']);
        }
        unset_config(self::UNDO, 'local_privateai');
    }

    /**
     * Split an IPv4 range into the ranges that cover it except one address.
     *
     * @param string $cidr Range such as 127.0.0.0/8.
     * @param string $ip Address to exclude.
     * @return string[] CIDR ranges.
     */
    public static function exclude_ip(string $cidr, string $ip): array {
        [$base, $bits] = explode('/', $cidr) + [1 => '32'];
        $bits = (int)$bits;
        $target = ip2long($ip);
        $network = ip2long($base) & (-1 << (32 - $bits));
        $result = [];
        // Walk from the range down to the single address, keeping the sibling half at each step.
        for ($len = $bits + 1; $len <= 32; $len++) {
            $mask = -1 << (32 - $len);
            $half = $target & $mask;
            $sibling = $half ^ (1 << (32 - $len));
            if (($sibling & (-1 << (32 - $bits))) === $network) {
                $result[] = long2ip($sibling) . '/' . $len;
            }
        }
        return $result;
    }

    /**
     * Blocked entries without a host.
     *
     * @param string[] $entries Entries.
     * @param string $host Host name or address.
     * @param string[] $addresses IPv4 addresses of the host.
     * @return string[]
     */
    private static function without(array $entries, string $host, array $addresses): array {
        $names = array_merge([$host], $addresses);
        // Moodle looks up the name of an address, and 127.0.0.1 is called localhost.
        if (in_array('127.0.0.1', $addresses, true)) {
            $names[] = 'localhost';
        }
        $entries = array_filter($entries, fn(string $entry): bool => !in_array(\core_text::strtolower($entry), $names, true));
        foreach ($addresses as $address) {
            $kept = [];
            foreach ($entries as $entry) {
                $covers = \core\ip_utils::is_ipv4_range($entry) && str_contains($entry, '/') && address_in_subnet($address, $entry);
                $kept = array_merge($kept, $covers ? self::exclude_ip($entry, $address) : [$entry]);
            }
            $entries = $kept;
        }
        return array_values($entries);
    }

    /**
     * Private IPv4 addresses of a host.
     *
     * @param string $host Host name or address.
     * @return string[]
     */
    private static function addresses(string $host): array {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        return array_values(array_filter($addresses, fn(string $ip): bool => base::is_private_ip($ip) && !str_contains($ip, ':')));
    }

    /**
     * Entries of a setting.
     *
     * @param string $name Setting.
     * @return string[]
     */
    private static function entries(string $name): array {
        return array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', self::raw($name)) ?: []), 'strlen'));
    }

    /**
     * Current value of a core setting.
     *
     * @param string $name Setting.
     * @return string
     */
    private static function raw(string $name): string {
        global $CFG;
        return (string)($CFG->$name ?? '');
    }

    /**
     * Save a core setting and log the change like the settings page does.
     *
     * @param string $name Setting.
     * @param string $value Value.
     */
    private static function write(string $name, string $value): void {
        $before = self::raw($name);
        set_config($name, $value);
        add_to_config_log($name, $before, $value, null);
    }

    /**
     * Refuse when config.php fixes a setting.
     *
     * @param string[] $names Settings.
     */
    private static function require_writable(array $names): void {
        global $CFG;
        foreach ($names as $name) {
            if (array_key_exists($name, $CFG->config_php_settings ?? [])) {
                throw new \moodle_exception('error:fixedinconfig', 'local_privateai', '', $name);
            }
        }
    }

    /**
     * The remembered change.
     *
     * @return array By setting: before and after.
     */
    private static function last_change(): array {
        $undo = json_decode((string)get_config('local_privateai', self::UNDO), true);
        return is_array($undo) ? array_intersect_key($undo, [self::HOSTS => 1, self::PORTS => 1]) : [];
    }
}
