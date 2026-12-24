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

/**
 * Installs or updates the plugins of the Private AI suite on a Moodle server, from the command line.
 *
 * The file in a release belongs to that release: bin/build-release.sh fills in the release and the checksum of the suite zip.
 *
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Release the script belongs to. */
const PRIVATEAI_RELEASE = '@RELEASE@';
/** Name of the suite zip. */
const PRIVATEAI_ZIP = '@ZIP@';
/** Checksum of the suite zip. */
const PRIVATEAI_SHA256 = '@SHA256@';
/** Main plugin, which all others need. */
const PRIVATEAI_HUB = 'local_privateai';

/** Help text. */
const PRIVATEAI_HELP = <<<'TEXT'
Installs or updates the Private AI plugins on this server.

Usage: php privateai-install.php [options]

  --moodle=DIR      Folder of Moodle, the one with config.php (default: the current folder)
  --plugins=LIST    "all", or components separated by commas; plugins they need are added
  --zip=FILE        Use a suite zip that is already on this server instead of downloading it
  --backup=DIR      Where replaced plugin folders go (default: privateai-backup in your home folder)
  --user=NAME       User of the web server, who runs the upgrade (default: owner of the data folder)
  --no-upgrade      Only copy the plugins, do not start Moodle's upgrade
  --dry-run         Show what would happen and change nothing
  --yes             Do not ask
  --help            This text

Back up the database and the code first. The script makes no backup of the database.

TEXT;

/**
 * Stop with a message.
 *
 * @param string $message Message.
 */
function privateai_stop(string $message): never {
    fwrite(STDERR, "\nStopped: $message\n");
    exit(1);
}

/**
 * Ask a question on the terminal.
 *
 * @param string $question Question.
 * @return string Answer.
 */
function privateai_ask(string $question): string {
    echo $question . ' ';
    $answer = fgets(STDIN);
    if ($answer === false) {
        privateai_stop('nobody answered. Use --plugins and --yes to run without questions.');
    }
    return trim($answer);
}

/**
 * Read the options.
 *
 * @param array $arguments Arguments without the name of the script.
 * @return array Options.
 */
function privateai_options(array $arguments): array {
    $options = ['moodle' => getcwd(), 'plugins' => '', 'zip' => '', 'backup' => '', 'user' => ''];
    $switches = ['no-upgrade' => false, 'dry-run' => false, 'yes' => false, 'help' => false];
    foreach ($arguments as $argument) {
        if (preg_match('/^--([a-z-]+)=(.+)$/', $argument, $found) && isset($options[$found[1]])) {
            $options[$found[1]] = $found[2];
        } else if (preg_match('/^--([a-z-]+)$/', $argument, $found) && isset($switches[$found[1]])) {
            $switches[$found[1]] = true;
        } else {
            privateai_stop("unknown option $argument. See --help.");
        }
    }
    return $options + $switches;
}

/**
 * Read values of a version.php as text. The file is not run.
 *
 * @param string $code Content of the file.
 * @return array Component, version, requires, supported, dependencies.
 */
function privateai_version(string $code): array {
    $read = fn(string $pattern): string => preg_match($pattern, $code, $found) ? $found[1] : '';
    preg_match_all("/'([a-z0-9_]+)'\s*=>\s*(\d+)/", $read('/^\$plugin->dependencies\s*=\s*\[(.*?)\];/ms'), $needs);
    preg_match_all('/\d+/', $read('/^\$plugin->supported\s*=\s*\[(.*?)\];/ms'), $supported);
    return [
        'component' => $read("/^\\\$plugin->component\s*=\s*'([a-z0-9_]+)'/m"),
        'version' => (int)$read('/^\$plugin->version\s*=\s*(\d+)/m'),
        'requires' => (int)$read('/^\$plugin->requires\s*=\s*(\d+)/m'),
        'supported' => array_map('intval', $supported[0]),
        'needs' => array_combine($needs[1], array_map('intval', $needs[2])),
    ];
}

/**
 * Find out about the Moodle site.
 *
 * @param string $folder Folder of Moodle.
 * @return array Root, folder of the code, version, branch, data folder.
 */
function privateai_moodle(string $folder): array {
    $root = realpath($folder);
    if ($root && basename($root) === 'public' && is_file(dirname($root) . '/config.php')) {
        $root = dirname($root);
    }
    if (!$root || !is_file("$root/config.php")) {
        privateai_stop("there is no installed Moodle (config.php) in $folder. Name its folder with --moodle=DIR.");
    }
    $code = is_file("$root/public/version.php") ? "$root/public" : $root;
    $text = is_file("$code/version.php") ? file_get_contents("$code/version.php") : '';
    $known = preg_match('/^\$version\s*=\s*(\d+)/m', $text, $version) && preg_match("/^\\\$branch\s*=\s*'(\d+)'/m", $text, $branch);
    if (!$known) {
        privateai_stop("the version of Moodle in $code cannot be read.");
    }
    preg_match('/^\s*\$CFG->dataroot\s*=\s*([\'"])([^\'"$]+)\1\s*;/m', file_get_contents("$root/config.php"), $data);
    return ['root' => $root, 'code' => $code, 'version' => (int)$version[1], 'branch' => (int)$branch[1], 'data' => $data[2] ?? ''];
}

/**
 * Get the suite zip and compare it with the checksum of the release.
 *
 * @param string $file Zip on this server, or an empty text to download it.
 * @param string $work Folder for temporary files.
 * @return string Path of the checked zip.
 */
function privateai_zip(string $file, string $work): string {
    $copy = "$work/suite.zip";
    if ($file !== '') {
        // The copy is checked and used, so nobody can change the file in between.
        if (!is_file($file) || !copy($file, $copy)) {
            privateai_stop("$file cannot be read.");
        }
    } else {
        $url = 'https://github.com/nexterday/moodle-privateai/releases/download/v' . PRIVATEAI_RELEASE . '/' . PRIVATEAI_ZIP;
        echo "Downloading $url\n";
        $handle = fopen($copy, 'wb');
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 600,
            CURLOPT_USERAGENT => 'privateai-install',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_XFERINFOFUNCTION => fn($curl, $total, $loaded): int => $loaded > 100 * 1024 * 1024 ? 1 : 0,
        ]);
        $done = curl_exec($curl);
        $error = curl_error($curl);
        fclose($handle);
        if (!$done) {
            privateai_stop("the download failed ($error). Without internet, copy " . PRIVATEAI_ZIP . ' here and use --zip=FILE.');
        }
    }
    if (!hash_equals(PRIVATEAI_SHA256, hash_file('sha256', $copy))) {
        privateai_stop('the zip is damaged or belongs to another release, its checksum is not the one of ' . PRIVATEAI_RELEASE);
    }
    return $copy;
}

/**
 * Unpack the suite and read what is in it.
 *
 * @param string $file Checked zip.
 * @param string $target Empty folder.
 * @return array Component => values of version.php and the path in Moodle.
 */
function privateai_unpack(string $file, string $target): array {
    $zip = new ZipArchive();
    if ($zip->open($file) !== true || !$zip->extractTo($target)) {
        privateai_stop('the zip cannot be unpacked. Is there enough space?');
    }
    $plugins = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (basename($name) === 'version.php') {
            $plugin = privateai_version($zip->getFromIndex($i));
            $plugins[$plugin['component']] = $plugin + ['path' => dirname($name)];
        }
    }
    $zip->close();
    if (!isset($plugins[PRIVATEAI_HUB])) {
        privateai_stop('the zip does not hold the Private AI suite.');
    }
    ksort($plugins);
    return [PRIVATEAI_HUB => $plugins[PRIVATEAI_HUB]] + $plugins;
}

/**
 * Let the administrator choose plugins.
 *
 * @param string $wanted Value of the option, or an empty text to ask.
 * @param array $plugins Plugins that run on this Moodle.
 * @param array $toonew Components that need a newer Moodle.
 * @return string[] Components.
 */
function privateai_choose(string $wanted, array $plugins, array $toonew): array {
    if ($wanted === '') {
        $names = array_keys($plugins);
        echo "\nPlugins for this Moodle:\n";
        foreach ($names as $i => $name) {
            printf("  %2d  %s%s\n", $i + 1, $name, $plugins[$name]['installed'] ? ' (installed)' : '');
        }
        $answer = privateai_ask("\nWhich ones? Enter = all, or numbers such as 1,3,4:");
        $wanted = $answer === '' ? 'all' : implode(',', array_map(
            fn(string $number): string => $names[(int)$number - 1] ?? privateai_stop("there is no number $number."),
            preg_split('/[\s,]+/', $answer, -1, PREG_SPLIT_NO_EMPTY)
        ));
    }
    $chosen = $wanted === 'all' ? array_keys($plugins) : preg_split('/[\s,]+/', $wanted, -1, PREG_SPLIT_NO_EMPTY);
    // Plugins that are there already are updated as well: all of them have to fit together.
    $chosen = array_merge($chosen, array_keys(array_filter($plugins, fn(array $plugin): bool => $plugin['installed'] > 0)));
    for ($i = 0; $i < count($chosen); $i++) {
        if (in_array($chosen[$i], $toonew)) {
            privateai_stop("$chosen[$i] needs a newer Moodle.");
        }
        if (!isset($plugins[$chosen[$i]])) {
            privateai_stop("there is no plugin $chosen[$i] in this release.");
        }
        foreach (array_keys($plugins[$chosen[$i]]['needs']) as $need) {
            isset($plugins[$need]) && $chosen[] = $need;
        }
    }
    return array_values(array_intersect(array_keys($plugins), $chosen));
}

/**
 * Stop when a folder must not be replaced.
 *
 * @param string $name Component.
 * @param array $plugin Plugin.
 * @param string $folder Its folder in Moodle.
 */
function privateai_check_folder(string $name, array $plugin, string $folder): void {
    if (is_link($folder) || file_exists("$folder/.git")) {
        privateai_stop("$folder is a link or a Git checkout. Update it the way it was installed.");
    }
    if (is_dir($folder) && !$plugin['installed']) {
        privateai_stop("$folder exists, but does not hold $name.");
    }
    if ($plugin['installed'] > $plugin['version']) {
        privateai_stop("$name is newer here than in this release. Moodle cannot go back to an older version.");
    }
    if (!is_dir(dirname($folder)) || !is_writable(dirname($folder))) {
        privateai_stop('you may not write to ' . dirname($folder) . '. Run the script as the owner of the code, or with sudo.');
    }
}

/**
 * Copy or delete a folder with everything in it.
 *
 * @param string $from Folder.
 * @param string $to Target, or an empty text to delete the folder.
 */
function privateai_walk(string $from, string $to = ''): void {
    $mode = $to === '' ? RecursiveIteratorIterator::CHILD_FIRST : RecursiveIteratorIterator::SELF_FIRST;
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), $mode);
    if ($to !== '' && !is_dir($to) && !mkdir($to, 0755, true)) {
        throw new RuntimeException("$to cannot be created");
    }
    foreach ($items as $item) {
        $folder = $item->isDir() && !$item->isLink();
        if ($to === '') {
            $done = $folder ? rmdir($item->getPathname()) : unlink($item->getPathname());
        } else {
            $target = $to . '/' . $items->getSubPathname();
            $done = $folder ? (is_dir($target) || mkdir($target, 0755)) : copy($item->getPathname(), $target);
        }
        if (!$done) {
            throw new RuntimeException($item->getPathname() . ' cannot be ' . ($to === '' ? 'deleted' : 'copied'));
        }
    }
    $to === '' && rmdir($from);
}

/**
 * Give new files the rights and the owner that the code of Moodle has.
 *
 * @param string $folder New folder.
 * @param string $model File of Moodle.
 */
function privateai_own(string $folder, string $model): void {
    $root = function_exists('posix_geteuid') && posix_geteuid() === 0;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $paths = array_merge([$folder], array_map('strval', iterator_to_array($items, false)));
    foreach ($paths as $path) {
        chmod($path, is_dir($path) ? 0755 : 0644);
        $root && chown($path, fileowner($model)) && chgrp($path, filegroup($model));
    }
}

/**
 * Put the plugins in place. When something fails, everything is as before.
 *
 * @param array $plugins Plugins to copy.
 * @param string $from Unpacked suite.
 * @param string $code Folder of the code of Moodle.
 * @param string $backup Folder for replaced plugins.
 */
function privateai_place(array $plugins, string $from, string $code, string $backup): void {
    $touched = [];
    try {
        // First everything is saved, then everything is replaced.
        foreach ($plugins as $plugin) {
            $plugin['installed'] && privateai_walk("$code/{$plugin['path']}", "$backup/{$plugin['path']}");
        }
        foreach ($plugins as $plugin) {
            $folder = "$code/{$plugin['path']}";
            $touched[] = $plugin;
            $plugin['installed'] && privateai_walk($folder);
            privateai_walk("$from/{$plugin['path']}", $folder);
            privateai_own($folder, "$code/version.php");
        }
    } catch (Throwable $e) {
        foreach ($touched as $plugin) {
            $folder = "$code/{$plugin['path']}";
            is_dir($folder) && privateai_walk($folder);
            if ($plugin['installed']) {
                privateai_walk("$backup/{$plugin['path']}", $folder);
                privateai_own($folder, "$code/version.php");
            }
        }
        privateai_stop($e->getMessage() . '. The plugins are as they were before.');
    }
}

/**
 * The command that starts the upgrade as the user of the web server.
 *
 * @param array $moodle Site.
 * @param string $user Value of the option.
 * @return array Command, and whether this script can run it.
 */
function privateai_upgrade_command(array $moodle, string $user): array {
    $command = [PHP_BINARY, "{$moodle['root']}/admin/cli/upgrade.php", '--non-interactive'];
    if ($user === '' && $moodle['data'] !== '' && is_dir($moodle['data']) && function_exists('posix_getpwuid')) {
        $user = posix_getpwuid(fileowner($moodle['data']))['name'] ?? '';
    }
    $me = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '') : '';
    if ($user !== '' && $user === $me && $me !== 'root') {
        return [$command, true];
    }
    $known = $user !== '' && $user !== 'root';
    if ($me === 'root' && $known && is_executable('/usr/sbin/runuser')) {
        return [array_merge(['/usr/sbin/runuser', '-u', $user, '--'], $command), true];
    }
    $canrun = $me === 'root' && $known && is_executable('/usr/bin/sudo');
    return [array_merge(['sudo', '-u', $known ? $user : 'www-data'], $command), $canrun];
}

/**
 * Say what is going to happen.
 *
 * @param array $moodle Site.
 * @param array $copy Plugins to copy.
 * @param array $toonew Components that need a newer Moodle.
 * @param string $backup Folder for replaced plugins.
 */
function privateai_plan(array $moodle, array $copy, array $toonew, string $backup): void {
    echo "\nIn {$moodle['code']}:\n";
    foreach ($copy as $name => $plugin) {
        printf("  %-8s %s\n", $plugin['installed'] ? 'update' : 'install', $name);
    }
    $copy || print("  All chosen plugins are there in this version. No file is changed.\n");
    $toonew && print("Left out, they need a newer Moodle: " . implode(', ', $toonew) . "\n");
    array_filter(array_column($copy, 'installed')) && print("The replaced folders go to $backup.\n");
}

/**
 * Run the script.
 *
 * @param array $arguments Arguments without the name of the script.
 * @return int Exit code.
 */
function privateai_main(array $arguments): int {
    $options = privateai_options($arguments);
    if ($options['help']) {
        echo PRIVATEAI_HELP;
        return 0;
    }
    if (strlen(PRIVATEAI_SHA256) !== 64) {
        privateai_stop('this is the template. Use privateai-install.php of a release.');
    }
    foreach (['curl', 'zip'] as $extension) {
        extension_loaded($extension) || privateai_stop("PHP needs the extension $extension on the command line.");
    }
    $moodle = privateai_moodle($options['moodle']);
    echo 'Private AI ' . PRIVATEAI_RELEASE . " for Moodle in {$moodle['root']} (branch {$moodle['branch']})\n";

    $work = sys_get_temp_dir() . '/privateai-' . bin2hex(random_bytes(8));
    mkdir($work, 0700) || privateai_stop("$work cannot be created.");
    register_shutdown_function(fn() => is_dir($work) && privateai_walk($work));
    $plugins = privateai_unpack(privateai_zip($options['zip'], $work), "$work/suite");

    foreach ($plugins as $name => $plugin) {
        $file = "{$moodle['code']}/{$plugin['path']}/version.php";
        $there = is_file($file) ? privateai_version(file_get_contents($file)) : ['component' => ''];
        $plugins[$name]['installed'] = $there['component'] === $name ? $there['version'] : 0;
    }
    $fits = array_filter($plugins, fn(array $plugin): bool => $plugin['requires'] <= $moodle['version']);
    $toonew = array_keys(array_diff_key($plugins, $fits));
    isset($fits[PRIVATEAI_HUB]) || privateai_stop('this Moodle is too old. Private AI needs Moodle 4.5 or later.');
    if ($moodle['branch'] > max($plugins[PRIVATEAI_HUB]['supported'] ?: [$moodle['branch']])) {
        echo "WARNING: this release was not tested with a Moodle as new as this one.\n";
    }

    $chosen = privateai_choose($options['plugins'], $fits, $toonew);
    foreach ($chosen as $name) {
        privateai_check_folder($name, $fits[$name], "{$moodle['code']}/{$fits[$name]['path']}");
    }
    $copy = array_filter(
        array_intersect_key($fits, array_flip($chosen)),
        fn(array $plugin): bool => $plugin['installed'] < $plugin['version']
    );
    $home = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : (string)getenv('HOME');
    $backup = ($options['backup'] ?: "$home/privateai-backup") . '/' . date('Ymd-His');
    if (str_starts_with($backup, $moodle['root'] . '/') || !str_starts_with($backup, '/')) {
        privateai_stop('name a folder outside of Moodle for replaced plugins, with its full path: --backup=DIR.');
    }
    [$command, $canrun] = privateai_upgrade_command($moodle, $options['user']);
    $quote = fn(string $part): string => preg_match('~^[\w./:-]+$~', $part) ? $part : escapeshellarg($part);
    $shown = implode(' ', array_map($quote, $command));
    $upgrade = !$options['no-upgrade'] && $canrun;

    privateai_plan($moodle, $copy, $toonew, $backup);
    echo $upgrade ? "Then Moodle's upgrade runs. It also installs everything else that waits for an upgrade:\n  $shown\n" : '';
    if ($options['dry-run']) {
        echo "\nTrial run: nothing was changed.\n";
        return 0;
    }
    if (!$options['yes']) {
        echo "\nThis script makes no backup of the database. Back it up before you go on.\n";
        if (!in_array(strtolower(privateai_ask('Go on? [y/N]')), ['y', 'yes'])) {
            echo "Nothing was changed.\n";
            return 0;
        }
    }

    privateai_place($copy, "$work/suite", $moodle['code'], $backup);
    echo count($copy) . " plugins copied.\n";
    if (!$upgrade) {
        echo "\nNow start the upgrade as the user of the web server:\n  $shown\nor open Site administration > Notifications.\n";
        return 0;
    }
    // Without a list of streams, the command writes to the same place as this script.
    $process = proc_open($command, [], $pipes, $moodle['root']);
    $code = is_resource($process) ? proc_close($process) : 1;
    if ($code !== 0) {
        echo "\nMoodle's upgrade stopped with an error, see above. The plugins are copied. After solving it, run:\n  $shown\n";
        return 1;
    }
    echo "\nDone. Next: Site administration > Plugins > Local plugins > Private AI > Setup assistant.\n";
    return 0;
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
exit(privateai_main(array_slice($argv, 1)));
