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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace vrroomruntime_companion\external;

use core_external\external_api;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use vrroomruntime_companion\local\voicecheck as limiter;

/**
 * Tests of the students' voice check service and its rate limit.
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(voicecheck::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(limiter::class)]
final class voicecheck_test extends \advanced_testcase {
    /** @var string LiveKit API secret of the tests. */
    private const LIVEKIT_SECRET = 'livekit-api-secret-0123456789abcdefghijkl';

    /**
     * Configure the companion service and LiveKit.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', 'vrroomruntime_companion');
        set_config('secret', 'companion-shared-secret-0123456789abcdef', 'vrroomruntime_companion');
        set_config('livekiturl', 'wss://livekit.example.org', 'vrroomruntime_companion');
        set_config('livekitkey', 'APIkey123', 'vrroomruntime_companion');
        set_config('livekitsecret', self::LIVEKIT_SECRET, 'vrroomruntime_companion');
    }

    /**
     * One test token per Moodle session, and at most LIMIT an hour per user across sessions.
     */
    public function test_rate_limit(): void {
        global $SESSION;
        [$cmid, $course] = $this->create_activity();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $first = $this->check($cmid);
        $this->assertSame('ok', $first['status']);
        $this->assertSame('wss://livekit.example.org', $first['url']);
        $claims = json_decode(json_encode(JWT::decode($first['token'], new Key(self::LIVEKIT_SECRET, 'HS256'))), true);
        $this->assertStringStartsWith('vrroom-test-', $claims['video']['room']);
        $this->assertFalse($claims['video']['canPublish']);
        $this->assertSame(1, $claims['roomConfig']['maxParticipants']);

        // The same session again: no second token.
        $this->assertSame(['status' => 'done', 'url' => '', 'token' => ''], $this->check($cmid));

        // New sessions (a new login) get one each, up to the limit in the hour.
        for ($i = 2; $i <= limiter::LIMIT; $i++) {
            unset($SESSION->vrroomruntime_companion_voicecheck);
            $this->assertSame('ok', $this->check($cmid)['status'], 'session ' . $i);
        }
        unset($SESSION->vrroomruntime_companion_voicecheck);
        $this->assertSame(['status' => 'ratelimited', 'url' => '', 'token' => ''], $this->check($cmid));

        // Another user has their own allowance.
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertSame('ok', $this->check($cmid)['status']);
    }

    /**
     * The limit is a rolling window: an hour later the user may check again.
     */
    public function test_window(): void {
        global $SESSION;
        $now = time();
        for ($i = 0; $i < limiter::LIMIT; $i++) {
            unset($SESSION->vrroomruntime_companion_voicecheck);
            $this->assertSame(limiter::GRANTED, limiter::claim(42, $now + $i));
        }
        unset($SESSION->vrroomruntime_companion_voicecheck);
        $this->assertSame(limiter::LIMITED, limiter::claim(42, $now + limiter::WINDOW - 1));
        $this->assertSame(limiter::GRANTED, limiter::claim(42, $now + limiter::WINDOW + 1));
    }

    /**
     * Without voice, or for an activity not in companion live mode, there is nothing to check and nothing is counted.
     */
    public function test_none(): void {
        [$cmid, $course] = $this->create_activity();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        set_config('livekitsecret', '', 'vrroomruntime_companion');
        for ($i = 0; $i <= limiter::LIMIT; $i++) {
            $this->assertSame(['status' => 'none', 'url' => '', 'token' => ''], $this->check($cmid));
        }
        set_config('livekitsecret', self::LIVEKIT_SECRET, 'vrroomruntime_companion');
        [$builtin] = $this->create_activity('builtin', $course);
        $this->assertSame('none', $this->check($builtin)['status']);
        $this->assertSame('ok', $this->check($cmid)['status']);
    }

    /**
     * Someone who cannot view the activity gets an exception, not a token.
     */
    public function test_requires_view(): void {
        [$cmid] = $this->create_activity();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        $this->check($cmid);
    }

    /**
     * Call the service and clean its answer.
     *
     * @param int $cmid The activity.
     * @return array
     */
    private function check(int $cmid): array {
        return external_api::clean_returnvalue(voicecheck::execute_returns(), voicecheck::execute($cmid));
    }

    /**
     * Create an activity with live mode on.
     *
     * @param string $runtime The run mode.
     * @param \stdClass|null $course The course, or null for a new one.
     * @return array [cmid, course]
     */
    private function create_activity(string $runtime = 'companion', ?\stdClass $course = null): array {
        $course = $course ?? $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_module('vrroom', ['course' => $course->id, 'runtime' => $runtime,
            'livemode' => 1]);
        return [(int)$record->cmid, $course];
    }
}
