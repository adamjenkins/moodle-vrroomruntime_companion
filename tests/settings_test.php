<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace vrroomruntime_companion;

use vrroomruntime_companion\admin\setting_baseurl;
use vrroomruntime_companion\admin\setting_secret;
use vrroomruntime_companion\local\config;

/**
 * Tests for the settings page, the test page registration and the setting classes.
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setting_baseurl::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(setting_secret::class)]
final class settings_test extends \advanced_testcase {
    /**
     * Load the admin library.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->libdir . '/adminlib.php');
    }

    /**
     * The settings page and the test page are in the VR room category, and the settings page renders.
     */
    public function test_pages(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $root = admin_get_root(true, true);
        $page = $root->locate('vrroomruntimesettingcompanion');
        $this->assertNotNull($page);
        $html = $page->output_html();
        foreach (['url', 'serverurl', 'secret', 'maxusers', 'livekiturl', 'livekitkey', 'livekitsecret'] as $name) {
            $this->assertStringContainsString('s_vrroomruntime_companion_' . $name, $html, $name);
        }
        $this->assertStringContainsString('/mod/vrroom/runtime/companion/testconnection.php', $html);
        $this->assertStringNotContainsString('[[', $html);

        $test = $root->locate('vrroomruntimecompaniontest');
        $this->assertInstanceOf(\admin_externalpage::class, $test);
        $this->assertSame(['moodle/site:config'], $test->req_capability);
    }

    /**
     * The secret setting refuses short secrets and spaces, and stores the value trimmed.
     */
    public function test_setting_secret(): void {
        $this->resetAfterTest();
        $setting = new setting_secret('vrroomruntime_companion/secret', 'Secret', '');
        $error = get_string('errorinvalidsecret', 'vrroomruntime_companion');
        $this->assertTrue($setting->validate(''));
        $this->assertTrue($setting->validate(str_repeat('a', 32)));
        $this->assertSame($error, $setting->validate(str_repeat('a', 31)));
        $this->assertSame($error, $setting->validate(str_repeat('a', 20) . ' ' . str_repeat('a', 20)));

        $this->assertSame('', $setting->write_setting('  ' . str_repeat('k', 40) . '  '));
        $this->assertSame(str_repeat('k', 40), config::secret());
        $this->assertSame($error, $setting->write_setting('short'));
    }

    /**
     * Both secrets are stored encrypted (\core\encryption), never as the plain text, and read back as the plain text.
     */
    public function test_secrets_stored_encrypted(): void {
        $this->resetAfterTest();
        $plain = ['secret' => str_repeat('s', 20) . 'Companion1234567', 'livekitsecret' => str_repeat('l', 20) . 'LiveKit12345678'];
        foreach ($plain as $name => $value) {
            $setting = new setting_secret('vrroomruntime_companion/' . $name, 'Secret', '');
            $this->assertSame('', $setting->write_setting($value));
            $stored = (string)get_config('vrroomruntime_companion', $name);
            $this->assertStringNotContainsString($value, $stored, $name);
            $this->assertSame($value, \core\encryption::decrypt($stored), $name);
            $this->assertSame($value, $setting->get_setting(), $name);
        }
        $this->assertSame($plain['secret'], config::secret());
        $this->assertSame($plain['livekitsecret'], config::livekit_secret());

        // A secret changed on the page replaces the stored one; an unchanged form keeps it.
        $setting = new setting_secret('vrroomruntime_companion/secret', 'Secret', '');
        $this->assertSame('', $setting->write_setting(str_repeat('n', 40)));
        $this->assertSame(str_repeat('n', 40), config::secret());

        // Emptying a secret stores the empty string, not an encrypted empty string.
        $setting = new setting_secret('vrroomruntime_companion/secret', 'Secret', '');
        $this->assertSame('', $setting->write_setting(''));
        $this->assertSame('', get_config('vrroomruntime_companion', 'secret'));
    }

    /**
     * The upgrade encrypts secrets stored as plain text before 0.2.4: they keep working and no plain copy is left.
     */
    public function test_upgrade_encrypts_plain_secrets(): void {
        global $DB;
        $this->resetAfterTest();
        $secret = str_repeat('p', 40);
        $livekit = str_repeat('q', 40);
        set_config('secret', $secret, 'vrroomruntime_companion');
        set_config('livekitsecret', $livekit, 'vrroomruntime_companion');
        $this->assertSame($secret, config::secret());

        $this->assertSame(['secret', 'livekitsecret'], config::encrypt_stored_secrets());

        $this->assertSame($secret, config::secret());
        $this->assertSame($livekit, config::livekit_secret());
        $this->assertSame([], config::unreadable_secrets());
        $rows = $DB->get_records('config_plugins', ['plugin' => 'vrroomruntime_companion']);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString($secret, $row->value, $row->name);
            $this->assertStringNotContainsString($livekit, $row->value, $row->name);
        }
        $this->assertTrue(config::is_encrypted((string)get_config('vrroomruntime_companion', 'secret')));

        // Run again: nothing left to do, values unchanged.
        $stored = get_config('vrroomruntime_companion', 'secret');
        $this->assertSame([], config::encrypt_stored_secrets());
        $this->assertSame($stored, get_config('vrroomruntime_companion', 'secret'));

        // Through the upgrade function itself.
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/vrroom/runtime/companion/db/upgrade.php');
        set_config('secret', $secret, 'vrroomruntime_companion');
        // As on a site still at the version before the step (the savepoint refuses to go down).
        set_config('version', 2026120600, 'vrroomruntime_companion');
        $this->assertTrue(xmldb_vrroomruntime_companion_upgrade(2026120600));
        $this->assertTrue(config::is_encrypted((string)get_config('vrroomruntime_companion', 'secret')));
        $this->assertSame($secret, config::secret());
    }

    /**
     * A secret this site's key cannot decrypt counts as not set, and the settings page says why.
     */
    public function test_unreadable_secret(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('url', 'https://companion.example.org', 'vrroomruntime_companion');
        // Encrypted form, but not with this site's key.
        set_config('secret', 'sodium:' . base64_encode(random_bytes(80)), 'vrroomruntime_companion');

        $this->assertSame('', config::secret());
        $this->assertFalse(config::is_configured());
        $this->assertSame(['secret'], config::unreadable_secrets());

        $setting = new setting_secret('vrroomruntime_companion/secret', 'Secret', 'Description');
        $this->assertSame('', $setting->get_setting());
        $html = $setting->output_html($setting->get_setting());
        $this->assertStringContainsString(s(get_string('errorsecretunreadable', 'vrroomruntime_companion')), $html);

        // Entering it again fixes it.
        $this->assertSame('', $setting->write_setting(str_repeat('r', 40)));
        $this->assertSame([], config::unreadable_secrets());
        $this->assertTrue(config::is_configured());
    }

    /**
     * A plain secret forced in config.php is used as it is and never written to the database.
     */
    public function test_forced_plain_secret(): void {
        global $CFG;
        $this->resetAfterTest();
        $plain = str_repeat('f', 40);
        $CFG->forced_plugin_settings['vrroomruntime_companion']['secret'] = $plain;
        try {
            $this->assertSame($plain, config::secret());
            $this->assertSame([], config::encrypt_stored_secrets());
            $this->assertSame([], config::unreadable_secrets());
        } finally {
            unset($CFG->forced_plugin_settings['vrroomruntime_companion']);
        }
    }

    /**
     * The address settings refuse other schemes and paths where not allowed.
     */
    public function test_setting_baseurl(): void {
        $this->resetAfterTest();
        $companion = new setting_baseurl('vrroomruntime_companion/url', 'Address', '');
        $this->assertTrue($companion->validate(''));
        $this->assertTrue($companion->validate('https://companion.example.org'));
        $this->assertSame(get_string('errorinvalidurl', 'vrroomruntime_companion'), $companion->validate('ftp://x'));
        $this->assertSame('', $companion->write_setting(' https://companion.example.org/ '));
        $this->assertSame('https://companion.example.org/', get_config('vrroomruntime_companion', 'url'));

        $livekit = new setting_baseurl('vrroomruntime_companion/livekiturl', 'LiveKit', '', setting_baseurl::KIND_LIVEKIT);
        $this->assertTrue($livekit->validate('wss://livekit.example.org'));
        $this->assertSame(
            get_string('errorinvalidlivekiturl', 'vrroomruntime_companion'),
            $livekit->validate('https://livekit.example.org')
        );

        $this->expectException(\coding_exception::class);
        new setting_baseurl('vrroomruntime_companion/other', 'Other', '', 'nonsense');
    }
}
