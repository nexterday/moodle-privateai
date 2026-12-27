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

namespace local_privateai;

use local_privateai\local\admin_nav;
use local_privateai\local\breaker_deck;
use local_privateai\local\policy;

#[\PHPUnit\Framework\Attributes\CoversClass(admin_nav::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(breaker_deck::class)]
/**
 * Connected admin pages and the breaker deck.
 *
 * @covers     \local_privateai\local\admin_nav
 * @covers     \local_privateai\local\breaker_deck
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class admin_nav_test extends \advanced_testcase {
    /**
     * Administrators see every page with Mission Control first; managers only what they may open.
     */
    public function test_pages_by_capability(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $pages = admin_nav::pages('models');
        $addons = array_filter(admin_nav::ADDONS, static fn(array $page): bool
            => (bool)\core_component::get_component_directory($page[2]));
        $this->assertSame(array_keys(admin_nav::PAGES + $addons), array_keys($pages));
        $this->assertSame('missioncontrol', array_key_first($pages));
        $this->assertTrue($pages['models']['current']);
        $this->assertFalse($pages['setup']['current']);

        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $keys = array_keys(admin_nav::pages('missioncontrol'));
        $this->assertContains('missioncontrol', $keys);
        $this->assertContains('breakers', $keys);
        $this->assertNotContains('setup', $keys);
        $this->assertNotContains('connections', $keys);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame([], admin_nav::pages('missioncontrol'));
    }

    /**
     * People with one right, but without the right to configure the site, find their page in the administration.
     */
    public function test_administration_without_siteconfig(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        $rights = ['manage' => 'models', 'breakers' => 'breakers', 'missioncontrol' => 'missioncontrol'];
        $context = \context_system::instance();
        foreach ($rights as $right => $page) {
            $user = $this->getDataGenerator()->create_user();
            $role = $this->getDataGenerator()->create_role();
            assign_capability('local/privateai:' . $right, CAP_ALLOW, $role, $context);
            $this->getDataGenerator()->role_assign($role, $user->id, $context->id);
            $this->setUser($user);
            $root = admin_get_root(true, false);
            $this->assertDebuggingNotCalled();
            $found = $root->locate('local_privateai_' . $page);
            $this->assertNotNull($found);
            $this->assertTrue($found->check_access());
            $setup = $root->locate('local_privateai_setup');
            $this->assertFalse($setup && $setup->check_access());
        }
        admin_get_root(true, false);
    }

    /**
     * Every page leads back to Mission Control; the strip shows running downloads.
     */
    public function test_next_and_running_work(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (array_keys(admin_nav::NEXT) as $page) {
            $next = array_column(admin_nav::export_next($page)['next'], 'key');
            $this->assertNotEmpty($next);
            $this->assertNotContains($page, $next);
            if ($page !== 'missioncontrol') {
                $this->assertContains('missioncontrol', $next);
            }
        }
        $this->assertFalse(admin_nav::export_top('xray')['haswork']);
        $DB->insert_record('local_privateai_modelops', (object)['connectionid' => 0, 'model' => 'bge-m3', 'action' => 'pull',
            'status' => 1, 'progress' => 40, 'timecreated' => time(), 'timemodified' => time()]);
        $top = admin_nav::export_top('xray');
        $this->assertTrue($top['haswork']);
        $this->assertSame('bge-m3', $top['downloads'][0]['model']);
        $this->assertFalse(admin_nav::export_top('models')['haswork']);
        $this->assertStringContainsString('lpai-workstrip', admin_nav::top('xray'));
        $this->assertStringContainsString('missioncontrol.php', admin_nav::bottom('xray'));
    }

    /**
     * The deck shows every breaker; only those who may switch get forms.
     */
    public function test_deck(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/privateai/missioncontrol.php');
        $url = new \moodle_url('/local/privateai/missioncontrol.php');
        policy::set(policy::PAUSE, true, ['reason' => 'Maintenance']);
        $cards = array_column(breaker_deck::cards($url, false), null, 'breaker');
        $this->assertSame(policy::BREAKERS, array_keys($cards));
        $this->assertTrue($cards[policy::PAUSE]['on']);
        $this->assertSame('Maintenance', $cards[policy::PAUSE]['reason']);
        $this->assertSame('', $cards[policy::PAUSE]['form']);
        $this->assertFalse($cards[policy::PAUSE]['canundo']);
        $cards = array_column(breaker_deck::cards($url, true), null, 'breaker');
        $this->assertStringContainsString('<form', $cards[policy::PAUSE]['form']);
        $this->assertTrue($cards[policy::PAUSE]['canundo']);
    }
}
