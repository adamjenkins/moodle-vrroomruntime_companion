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

/**
 * Tests for the teachers' pre-flight check, with a scripted HTTP client (no network).
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(preflight::class)]
final class preflight_test extends \advanced_testcase {
    /** @var string Shared secret of the tests (40 characters). */
    private const SECRET = 'companion-shared-secret-0123456789abcdef';

    /** @var string The component. */
    private const COMPONENT = 'vrroomruntime_companion';

    /** @var int Requests the fake client received. */
    private int $requests = 0;

    /**
     * Configure the companion service.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', self::COMPONENT);
        set_config('secret', self::SECRET, self::COMPONENT);
        $this->requests = 0;
    }

    /**
     * Not set up: "will not work", with the solo line, and no network call.
     */
    public function test_not_configured(): void {
        set_config('secret', '', self::COMPONENT);
        $this->setAdminUser();
        $check = preflight::check(null, \context_system::instance(), $this->tester(fn() => $this->fail('No request.')));
        $this->assertSame(preflight::FAIL, $check['status']);
        $this->assertSame(
            get_string('preflight_fail', self::COMPONENT, get_string('preflight_notconfigured', self::COMPONENT)),
            $check['headline']
        );
        $this->assertSame(get_string('preflight_solo', self::COMPONENT), $check['detail']);
        // An administrator gets the admin steps and the connection test.
        $this->assertSame(connection_tester::fix_steps('notconfigured'), $check['fix']);
        $this->assertStringEndsWith('/mod/vrroom/runtime/companion/testconnection.php', $check['link']['url']);
        $this->assertSame(0, $this->requests);
    }

    /**
     * A teacher who cannot change site settings is told whom to ask and what else to choose.
     */
    public function test_teacher_fix(): void {
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $check = preflight::check(null, \context_course::instance($course->id), $this->tester($this->unreachable()));
        $this->assertSame(preflight::FAIL, $check['status']);
        $this->assertSame(
            get_string('preflight_fail', self::COMPONENT, get_string('preflight_unreachable', self::COMPONENT)),
            $check['headline']
        );
        $this->assertSame(
            [get_string('preflight_fixteacher', self::COMPONENT), get_string('preflight_fixbuiltin', self::COMPONENT)],
            $check['fix']
        );
        $this->assertNull($check['link']);
    }

    /**
     * A working companion: "will work", with the room size; voice is named only when set up.
     */
    public function test_ok(): void {
        $this->setAdminUser();
        $check = preflight::check(null, \context_system::instance(), $this->tester($this->companion([])));
        $this->assertSame(preflight::OK, $check['status']);
        $this->assertSame(get_string('preflight_ok', self::COMPONENT), $check['headline']);
        $this->assertSame(get_string('preflight_oknovoice', self::COMPONENT, 50), $check['detail']);
        $this->assertSame([], $check['fix']);
        $this->assertNull($check['link']);
    }

    /**
     * The result is kept for a minute: a second check makes no request; new settings probe again.
     */
    public function test_cache(): void {
        $this->setAdminUser();
        $context = \context_system::instance();
        preflight::check(null, $context, $this->tester($this->companion([])));
        $first = $this->requests;
        $this->assertGreaterThan(0, $first);
        preflight::check(null, $context, $this->tester(fn() => $this->fail('No request.')));
        $this->assertSame($first, $this->requests);

        set_config('url', 'https://other.example.org', self::COMPONENT);
        $check = preflight::check(null, $context, $this->tester($this->unreachable()));
        $this->assertSame(preflight::FAIL, $check['status']);
    }

    /**
     * Summaries: the first failure of the room itself wins; voice and room size are warnings.
     */
    public function test_summarise(): void {
        $fail = fn(string $check, string $kind) => ['check' => $check, 'status' => 'fail', 'kind' => $kind];
        $ok = fn(string $check) => ['check' => $check, 'status' => 'ok', 'kind' => ''];

        $summary = preflight::summarise([$ok('settings'), $fail('health', 'proxydown'), $fail('livekit', 'refused')], []);
        $this->assertSame('proxydown', $summary['kind']);
        $this->assertSame('', $summary['voice']);

        $summary = preflight::summarise([$ok('settings'), $ok('health'), $fail('challenge', 'originrefused')], []);
        $this->assertSame('originrefused', $summary['kind']);
        $this->assertSame(connection_tester::origin(config::issuer()), $summary['a']);

        $summary = preflight::summarise(
            [$ok('settings'), $ok('health'), $ok('challenge'), $fail('livekitauth', 'livekitunauthorised')],
            ['peers' => 20]
        );
        $this->assertSame('', $summary['kind']);
        $this->assertSame('livekitunauthorised', $summary['voice']);
        $this->assertSame(20, $summary['peers']);

        // The companion's own link to the voice server counts only when this site uses voice.
        $summary = preflight::summarise([$ok('settings')], ['livekit' => 'unreachable']);
        $this->assertSame('', $summary['voice']);
        set_config('livekiturl', 'wss://livekit.example.org', self::COMPONENT);
        set_config('livekitkey', 'APIkey123', self::COMPONENT);
        set_config('livekitsecret', 'livekit-api-secret-0123456789abcdefghijkl', self::COMPONENT);
        $summary = preflight::summarise([$ok('settings')], ['livekit' => 'unreachable']);
        $this->assertSame('voicedown', $summary['voice']);
    }

    /**
     * The reasons of the problem kinds.
     */
    public function test_reason(): void {
        $this->assertSame('unreachable', preflight::reason('timeout'));
        $this->assertSame('unreachable', preflight::reason('tls'));
        $this->assertSame('secret', preflight::reason('badmac'));
        $this->assertSame('origin', preflight::reason('forbidden'));
        $this->assertSame('outdated', preflight::reason('protocol'));
        $this->assertSame('error', preflight::reason('somethingnew'));
        $reasons = ['unreachable', 'secret', 'origin', 'outdated', 'error', 'notconfigured', 'mixedcontent', 'invalid', 'clock'];
        foreach ($reasons as $r) {
            $this->assertTrue(get_string_manager()->string_exists('preflight_' . $r, self::COMPONENT), $r);
        }
    }

    /**
     * The students' reach hint comes from the cache only: unknown until a check ran, then 'ok' or
     * 'fail' for the current settings; never a request of its own.
     */
    public function test_reach(): void {
        $this->setAdminUser();
        $context = \context_system::instance();
        $this->assertSame('', preflight::reach());
        $this->assertSame(0, $this->requests);

        preflight::check(null, $context, $this->tester($this->companion([])));
        $this->assertSame('ok', preflight::reach());

        set_config('url', 'https://other.example.org', self::COMPONENT);
        $this->assertSame('', preflight::reach());
        preflight::check(null, $context, $this->tester($this->unreachable()));
        $this->assertSame('fail', preflight::reach());

        set_config('secret', '', self::COMPONENT);
        $this->assertSame('', preflight::reach());
    }

    /**
     * A room size above the companion's limit is a warning that names both numbers.
     */
    public function test_limit_warning(): void {
        $this->setAdminUser();
        $vrroom = (object)['livemode' => 1, 'runtime' => 'companion', 'livemaxusers' => 40];
        $tester = $this->tester($this->companion(['limits' => ['peers' => 30]]));
        $check = preflight::check($vrroom, \context_system::instance(), $tester);
        $this->assertSame(preflight::WARNING, $check['status']);
        $a = (object)['server' => 30, 'activity' => 40];
        $this->assertSame(
            get_string('preflight_warn', self::COMPONENT, get_string('preflight_limit', self::COMPONENT, $a)),
            $check['headline']
        );
    }

    /**
     * Refused connections: reasons that point to a setting make a warning with their fixes; others only add the line;
     * a companion that does not report them adds nothing.
     */
    public function test_refused(): void {
        $this->setAdminUser();
        $context = \context_system::instance();
        $refused = ['minutes' => 60, 'total' => 12, 'reasons' => ['signature' => 10, 'issuer' => 2]];
        $check = preflight::check(null, $context, $this->tester($this->companion(['refused' => $refused])));
        $this->assertSame(preflight::WARNING, $check['status']);
        $this->assertSame(
            get_string('preflight_warn', self::COMPONENT, get_string('preflight_refused', self::COMPONENT)),
            $check['headline']
        );
        $this->assertStringStartsWith('Refused in the last hour: 12 (wrong secret 10, site not allowed 2).', $check['detail']);
        $this->assertSame([get_string('refusedfix_signature', self::COMPONENT),
            get_string('refusedfix_issuer', self::COMPONENT, config::issuer())], $check['fix']);

        \cache::make_from_params(\cache_store::MODE_APPLICATION, self::COMPONENT, 'preflight')->purge();
        $refused = ['minutes' => 60, 'total' => 3, 'reasons' => ['full' => 3]];
        $check = preflight::check(null, $context, $this->tester($this->companion(['refused' => $refused])));
        $this->assertSame(preflight::OK, $check['status']);
        $this->assertSame(
            get_string('preflight_oknovoice', self::COMPONENT, 50) . ' Refused in the last hour: 3 (room full 3).',
            $check['detail']
        );

        // A teacher gets the warning with the teacher's advice, not the settings.
        \cache::make_from_params(\cache_store::MODE_APPLICATION, self::COMPONENT, 'preflight')->purge();
        $this->setUser($this->getDataGenerator()->create_user());
        $refused = ['minutes' => 60, 'total' => 1, 'reasons' => ['origin' => 1]];
        $check = preflight::check(null, $context, $this->tester($this->companion(['refused' => $refused])));
        $this->assertSame(preflight::WARNING, $check['status']);
        $this->assertSame([get_string('preflight_fixteacher', self::COMPONENT)], $check['fix']);
    }

    /**
     * A tester whose HTTP client answers from $handler.
     *
     * @param callable $handler fn(string $method, string $url, array $headers): array
     * @return connection_tester
     */
    private function tester(callable $handler): connection_tester {
        $test = $this;
        $client = new class ($handler, $test) implements http_client {
            /**
             * Constructor.
             *
             * @param mixed $handler The scripted answers.
             * @param preflight_test $test The test, which counts the requests.
             */
            public function __construct(
                /** @var mixed The scripted answers. */
                private $handler,
                /** @var preflight_test The test. */
                private preflight_test $test,
            ) {
            }

            /**
             * Count the request and answer it from the script.
             *
             * @param string $method Method.
             * @param string $url Address.
             * @param array $headers Header lines.
             * @param string $body Body.
             * @param int $timeout Seconds.
             * @return array
             */
            public function request(string $method, string $url, array $headers, string $body, int $timeout): array {
                $this->test->count_request();
                return ($this->handler)($method, $url, $headers);
            }
        };
        return new connection_tester($client, preflight::TIMEOUT);
    }

    /**
     * Count a request of the fake client.
     */
    public function count_request(): void {
        $this->requests++;
    }

    /**
     * A handler for a companion that cannot be reached.
     *
     * @return callable
     */
    private function unreachable(): callable {
        return fn() => ['status' => 0, 'body' => '', 'error' => 'Connection refused', 'errno' => 7];
    }

    /**
     * A working companion whose challenge answer carries $extra.
     *
     * @param array $extra Keys added to the challenge answer.
     * @return callable
     */
    private function companion(array $extra): callable {
        return function (string $method, string $url, array $headers) use ($extra): array {
            if (str_ends_with($url, '/healthz')) {
                return ['status' => 200, 'body' => '{"status":"ok","service":"vrroom-sync","protocol":1}', 'error' => ''];
            }
            foreach ($headers as $header) {
                if (str_starts_with($header, 'Authorization: Bearer ')) {
                    $claims = (array)\Firebase\JWT\JWT::decode(
                        substr($header, 22),
                        new \Firebase\JWT\Key(self::SECRET, 'HS256')
                    );
                }
            }
            $ts = time();
            $mac = hash_hmac('sha256', "vrroom-sync/challenge/1\n{$claims['nonce']}\n{$claims['iss']}\n{$ts}", self::SECRET);
            $answer = ['service' => 'vrroom-sync', 'protocol' => 1, 'nonce' => $claims['nonce'], 'ts' => $ts, 'mac' => $mac];
            return ['status' => 200, 'error' => '', 'body' => json_encode($answer + $extra)];
        };
    }
}
