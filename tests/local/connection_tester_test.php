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

namespace vrroomruntime_companion\local;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Tests for the admin connection test, with a scripted HTTP client (no network).
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(connection_tester::class)]
final class connection_tester_test extends \advanced_testcase {
    /** @var string Shared secret of the tests (40 characters). */
    private const SECRET = 'companion-shared-secret-0123456789abcdef';

    /** @var string LiveKit API secret of the tests. */
    private const LIVEKIT_SECRET = 'livekit-api-secret-0123456789abcdefghijkl';

    /** @var int A fixed time. */
    private const NOW = 1760000000;

    /** @var string Health answer of a working companion. */
    private const HEALTHY = '{"status":"ok","service":"vrroom-sync","protocol":1}';

    /** @var array Requests the fake client received. */
    private array $requests = [];

    /** @var connection_tester|null The tester of the last run. */
    private ?connection_tester $tester = null;

    /**
     * Configure the companion service and fix the JWT clock.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', 'vrroomruntime_companion');
        set_config('secret', self::SECRET, 'vrroomruntime_companion');
        JWT::$timestamp = self::NOW;
        $this->requests = [];
    }

    /**
     * Restore the JWT clock.
     */
    protected function tearDown(): void {
        JWT::$timestamp = null;
        parent::tearDown();
    }

    /**
     * Not configured: the settings check fails and the companion checks are not run.
     */
    public function test_not_configured(): void {
        set_config('secret', '', 'vrroomruntime_companion');
        $results = $this->run_tester(fn() => $this->fail_request());
        $this->assertSame(['settings', 'health', 'challenge', 'livekit', 'livekitauth'], array_column($results, 'check'));
        $this->assert_result($results, 'settings', 'fail', get_string('testdetail_notconfigured', 'vrroomruntime_companion'));
        $this->assert_result($results, 'health', 'skip', $this->skipped());
        $this->assert_result($results, 'challenge', 'skip', $this->skipped());
        $novoice = get_string('testdetail_novoice', 'vrroomruntime_companion');
        $this->assert_result($results, 'livekit', 'skip', $novoice);
        $this->assert_result($results, 'livekitauth', 'skip', $novoice);
        $this->assertSame([], $this->requests);
    }

    /**
     * Health failures: network error, HTTP 500, not vrroom-sync, another protocol.
     */
    public function test_health_failures(): void {
        $cases = [
            [['status' => 0, 'body' => '', 'error' => 'Connection refused'],
                get_string('testdetail_network', 'vrroomruntime_companion', 'Connection refused')],
            [['status' => 500, 'body' => 'oops', 'error' => ''], get_string('testdetail_http', 'vrroomruntime_companion', 500)],
            [['status' => 200, 'body' => '<html>Welcome</html>', 'error' => ''],
                get_string('testdetail_invalid', 'vrroomruntime_companion')],
            [['status' => 200, 'body' => '{"service":"something-else","protocol":1}', 'error' => ''],
                get_string('testdetail_invalid', 'vrroomruntime_companion')],
            [['status' => 200, 'body' => '{"service":"vrroom-sync","protocol":2}', 'error' => ''],
                get_string('testdetail_protocol', 'vrroomruntime_companion', '2')],
        ];
        foreach ($cases as [$response, $detail]) {
            $this->requests = [];
            $results = $this->run_tester(fn() => $response);
            $this->assert_result($results, 'settings', 'ok', '');
            $this->assert_result($results, 'health', 'fail', $detail);
            $this->assert_result($results, 'challenge', 'skip', $this->skipped());
            $this->assertCount(1, $this->requests);
            $this->assertSame('GET', $this->requests[0]['method']);
            $this->assertSame('https://companion.example.org/healthz', $this->requests[0]['url']);
        }
    }

    /**
     * Failures that say what to do: redirects, a wrong path, a proxy whose service is down, and
     * cURL errors by number (TLS, DNS, refused, timeout).
     */
    public function test_failures_with_advice(): void {
        $component = 'vrroomruntime_companion';
        $cases = [
            [['status' => 301, 'body' => '', 'error' => ''], get_string('testdetail_redirect', $component, 301)],
            [['status' => 308, 'body' => '', 'error' => ''], get_string('testdetail_redirect', $component, 308)],
            [['status' => 404, 'body' => '', 'error' => ''], get_string('testdetail_notfound', $component)],
            [['status' => 502, 'body' => '', 'error' => ''], get_string('testdetail_proxydown', $component, 502)],
            [['status' => 503, 'body' => '', 'error' => ''], get_string('testdetail_proxydown', $component, 503)],
            [['status' => 0, 'body' => '', 'error' => 'SSL certificate problem', 'errno' => 60],
                get_string('testdetail_tls', $component)],
            [['status' => 0, 'body' => '', 'error' => 'Could not resolve host', 'errno' => 6],
                get_string('testdetail_dns', $component)],
            [['status' => 0, 'body' => '', 'error' => 'Connection refused', 'errno' => 7],
                get_string('testdetail_refused', $component)],
            [['status' => 0, 'body' => '', 'error' => 'Operation timed out', 'errno' => 28],
                get_string('testdetail_timeout', $component)],
            [['status' => 0, 'body' => '', 'error' => 'Something else', 'errno' => 99],
                get_string('testdetail_network', $component)],
        ];
        foreach ($cases as [$response, $detail]) {
            $results = $this->run_tester(fn() => $response);
            $this->assert_result($results, 'health', 'fail', $detail);
            $this->assert_result($results, 'challenge', 'skip', $this->skipped());
            // Every failure here comes with at least one step to fix it; the cURL text is kept apart.
            $health = $this->find_result($results, 'health');
            $this->assertNotEmpty($health['fix'], $detail);
            $this->assertSame($response['error'], $health['raw']);
            $this->assertStringNotContainsString($response['error'] ?: 'x-none', $health['detail']);
        }
    }

    /**
     * Fix steps come from the numbered strings, in order, with the value filled in.
     */
    public function test_fix_steps(): void {
        $component = 'vrroomruntime_companion';
        $this->assertSame([
            get_string('testfix_tls1', $component),
            get_string('testfix_tls2', $component),
            get_string('testfix_tls3', $component),
        ], connection_tester::fix_steps('tls'));
        $steps = connection_tester::fix_steps('forbidden', 'https://moodle.example.org');
        $this->assertCount(2, $steps);
        $this->assertStringContainsString('https://moodle.example.org', $steps[0]);
        $this->assertSame([], connection_tester::fix_steps('nosuchkind'));
    }

    /**
     * The verdict line: all passed, one problem, or several (naming the first).
     */
    public function test_verdict(): void {
        $component = 'vrroomruntime_companion';
        $ok = ['check' => 'settings', 'status' => 'ok', 'detail' => '', 'fix' => [], 'raw' => ''];
        $skip = ['check' => 'health', 'status' => 'skip', 'detail' => 'x', 'fix' => [], 'raw' => ''];
        $fail1 = ['check' => 'health', 'status' => 'fail', 'detail' => 'First problem.', 'fix' => [], 'raw' => ''];
        $fail2 = ['check' => 'livekit', 'status' => 'fail', 'detail' => 'Second problem.', 'fix' => [], 'raw' => ''];

        $expected = ['ok' => true, 'text' => get_string('testverdict_ok', $component)];
        $this->assertSame($expected, connection_tester::verdict([$ok, $skip]));

        $expected = ['ok' => false, 'text' => get_string('testverdict_one', $component, 'First problem.')];
        $this->assertSame($expected, connection_tester::verdict([$ok, $fail1, $skip]));

        $many = (object)['count' => 2, 'first' => 'First problem.'];
        $expected = ['ok' => false, 'text' => get_string('testverdict_many', $component, $many)];
        $this->assertSame($expected, connection_tester::verdict([$fail1, $fail2]));
    }

    /**
     * An unencrypted companion or LiveKit address on an https site fails the settings check, because
     * browsers would refuse it; nothing is requested.
     */
    public function test_mixed_content(): void {
        global $CFG;
        $CFG->wwwroot = 'https://www.example.com/moodle';
        set_config('url', 'http://companion.example.org', 'vrroomruntime_companion');
        $results = $this->run_tester(fn() => $this->fail_request());
        $this->assert_result($results, 'settings', 'fail', get_string(
            'testdetail_mixedcontent',
            'vrroomruntime_companion',
            'http://companion.example.org'
        ));
        $this->assert_result($results, 'health', 'skip', $this->skipped());

        // The same address on an http site (a test set-up) is fine.
        $CFG->wwwroot = 'http://www.example.com/moodle';
        $results = $this->run_tester(fn() => ['status' => 0, 'body' => '', 'error' => 'refused']);
        $this->assert_result($results, 'settings', 'ok', '');
    }

    /**
     * The features the challenge answer announces are shown, cleaned.
     */
    public function test_challenge_features(): void {
        $component = 'vrroomruntime_companion';
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['features' => ['hands1']])));
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_features', $component, 'hands1'));

        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer(
            $claims,
            ['features' => ['hands1', 'hands1', 'Bad Name', '<b>', 7, 'video2']]
        )));
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_features', $component, 'hands1, video2'));

        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['features' => 'hands1'])));
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_nofeatures', $component));
    }

    /**
     * What the companion says about itself is kept, cleaned; a refused origin fails the challenge
     * with this site's origin in the advice; every result carries its problem kind.
     */
    public function test_challenge_service(): void {
        $component = 'vrroomruntime_companion';
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, [
            'features' => ['hands1'],
            'origin' => 'allowed',
            'limits' => ['peers' => 30, 'rooms' => 1000],
            'status' => ['status' => 'degraded', 'livekit' => 'unreachable', 'uptime' => 5, 'rooms' => 0, 'peers' => 0],
        ])));
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_features', $component, 'hands1'));
        $this->assertSame(
            ['features' => ['hands1'], 'origin' => 'allowed', 'peers' => 30, 'livekit' => 'unreachable', 'livekitadmin' => false,
                'refused' => null],
            $this->tester->service_info()
        );
        $this->assertSame(['', '', ''], array_column(array_slice($results, 0, 3), 'kind'));

        // Unknown shapes are dropped: an older companion sends none of these keys.
        $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, [
            'origin' => 'maybe',
            'limits' => ['peers' => '30'],
            'status' => ['livekit' => '<b>'],
        ])));
        $this->assertSame(['features' => [], 'livekitadmin' => false, 'refused' => null], $this->tester->service_info());

        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['origin' => 'refused'])));
        $origin = connection_tester::origin(config::issuer());
        $this->assert_result($results, 'challenge', 'fail', get_string('testdetail_originrefused', $component, $origin));
        $challenge = $this->find_result($results, 'challenge');
        $this->assertSame('originrefused', $challenge['kind']);
        $this->assertSame(get_string('testfix_originrefused1', $component, $origin), $challenge['fix'][0]);

        $this->assertSame('https://example.org:8443', connection_tester::origin('https://example.org:8443/moodle'));
        $this->assertSame('http://example.org', connection_tester::origin('http://example.org'));
    }

    /**
     * The refused connections of a challenge answer (vrroom-sync 0.2.2) are kept, cleaned.
     */
    public function test_challenge_refused_kept(): void {
        $refused = ['minutes' => 60, 'total' => 12, 'reasons' => ['issuer' => 2, 'signature' => 10]];
        $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['refused' => $refused])));
        $this->assertSame(
            ['minutes' => 60, 'total' => 12, 'reasons' => ['signature' => 10, 'issuer' => 2]],
            $this->tester->service_info()['refused']
        );
        // A malformed value is dropped: the page then says it is not reported.
        $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['refused' => 'many'])));
        $this->assertNull($this->tester->service_info()['refused']);
    }

    /**
     * Parsing: the agreed shape, the window in seconds, unknown names as other, and anything malformed refused.
     */
    public function test_refused_parse(): void {
        $this->assertSame(
            ['minutes' => 60, 'total' => 0, 'reasons' => []],
            connection_tester::refused(['minutes' => 60, 'total' => 0, 'reasons' => []])
        );
        $this->assertSame(
            ['minutes' => 60, 'total' => 5, 'reasons' => ['full' => 3, 'origin' => 2]],
            connection_tester::refused(['window' => 3600, 'total' => 5, 'reasons' => ['origin' => 2, 'full' => 3]])
        );
        // Unknown names count as other; zero counts are left out; equal counts follow the display order.
        $this->assertSame(
            ['minutes' => 60, 'total' => 4, 'reasons' => ['other' => 2, 'signature' => 1, 'busy' => 1]],
            connection_tester::refused(['minutes' => 60, 'total' => 4,
            'reasons' => ['busy' => 1,
            'newthing' => 1,
            'other' => 1,
            'signature' => 1,
            'full' => 0]])
        );
        $bad = [
            null, 'x', [], ['minutes' => 60, 'total' => 1],
            ['minutes' => 60, 'total' => 2, 'reasons' => ['full' => 1]],
            ['minutes' => 60, 'total' => -1, 'reasons' => []],
            ['minutes' => 0, 'total' => 0, 'reasons' => []],
            ['minutes' => 1441, 'total' => 0, 'reasons' => []],
            ['minutes' => '60', 'total' => 0, 'reasons' => []],
            ['window' => 3601, 'total' => 0, 'reasons' => []],
            ['total' => 0, 'reasons' => []],
            ['minutes' => 60, 'total' => 1, 'reasons' => ['full' => '1']],
            ['minutes' => 60, 'total' => 1, 'reasons' => [1]],
            ['minutes' => 60, 'total' => -1, 'reasons' => ['full' => -1]],
        ];
        foreach ($bad as $i => $value) {
            $this->assertNull(connection_tester::refused($value), 'case ' . $i);
        }
    }

    /**
     * Display: one line with the reasons in plain words, a fix per reason group for administrators, and a warning for
     * reasons that point to a setting.
     */
    public function test_refused_summary(): void {
        $component = 'vrroomruntime_companion';
        $summary = connection_tester::refused_summary(connection_tester::refused(['minutes' => 60, 'total' => 12,
            'reasons' => ['signature' => 10, 'issuer' => 2]]));
        $this->assertSame('Refused in the last hour: 12 (wrong secret 10, site not allowed 2).', $summary['text']);
        $this->assertSame([get_string('refusedfix_signature', $component),
            get_string('refusedfix_issuer', $component, config::issuer())], $summary['fix']);
        $this->assertTrue($summary['warn']);

        $summary = connection_tester::refused_summary(connection_tester::refused(['minutes' => 60, 'total' => 5,
            'reasons' => ['full' => 3, 'expired' => 1, 'times' => 1]]), false);
        $this->assertSame('Refused in the last hour: 5 (room full 3, token expired 1, clocks differ 1).', $summary['text']);
        $this->assertSame([], $summary['fix']);
        $this->assertTrue($summary['warn']);

        $summary = connection_tester::refused_summary(connection_tester::refused(['minutes' => 60, 'total' => 3,
            'reasons' => ['full' => 2, 'shape' => 1]]));
        $this->assertSame(
            [get_string('refusedfix_full', $component), get_string('refusedfix_foreign', $component)],
            $summary['fix']
        );
        $this->assertFalse($summary['warn']);

        // A removed person's rejoin attempts (person menu) are named, and need no fix.
        $summary = connection_tester::refused_summary(connection_tester::refused(['minutes' => 60, 'total' => 4,
            'reasons' => ['removed' => 3, 'full' => 1]]));
        $this->assertSame('Refused in the last hour: 4 (removed by a teacher 3, room full 1).', $summary['text']);
        $this->assertSame([get_string('refusedfix_full', $component)], $summary['fix']);
        $this->assertFalse($summary['warn']);

        $this->assertSame(
            ['text' => 'Refused in the last hour: none.', 'fix' => [], 'warn' => false],
            connection_tester::refused_summary(['minutes' => 60, 'total' => 0, 'reasons' => []])
        );
        $this->assertSame(
            ['text' => get_string('refused_notreported', $component), 'fix' => [], 'warn' => false],
            connection_tester::refused_summary(null)
        );
        $this->assertSame('Refused in the last 30 minutes: 1 (other 1).', connection_tester::refused_summary(
            connection_tester::refused(['minutes' => 30, 'total' => 1, 'reasons' => ['other' => 1]])
        )['text']);
    }

    /**
     * The server address is used for the server-side checks when set.
     */
    public function test_server_url(): void {
        set_config('serverurl', 'http://127.0.0.1:8090', 'vrroomruntime_companion');
        $this->run_tester(fn() => ['status' => 0, 'body' => '', 'error' => 'refused']);
        $this->assertSame('http://127.0.0.1:8090/healthz', $this->requests[0]['url']);
    }

    /**
     * A correct challenge answer passes; the request carries a Bearer test token.
     */
    public function test_challenge_ok(): void {
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims)));
        $this->assert_result($results, 'health', 'ok', '');
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_nofeatures', 'vrroomruntime_companion'));

        $request = $this->requests[1];
        $this->assertSame('https://companion.example.org/v1/challenge', $request['url']);
        $claims = $this->bearer_claims($request['headers'], self::SECRET);
        $this->assertSame('test', $claims['vrroom']);
        $this->assertSame('vrroom-sync', $claims['aud']);
        $this->assertSame(config::issuer(), $claims['iss']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $claims['nonce']);
        $this->assertSame(self::NOW + 60, $claims['exp']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($this->requests));
    }

    /**
     * Challenge refusals: 401, 403 (naming this site), and other statuses.
     */
    public function test_challenge_refused(): void {
        $results = $this->run_tester($this->companion(fn() => ['status' => 401, 'body' => '{"error":"unauthorised"}',
            'error' => '']));
        $this->assert_result($results, 'challenge', 'fail', get_string('testdetail_unauthorised', 'vrroomruntime_companion'));

        $results = $this->run_tester($this->companion(fn() => ['status' => 403, 'body' => '{"error":"forbidden"}',
            'error' => '']));
        $this->assert_result(
            $results,
            'challenge',
            'fail',
            get_string('testdetail_forbidden', 'vrroomruntime_companion', config::issuer())
        );
        $this->assertStringContainsString(config::issuer(), $this->find_result($results, 'challenge')['fix'][0]);

        $results = $this->run_tester($this->companion(fn() => ['status' => 429, 'body' => '', 'error' => '']));
        $this->assert_result($results, 'challenge', 'fail', get_string('testdetail_http', 'vrroomruntime_companion', 429));
    }

    /**
     * A wrong MAC, a changed nonce and a stale timestamp fail.
     */
    public function test_challenge_bad_answers(): void {
        $badmac = get_string('testdetail_badmac', 'vrroomruntime_companion');

        // Signed with another secret: a stranger's server.
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer(
            $claims,
            ['secret' => strrev(self::SECRET)]
        )));
        $this->assert_result($results, 'challenge', 'fail', $badmac);

        // Another nonce, correctly signed for it.
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer(
            $claims,
            ['nonce' => str_repeat('0', 32)]
        )));
        $this->assert_result($results, 'challenge', 'fail', $badmac);

        // A clock 121 seconds off.
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['ts' => self::NOW + 121])));
        $this->assert_result($results, 'challenge', 'fail', get_string('testdetail_clock', 'vrroomruntime_companion'));

        // 120 seconds off is still fine.
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer($claims, ['ts' => self::NOW - 120])));
        $this->assert_result($results, 'challenge', 'ok', get_string('testdetail_nofeatures', 'vrroomruntime_companion'));

        // A MAC over another issuer.
        $results = $this->run_tester($this->companion(fn(array $claims) => $this->answer(
            $claims,
            ['iss' => 'https://other.example.org']
        )));
        $this->assert_result($results, 'challenge', 'fail', $badmac);

        // Missing fields.
        $results = $this->run_tester($this->companion(fn() => ['status' => 200,
            'body' => '{"service":"vrroom-sync","protocol":1}', 'error' => '']));
        $this->assert_result($results, 'challenge', 'fail', get_string('testdetail_invalid', 'vrroomruntime_companion'));
    }

    /**
     * LiveKit: none set is skipped, partly set fails, a refused key fails, both answers pass.
     */
    public function test_livekit(): void {
        $companion = $this->companion(fn(array $claims) => $this->answer($claims));

        set_config('livekiturl', 'wss://livekit.example.org', 'vrroomruntime_companion');
        $results = $this->run_tester($companion);
        $this->assert_result($results, 'livekit', 'fail', get_string('testdetail_livekitincomplete', 'vrroomruntime_companion'));
        $this->assert_result($results, 'livekitauth', 'skip', $this->skipped());

        set_config('livekitkey', 'APIkey123', 'vrroomruntime_companion');
        set_config('livekitsecret', self::LIVEKIT_SECRET, 'vrroomruntime_companion');

        // LiveKit down.
        $results = $this->run_tester(function (string $method, string $url, array $headers) use ($companion) {
            if (str_starts_with($url, 'https://livekit.example.org')) {
                return ['status' => 0, 'body' => '', 'error' => 'timeout'];
            }
            return $companion($method, $url, $headers);
        });
        $this->assert_result($results, 'livekit', 'fail', get_string('testdetail_network', 'vrroomruntime_companion', 'timeout'));
        $this->assert_result($results, 'livekitauth', 'skip', $this->skipped());

        // Key refused.
        $results = $this->run_tester(function (string $method, string $url, array $headers) use ($companion) {
            if ($url === 'https://livekit.example.org/') {
                return ['status' => 200, 'body' => 'OK', 'error' => ''];
            }
            if (str_starts_with($url, 'https://livekit.example.org')) {
                return ['status' => 401, 'body' => '', 'error' => ''];
            }
            return $companion($method, $url, $headers);
        });
        $this->assert_result($results, 'livekit', 'ok', '');
        $refused = get_string('testdetail_livekitunauthorised', 'vrroomruntime_companion');
        $this->assert_result($results, 'livekitauth', 'fail', $refused);

        // Everything passes.
        $this->requests = [];
        $results = $this->run_tester(function (string $method, string $url, array $headers) use ($companion) {
            if (str_starts_with($url, 'https://livekit.example.org')) {
                return ['status' => 200, 'body' => $method === 'POST' ? '{"rooms":[]}' : 'OK', 'error' => ''];
            }
            return $companion($method, $url, $headers);
        });
        foreach ($results as $result) {
            $this->assertSame('ok', $result['status'], $result['check']);
        }
        $listrooms = end($this->requests);
        $this->assertSame('POST', $listrooms['method']);
        $this->assertSame('https://livekit.example.org/twirp/livekit.RoomService/ListRooms', $listrooms['url']);
        $this->assertSame('{}', $listrooms['body']);
        $this->assertContains('Content-Type: application/json', $listrooms['headers']);
        $claims = $this->bearer_claims($listrooms['headers'], self::LIVEKIT_SECRET);
        $this->assertSame('APIkey123', $claims['iss']);
        $this->assertSame(['roomList' => true], $claims['video']);

        // No secret anywhere in the results or the requests.
        $json = json_encode([$results, $this->requests]);
        $this->assertStringNotContainsString(self::SECRET, $json);
        $this->assertStringNotContainsString(self::LIVEKIT_SECRET, $json);
    }

    /**
     * Run the tester with a scripted client.
     *
     * @param callable $handler fn(string $method, string $url, array $headers, string $body): array
     * @return array The results.
     */
    private function run_tester(callable $handler): array {
        $test = $this;
        $client = new class ($handler, $test) implements http_client {
            /**
             * Constructor.
             *
             * @param mixed $handler The scripted answers.
             * @param connection_tester_test $test The test, which records the requests.
             */
            public function __construct(
                /** @var mixed The scripted answers. */
                private $handler,
                /** @var connection_tester_test The test. */
                private connection_tester_test $test,
            ) {
            }

            /**
             * Record the request and answer it from the script.
             *
             * @param string $method Method.
             * @param string $url Address.
             * @param array $headers Header lines.
             * @param string $body Body.
             * @param int $timeout Seconds.
             * @return array
             */
            public function request(string $method, string $url, array $headers, string $body, int $timeout): array {
                $this->test->record(['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body,
                    'timeout' => $timeout]);
                return ($this->handler)($method, $url, $headers, $body);
            }
        };
        $this->tester = new connection_tester($client);
        return $this->tester->run(self::NOW);
    }

    /**
     * Record a request of the fake client.
     *
     * @param array $request The request.
     */
    public function record(array $request): void {
        $this->assertSame(connection_tester::TIMEOUT, $request['timeout']);
        $this->requests[] = $request;
    }

    /**
     * A healthy companion whose challenge answer comes from $challenge.
     *
     * @param callable $challenge fn(array $claims): array, given the verified test token's claims.
     * @return callable The handler.
     */
    private function companion(callable $challenge): callable {
        return function (string $method, string $url, array $headers) use ($challenge): array {
            if (str_ends_with($url, '/healthz')) {
                return ['status' => 200, 'body' => self::HEALTHY, 'error' => ''];
            }
            if (str_ends_with($url, '/v1/challenge')) {
                return $challenge($this->bearer_claims($headers, self::SECRET));
            }
            return ['status' => 404, 'body' => '', 'error' => ''];
        };
    }

    /**
     * A challenge answer as vrroom-sync makes it, with optional changes.
     *
     * @param array $claims The verified test token's claims.
     * @param array $change Overrides: secret, nonce, ts, iss; added: features, origin, limits, status, refused.
     * @return array The response.
     */
    private function answer(array $claims, array $change = []): array {
        $nonce = $change['nonce'] ?? $claims['nonce'];
        $ts = $change['ts'] ?? self::NOW;
        $iss = $change['iss'] ?? $claims['iss'];
        $mac = hash_hmac('sha256', "vrroom-sync/challenge/1\n{$nonce}\n{$iss}\n{$ts}", $change['secret'] ?? self::SECRET);
        $answer = ['service' => 'vrroom-sync', 'protocol' => 1, 'version' => '0.1.0', 'nonce' => $nonce, 'ts' => $ts,
            'livekitadmin' => false, 'mac' => $mac];
        foreach (['features', 'origin', 'limits', 'status', 'refused'] as $key) {
            if (array_key_exists($key, $change)) {
                $answer[$key] = $change[$key];
            }
        }
        return ['status' => 200, 'error' => '', 'body' => json_encode($answer)];
    }

    /**
     * The verified claims of the Bearer token in a request's headers.
     *
     * @param array $headers Header lines.
     * @param string $secret The key.
     * @return array
     */
    private function bearer_claims(array $headers, string $secret): array {
        foreach ($headers as $header) {
            if (str_starts_with($header, 'Authorization: Bearer ')) {
                $token = substr($header, strlen('Authorization: Bearer '));
                return json_decode(json_encode(JWT::decode($token, new Key($secret, 'HS256'))), true);
            }
        }
        $this->fail('No Bearer token in the request.');
    }

    /**
     * The detail of a check that was not run because the one before failed.
     *
     * @return string
     */
    private function skipped(): string {
        return get_string('testdetail_skipped', 'vrroomruntime_companion');
    }

    /**
     * A handler that fails the test when called.
     *
     * @return array
     */
    private function fail_request(): array {
        $this->fail('No request may be made.');
    }

    /**
     * The result of one check.
     *
     * @param array $results All results.
     * @param string $check The check.
     * @return array
     */
    private function find_result(array $results, string $check): array {
        foreach ($results as $result) {
            if ($result['check'] === $check) {
                return $result;
            }
        }
        $this->fail("No result for {$check}.");
    }

    /**
     * Assert one check's status and detail.
     *
     * @param array $results All results.
     * @param string $check The check.
     * @param string $status Expected status.
     * @param string $detail Expected detail.
     */
    private function assert_result(array $results, string $check, string $status, string $detail): void {
        $result = $this->find_result($results, $check);
        $this->assertSame($status, $result['status'], $check . ': ' . $result['detail']);
        $this->assertSame($detail, $result['detail'], $check);
    }
}
