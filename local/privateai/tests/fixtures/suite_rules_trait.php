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

namespace local_privateai;

/**
 * Rules every plugin of the suite keeps. Each plugin runs them in a test class of its own.
 *
 * The lists come from the files of the plugin, so a new page, right, event or text is part of the test without being named.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait suite_rules_trait {
    /**
     * Component under test: the namespace of the test class.
     *
     * @return string
     */
    private static function component(): string {
        return explode('\\', static::class)[0];
    }

    /**
     * Folder of the plugin.
     *
     * @return string
     */
    private static function folder(): string {
        return \core_component::get_component_directory(self::component());
    }

    /**
     * A list from the db folder.
     *
     * @param string $file File name without .php.
     * @param string $variable Name of the list.
     * @return array Empty when the plugin has none.
     */
    private static function definitions(string $file, string $variable): array {
        global $CFG;
        $path = self::folder() . "/db/$file.php";
        $$variable = [];
        if (is_readable($path)) {
            include($path);
        }
        return $$variable;
    }

    /**
     * PHP files of the plugin, without tests.
     *
     * @return string[] Code by path within the plugin.
     */
    private static function code(): array {
        $code = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::folder(), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen(self::folder()) + 1);
            if ($file->getExtension() === 'php' && !preg_match('~(^|/)(tests|lang)/~', $path)) {
                $code[$path] = file_get_contents($file->getPathname());
            }
        }
        ksort($code);
        return $code;
    }

    /**
     * Texts of a language.
     *
     * @param string $language Language.
     * @return string[] Text by key.
     */
    private static function texts(string $language): array {
        $string = [];
        $component = self::component();
        $name = str_starts_with($component, 'mod_') ? substr($component, 4) : $component;
        include(self::folder() . "/lang/$language/$name.php");
        return $string;
    }

    /**
     * Every page that people can open asks who they are before it does anything else.
     */
    public function test_pages_ask_who_is_there(): void {
        $pages = 0;
        foreach (self::code() as $path => $code) {
            if (!preg_match('~^require(_once)?\W.*config\.php\W~m', $code) || str_contains($code, "define('CLI_SCRIPT', true)")) {
                continue;
            }
            $pages++;
            if (preg_match("~define\('NO_MOODLE_COOKIES', true\)~", $code)) {
                // Programs do not log in. They show a key instead.
                $this->assertStringContainsString('gateway::', $code, $path);
                continue;
            }
            $asking = '~\b(require_login|require_course_login|admin_externalpage_setup)\(~';
            $asks = preg_match($asking, $code, $found, PREG_OFFSET_CAPTURE);
            $this->assertSame(1, $asks, "$path is open to everybody");
            $doing = '~\$OUTPUT->header\(|\$DB->(insert|update|delete|set)_|\becho\b~';
            $writes = preg_match($doing, $code, $first, PREG_OFFSET_CAPTURE);
            if ($writes) {
                $this->assertLessThan($first[0][1], $found[0][1], "$path does something before the login");
            }
        }
        // The filter, the provider and other plugins without pages have nothing to ask.
        $this->assertGreaterThanOrEqual(0, $pages);
    }

    /**
     * Rights have a readable name, warn administrators where they are risky, never belong to guests, and are asked for.
     */
    public function test_rights(): void {
        $code = implode("\n", self::code());
        $known = self::definitions('access', 'capabilities');
        foreach ($known as $name => $right) {
            $this->assertStringNotContainsString('[[', get_capability_string($name), $name);
            $this->assertArrayNotHasKey('guest', $right['archetypes'], $name);
            // Moodle itself asks for the rights to add a block or an activity.
            if (!str_ends_with($name, 'addinstance')) {
                $this->assertFalse(isset($right['archetypes']['user']) && $right['captype'] === 'write', $name);
                $this->assertGreaterThan(1, substr_count($code, $name), "$name is defined, but nobody asks for it");
            }
        }
        // The other way round: a right that does not exist is refused to everybody, which looks like a fault to administrators.
        preg_match_all("~'((?:\w+)/(?:\w+):(?:\w+))'~", $code, $found);
        foreach (array_unique($found[1]) as $name) {
            $plugin = explode(':', $name)[0];
            if (\core_component::get_component_directory(str_replace('/', '_', $plugin)) || str_starts_with($name, 'moodle/')) {
                $this->assertNotNull(get_capability_info($name), "$name does not exist");
            }
        }
        $this->assertTrue(true);
    }

    /**
     * Web services exist, need a login, name rights that exist, and describe what they take and return.
     */
    public function test_web_services_are_complete(): void {
        $services = self::definitions('services', 'functions');
        foreach ($services as $name => $service) {
            $this->assertStringStartsWith(self::component() . '_', $name);
            $info = \core_external\external_api::external_function_info($name);
            $this->assertNotEmpty($info->description, $name);
            $this->assertTrue($info->loginrequired, $name);
            foreach (array_filter(array_map('trim', explode(',', (string)($service['capabilities'] ?? '')))) as $right) {
                $this->assertNotNull(get_capability_info($right), "$name names $right");
            }
        }
        $files = glob(self::folder() . '/classes/external/*.php');
        $isservice = fn(string $file): bool => (bool)preg_match('~extends (\S+)?external_api~', file_get_contents($file));
        $classes = array_filter($files, $isservice);
        $this->assertCount(count($services), $classes, 'A class without an entry in db/services.php, or the other way round');
    }

    /**
     * Background work has a readable name, because administrators see it in lists and in messages about failures.
     */
    public function test_tasks_have_names(): void {
        $scheduled = array_column(self::definitions('tasks', 'tasks'), 'classname');
        foreach (glob(self::folder() . '/classes/task/*.php') as $file) {
            $class = '\\' . self::component() . '\\task\\' . basename($file, '.php');
            if (!class_exists($class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $task = new $class();
            $name = $task instanceof \core\task\scheduled_task || method_exists($task, 'get_name') ? $task->get_name() : 'none';
            $this->assertStringNotContainsString('[[', $name, $class);
            if ($task instanceof \core\task\scheduled_task) {
                $this->assertContains(ltrim($class, '\\'), array_map(fn(string $c): string => ltrim($c, '\\'), $scheduled));
            }
        }
        $this->assertCount(count(array_unique($scheduled)), $scheduled);
    }

    /**
     * Events can be read in the log: a name, a sentence and an address, also for records that are gone by then.
     */
    public function test_events_can_be_read(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($this->getDataGenerator()->create_course()->id);
        foreach (glob(self::folder() . '/classes/event/*.php') as $file) {
            $class = '\\' . self::component() . '\\event\\' . basename($file, '.php');
            $reflection = new \ReflectionClass($class);
            if (
                $reflection->isAbstract() || !$reflection->isSubclassOf(\core\event\base::class)
                    || $reflection->isSubclassOf(\core\event\course_module_instance_list_viewed::class)
            ) {
                continue;
            }
            $this->assertStringNotContainsString('[[', $class::get_name(), $class);
            $this->assertNotSame('', $class::get_name(), $class);
            // Made from a stored row, as the log does, with the details that the class reads.
            $base = $reflection->getParentClass()->getFileName();
            $source = file_get_contents($file) . (str_starts_with($base, self::folder()) ? file_get_contents($base) : '');
            preg_match_all("~other\['(\w+)'\]~", $source, $details);
            $init = $reflection->newInstanceWithoutConstructor();
            (new \ReflectionMethod($class, 'init'))->invoke($init);
            $data = (new \ReflectionProperty(\core\event\base::class, 'data'))->getValue($init);
            $words = explode('_', basename($file, '.php'));
            $action = array_pop($words);
            $row = ['eventname' => $class, 'component' => self::component(), 'action' => $action, 'target' => implode('_', $words),
                'objecttable' => $data['objecttable'] ?? null, 'objectid' => empty($data['objecttable']) ? null : 1,
                'crud' => $data['crud'], 'edulevel' => $data['edulevel'], 'contextid' => $context->id,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $context->instanceid, 'userid' => $user->id,
                'courseid' => $context->instanceid, 'relateduserid' => null, 'anonymous' => 0,
                'other' => array_fill_keys($details[1], 'x'),
                'timecreated' => time()];
            $event = \core\event\base::restore($row, ['origin' => 'web', 'ip' => null, 'realuserid' => null]);
            $this->assertInstanceOf($class, $event);
            $this->assertNotSame('', $event->get_description(), $class);
            $this->assertStringNotContainsString('[[', $event->get_description(), $class);
            $url = $event->get_url();
            if ($url && !str_contains($url->get_path(), '/admin/')) {
                $this->assert_page_exists($url, $class);
            }
        }
        $this->assertTrue(true);
    }

    /**
     * An address leads to a file that exists.
     *
     * @param \moodle_url $url Address.
     * @param string $where Where it is used.
     */
    private function assert_page_exists(\moodle_url $url, string $where): void {
        global $CFG;
        $path = substr($url->out_omit_querystring(), strlen($CFG->wwwroot));
        $path = str_ends_with($path, '/') || $path === '' ? $path . '/index.php' : $path;
        $this->assertFileExists($CFG->dirroot . $path, $where);
    }

    /**
     * Every language has the same texts with the same blanks to fill in, so nobody sees a key, or "{$a->count}".
     */
    public function test_languages_match(): void {
        $english = self::texts('en');
        $blanks = function (string $text): array {
            preg_match_all('~\{\$a(?:->\w+)?\}~', $text, $found);
            $names = array_unique($found[0]);
            sort($names);
            return $names;
        };
        foreach (['de', 'fr'] as $language) {
            $texts = self::texts($language);
            // Empty texts are not translated.
            $missing = array_diff(array_keys(array_filter($english)), array_keys($texts));
            $this->assertSame([], array_values($missing), "Missing in $language");
            $this->assertSame([], array_values(array_diff(array_keys($texts), array_keys($english))), "Only in $language");
            foreach (array_filter($english) as $key => $text) {
                $this->assertNotSame('', trim($texts[$key]), "$language: $key is empty");
                $this->assertSame($blanks($text), $blanks($texts[$key]), "$language: $key");
            }
        }
    }

    /**
     * Compare the texts named in the code with the language file. The style check of Moodle wants one test in each test file, so
     * the files of the plugins call this one.
     */
    private function check_texts_exist(): void {
        $component = self::component();
        $short = str_starts_with($component, 'mod_') ? substr($component, 4) : $component;
        $english = self::texts('en');
        $missing = [];
        foreach (self::code() as $path => $code) {
            $call = '(?:get_string|new \\\\?(?:lang_string|moodle_exception))';
            preg_match_all("~$call\(\s*'([\w:/]+)',\s*'($component|$short)'~", $code, $found);
            foreach ($found[1] as $key) {
                if (!isset($english[$key])) {
                    $missing[] = "$path: $key";
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
