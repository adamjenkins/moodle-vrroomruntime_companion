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

namespace vrroomruntime_companion\output;

use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\connection_tester;

/**
 * Tests for the connection test page.
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(testconnection_page::class)]
final class testconnection_page_test extends \advanced_testcase {
    /** @var string Shared secret of the tests. */
    private const SECRET = 'companion-shared-secret-0123456789abcdef';

    /**
     * The page's HTML.
     *
     * @param array|null $results Results of a run, or null.
     * @param array $service What the companion said about itself.
     * @return string
     */
    private function render(?array $results = null, array $service = []): string {
        global $PAGE;
        $page = new testconnection_page($results, $service);
        $renderer = $PAGE->get_renderer('core');
        return $renderer->render_from_template($page->get_template_name($renderer), $page->export_for_template($renderer));
    }

    /**
     * One result of a run.
     *
     * @param string $check The check.
     * @param string $status Its status.
     * @param string $detail What is wrong.
     * @param string[] $fix What to do.
     * @param string $raw Technical detail.
     * @return array
     */
    private function check_result(string $check, string $status, string $detail = '', array $fix = [], string $raw = ''): array {
        return ['check' => $check, 'status' => $status, 'kind' => '', 'detail' => $detail, 'fix' => $fix, 'raw' => $raw];
    }

    /**
     * The page and the secret's setting write no HTML in PHP: it is all in templates.
     */
    public function test_no_html_in_php(): void {
        foreach (['testconnection.php', 'classes/admin/setting_secret.php'] as $file) {
            $code = file_get_contents(__DIR__ . '/../../' . $file);
            $this->assertDoesNotMatchRegularExpression('/html_writer|html_table|[\'"]<[a-z]/', $code, $file);
        }
    }

    /**
     * Before a run and without an address: the form, no results, no browser checks.
     */
    public function test_not_configured(): void {
        $this->resetAfterTest();
        $html = $this->render();
        $this->assertStringContainsString('name="sesskey" value="' . sesskey() . '"', $html);
        $this->assertStringContainsString('name="runtest"', $html);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString(testconnection_page::BROWSER_ID, $html);
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * With addresses: the regions the script reads, a voice token, and never a secret.
     */
    public function test_browser_checks(): void {
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', config::COMPONENT);
        set_config('secret', self::SECRET, config::COMPONENT);
        $html = $this->render();
        $this->assertStringContainsString('id="vrroom-companion-browsertest" data-syncurl="' . s(config::sync_url()) . '"', $html);
        $this->assertStringNotContainsString(testconnection_page::VOICE_ID, $html);

        set_config('livekiturl', 'wss://voice.example.org', config::COMPONENT);
        set_config('livekitkey', 'key', config::COMPONENT);
        set_config('livekitsecret', 'livekit-api-secret-0123456789abcdefghijkl', config::COMPONENT);
        $html = $this->render();
        $this->assertMatchesRegularExpression(
            '~id="vrroom-companion-voicetest" data-livekiturl="wss://voice\.example\.org" '
                . 'data-livekittoken="[\w-]+\.[\w-]+\.[\w-]+"~',
            $html
        );
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringNotContainsString('livekit-api-secret', $html);
    }

    /**
     * A run: the verdict, a row for each check, what the other server said escaped, and the refused connections.
     */
    public function test_results(): void {
        $this->resetAfterTest();
        $results = [
            $this->check_result('settings', connection_tester::STATUS_OK),
            $this->check_result('health', connection_tester::STATUS_FAIL, 'Odd <answer>', ['First "step"'], '{"a": "<script>"}'),
            $this->check_result('livekit', connection_tester::STATUS_SKIP, 'No voice'),
        ];
        $refused = ['minutes' => 60, 'total' => 2, 'reasons' => ['signature' => 2]];
        $html = $this->render($results, ['features' => [], 'refused' => $refused]);
        $this->assertStringContainsString('alert-danger', $html);
        $this->assertSame(3, substr_count($html, '<span class="badge '));
        $this->assertStringContainsString('Odd &lt;answer&gt;', $html);
        $this->assertStringContainsString('<li>First &quot;step&quot;</li>', $html);
        $this->assertStringContainsString('{&quot;a&quot;: &quot;&lt;script&gt;&quot;}', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('data-region="vrroom-companion-refused"', $html);
        $this->assertStringContainsString(s(connection_tester::refused_summary($refused)['text']), $html);
        $this->assertStringContainsString(s(get_string('refused_scope', config::COMPONENT)), $html);
        // Empty cells are left out on a phone: the passed check's two, and the skipped check's last one.
        $this->assertSame(3, substr_count($html, 'class="vrroomruntime-companion-empty"'));

        $html = $this->render([$this->check_result('settings', connection_tester::STATUS_OK)]);
        $this->assertStringContainsString('alert-success', $html);
        $this->assertStringNotContainsString('vrroom-companion-refused', $html);
    }

    /**
     * Whether a teacher's mute is enforced is said only with voice.
     */
    public function test_voice_admin(): void {
        $this->resetAfterTest();
        $results = [$this->check_result('settings', connection_tester::STATUS_OK)];
        $this->assertStringNotContainsString('vrroom-companion-livekitadmin', $this->render($results, ['livekitadmin' => true]));
        set_config('url', 'https://companion.example.org', config::COMPONENT);
        set_config('secret', self::SECRET, config::COMPONENT);
        set_config('livekiturl', 'wss://voice.example.org', config::COMPONENT);
        set_config('livekitkey', 'key', config::COMPONENT);
        set_config('livekitsecret', 'livekit-api-secret-0123456789abcdefghijkl', config::COMPONENT);
        $html = $this->render($results, ['livekitadmin' => false]);
        $this->assertStringContainsString(s(get_string('testlivekitadmin_no', config::COMPONENT)), $html);
    }
}
