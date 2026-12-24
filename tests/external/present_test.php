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

namespace vrroomruntime_companion\external;

use core_external\external_api;
use Firebase\JWT\JWT;
use vrroomruntime_companion\local\config;

/**
 * Tests of the presence web service: a receipt signed by the companion is taken only for the caller's own peer, a room
 * of this activity the caller may join now and the caller's own attempt in progress.
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(present::class)]
final class present_test extends \advanced_testcase {
    /** @var string Shared secret of the tests (40 characters). */
    private const SECRET = 'companion-shared-secret-0123456789abcdef';

    /** @var string Another secret, for a receipt this site's companion did not sign. */
    private const OTHER_SECRET = 'some-other-companion-secret-0123456789ab';

    /** @var string The presence class of mod_vrroom. */
    private const PRESENCE = '\mod_vrroom\local\live\presence';

    /**
     * Configure the companion service.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', 'vrroomruntime_companion');
        set_config('secret', self::SECRET, 'vrroomruntime_companion');
    }

    /**
     * A receipt for the caller's own peer and room is taken: presence is recorded in the caller's attempt.
     */
    public function test_receipt_records_presence(): void {
        $this->require_presence();
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);

        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assertSame(['recorded' => true], $this->present($cmid, (int)$attempt->id, $receipt));

        $rows = $this->presence_rows((int)$attempt->id);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame(\mod_vrroom\local\live\presence::room_key(0, 1), $row->objectid);
        $this->assertSame(0, (int)$row->clientasserted);
        $this->assertSame(present::statement_id($receipt), $row->statementid);
    }

    /**
     * The same receipt sent twice is recorded once.
     */
    public function test_same_receipt_twice_records_once(): void {
        $this->require_presence();
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);

        // A receipt of a minute ago (still valid), then the current one.
        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0, ['iat' => time() - 60, 'exp' => time() + 60]);
        $this->assertSame(['recorded' => true], $this->present($cmid, (int)$attempt->id, $receipt));
        $this->assertSame(['recorded' => false], $this->present($cmid, (int)$attempt->id, $receipt));
        $this->assertCount(1, $this->presence_rows((int)$attempt->id));

        // The next receipt (another iat) is a new one.
        $next = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assertSame(['recorded' => true], $this->present($cmid, (int)$attempt->id, $next));
        $this->assertCount(2, $this->presence_rows((int)$attempt->id));
    }

    /**
     * Cross-course: a receipt of an activity in another course is refused with this activity's cmid, and with its own
     * cmid by someone not enrolled in that course.
     */
    public function test_other_course_activity_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$othercmid, $othercourse, $othervrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        // The same student, enrolled in the other course too, with an attempt there.
        $this->getDataGenerator()->enrol_user($student->id, $othercourse->id, 'student');
        /** @var \mod_vrroom_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_vrroom');
        $otherattempt = $generator->create_attempt((int)$othervrroom->id, (int)$student->id);
        $this->setUser($student);

        // Made for the other course's activity (its peer id and room), presented with this activity.
        $otherreceipt = $this->receipt((int)$student->id, (int)$othervrroom->id, 0);
        $this->assert_refused($cmid, (int)$attempt->id, $otherreceipt, 'errorpresencepeer');
        // Own peer id here, but the other activity's room.
        $mixed = $this->sign([
            'sub' => config::peer_id((int)$student->id, (int)$vrroom->id),
            'room' => config::room_id((int)$othervrroom->id, 0),
        ]);
        $this->assert_refused($cmid, (int)$attempt->id, $mixed, 'errorpresenceroom');
        // This activity's receipt with the other activity's attempt.
        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assert_refused($cmid, (int)$otherattempt->id, $receipt, 'errorpresenceattempt');

        // Someone enrolled only in this course presents a receipt of the other course's activity with its own cmid.
        [$outsider, $outsiderattempt] = $this->learner($course, $vrroom);
        $this->setUser($outsider);
        $outsiderreceipt = $this->receipt((int)$outsider->id, (int)$othervrroom->id, 0);
        try {
            present::execute($othercmid, (int)$outsiderattempt->id, $outsiderreceipt);
            $this->fail('A receipt was taken in a course the caller is not enrolled in.');
        } catch (\require_login_exception $e) {
            $this->assertSame('requireloginerror', $e->errorcode);
        }
        $this->assertSame(0, $this->count_presence());
    }

    /**
     * Not in the room: with groups, a receipt for the room of a group the caller is not in is refused; their own
     * group's room is taken.
     */
    public function test_room_of_another_group_refused(): void {
        global $DB;
        [$cmid, $course, $vrroom] = $this->create_activity();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cmid]);
        rebuild_course_cache((int)$course->id, true);
        $groupa = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group B']);
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $student->id]);
        $this->setUser($student);

        foreach ([(int)$groupb->id, 0] as $groupid) {
            $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, $groupid);
            $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorpresenceroom');
        }

        if (class_exists(self::PRESENCE)) {
            $own = $this->receipt((int)$student->id, (int)$vrroom->id, (int)$groupa->id);
            $this->assertSame(['recorded' => true], $this->present($cmid, (int)$attempt->id, $own));
            $rows = $this->presence_rows((int)$attempt->id);
            $this->assertCount(1, $rows);
            $this->assertSame(\mod_vrroom\local\live\presence::room_key((int)$groupa->id, 1), reset($rows)->objectid);
        }
    }

    /**
     * Another person's receipt is refused, even in the same room.
     */
    public function test_other_users_receipt_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        [$other] = $this->learner($course, $vrroom);
        $this->setUser($student);

        $receipt = $this->receipt((int)$other->id, (int)$vrroom->id, 0);
        $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorpresencepeer');
    }

    /**
     * Expired, too long-lived or future receipts are refused.
     */
    public function test_expired_receipt_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);
        $now = time();

        $cases = [
            'expired' => ['iat' => $now - 200, 'exp' => $now - 80],
            'longer than 120 s' => ['iat' => $now, 'exp' => $now + 300],
            'from the future' => ['iat' => $now + 60, 'exp' => $now + 180],
            'no expiry' => ['iat' => $now, 'exp' => null],
        ];
        foreach ($cases as $times) {
            $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0, $times);
            $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorpresencereceipt');
        }
    }

    /**
     * A receipt not signed with this site's shared secret is refused, and so is a tampered one.
     */
    public function test_wrong_signature_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);

        $claims = $this->claims((int)$student->id, (int)$vrroom->id, 0);
        $other = JWT::encode($claims, self::OTHER_SECRET, 'HS256');
        $this->assert_refused($cmid, (int)$attempt->id, $other, 'errorpresencereceipt');

        // A valid receipt whose claims were changed after signing (another room).
        $parts = explode('.', $this->sign($claims));
        $claims['room'] = config::room_id((int)$vrroom->id, 1);
        $parts[1] = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');
        $this->assert_refused($cmid, (int)$attempt->id, implode('.', $parts), 'errorpresencereceipt');

        foreach (['', 'not a receipt', str_repeat('a', 3000)] as $junk) {
            $this->assert_refused($cmid, (int)$attempt->id, $junk, 'errorpresencereceipt');
        }
    }

    /**
     * A token meant for something else is refused: another audience (a join token's), another purpose, another site.
     */
    public function test_wrong_audience_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);

        $cases = [
            ['aud' => 'vrroom-sync'],
            ['aud' => 'vrroom-sync', 'vrroom' => 'join'],
            ['vrroom' => 'join'],
            ['aud' => null],
            ['v' => 2],
            ['iss' => 'https://another.example.org'],
        ];
        foreach ($cases as $changes) {
            $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0, $changes);
            $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorpresencereceipt');
        }

        // The join service's own token for this person and room is not a receipt.
        $join = join::execute($cmid, (int)$attempt->id, 0);
        $this->assert_refused($cmid, (int)$attempt->id, $join['token'], 'errorpresencereceipt');
    }

    /**
     * Another person's attempt is refused, even with the caller's own receipt.
     */
    public function test_attempt_not_callers_refused(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student] = $this->learner($course, $vrroom);
        [, $otherattempt] = $this->learner($course, $vrroom);
        $this->setUser($student);

        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assert_refused($cmid, (int)$otherattempt->id, $receipt, 'errorpresenceattempt');
        $this->assert_refused($cmid, 0, $receipt, 'errorpresenceattempt');
    }

    /**
     * A finished attempt is refused.
     */
    public function test_finished_attempt_refused(): void {
        global $DB;
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);
        $DB->set_field(
            'vrroom_attempts',
            'state',
            \mod_vrroom\local\attempt\attempt_manager::STATE_FINISHED,
            ['id' => $attempt->id]
        );

        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorpresenceattempt');
    }

    /**
     * With live rooms off in the activity, nothing is taken.
     */
    public function test_live_off_refused(): void {
        global $DB;
        [$cmid, $course, $vrroom] = $this->create_activity();
        [$student, $attempt] = $this->learner($course, $vrroom);
        $this->setUser($student);
        $DB->set_field('vrroom', 'livemode', 0, ['id' => $vrroom->id]);

        $receipt = $this->receipt((int)$student->id, (int)$vrroom->id, 0);
        $this->assert_refused($cmid, (int)$attempt->id, $receipt, 'errorlivedisabled');
    }

    /**
     * Statement ids are uuid-shaped, the same for the same receipt however its signature is written, and different for
     * another.
     */
    public function test_statement_id(): void {
        $id = present::statement_id('a.b.c');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
        $this->assertSame($id, present::statement_id('a.b.c'));
        $this->assertNotSame($id, present::statement_id('a.d.c'));

        // The library takes a signature with padding too: it is the same receipt.
        $receipt = $this->receipt(2, 1, 0);
        $this->assertEquals(present::decode($receipt), present::decode($receipt . '='));
        $this->assertSame(present::statement_id($receipt), present::statement_id($receipt . '='));
    }

    /**
     * Assert that presenting a receipt is refused with an error of this plugin, and writes no presence.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid Attempt id.
     * @param string $receipt The receipt.
     * @param string $errorcode The expected error code.
     */
    private function assert_refused(int $cmid, int $attemptid, string $receipt, string $errorcode): void {
        $before = $this->count_presence();
        try {
            present::execute($cmid, $attemptid, $receipt);
            $this->fail("A receipt was taken that should have been refused with {$errorcode}.");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            $this->assertSame('vrroomruntime_companion', $e->module);
            $this->assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
        $this->assertSame($before, $this->count_presence());
    }

    /**
     * Call the service and clean the result as the web service layer does.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid Attempt id.
     * @param string $receipt The receipt.
     * @return array
     */
    private function present(int $cmid, int $attemptid, string $receipt): array {
        return external_api::clean_returnvalue(present::execute_returns(), present::execute($cmid, $attemptid, $receipt));
    }

    /**
     * The claims of a receipt as the companion makes them, with changes (a null value leaves the claim out).
     *
     * @param int $userid The user.
     * @param int $vrroomid The activity.
     * @param int $groupid The room's group.
     * @param array $changes Claim changes.
     * @return array
     */
    private function claims(int $userid, int $vrroomid, int $groupid, array $changes = []): array {
        $now = time();
        $claims = array_merge([
            'iss' => config::issuer(),
            'aud' => 'vrroom-moodle',
            'vrroom' => 'present',
            'sub' => config::peer_id($userid, $vrroomid),
            'room' => config::room_id($vrroomid, $groupid),
            'iat' => $now,
            'exp' => $now + 120,
            'v' => 1,
        ], $changes);
        return array_filter($claims, fn($value) => $value !== null);
    }

    /**
     * A receipt signed with the shared secret.
     *
     * @param int $userid The user.
     * @param int $vrroomid The activity.
     * @param int $groupid The room's group.
     * @param array $changes Claim changes.
     * @return string
     */
    private function receipt(int $userid, int $vrroomid, int $groupid, array $changes = []): string {
        // The claims as they are: a claim changed to null is left out, not given its default again by sign().
        return JWT::encode($this->claims($userid, $vrroomid, $groupid, $changes), self::SECRET, 'HS256');
    }

    /**
     * Sign claims with the shared secret (the other claims as the companion sets them).
     *
     * @param array $claims Claims; missing ones get the companion's values.
     * @return string
     */
    private function sign(array $claims): string {
        $now = time();
        $claims = array_merge(['iss' => config::issuer(), 'aud' => 'vrroom-moodle', 'vrroom' => 'present', 'iat' => $now,
            'exp' => $now + 120, 'v' => 1], $claims);
        return JWT::encode($claims, self::SECRET, 'HS256');
    }

    /**
     * Skip a test that needs mod_vrroom's presence record when this mod_vrroom has none.
     */
    private function require_presence(): void {
        if (!class_exists(self::PRESENCE)) {
            $this->markTestSkipped('This mod_vrroom has no \mod_vrroom\local\live\presence.');
        }
    }

    /**
     * The presence rows of an attempt.
     *
     * @param int $attemptid The attempt.
     * @return array
     */
    private function presence_rows(int $attemptid): array {
        global $DB;
        return $DB->get_records('vrroom_events', ['attemptid' => $attemptid, 'verb' => 'present']);
    }

    /**
     * All presence rows of the site.
     *
     * @return int
     */
    private function count_presence(): int {
        global $DB;
        return $DB->count_records('vrroom_events', ['verb' => 'present']);
    }

    /**
     * A learner with an attempt in progress.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $vrroom vrroom row.
     * @return array [user, attempt]
     */
    private function learner(\stdClass $course, \stdClass $vrroom): array {
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \mod_vrroom_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_vrroom');
        return [$user, $generator->create_attempt((int)$vrroom->id, (int)$user->id)];
    }

    /**
     * Create an activity of this run mode with live mode on, in a new course.
     *
     * @return array [cmid, course, vrroom row]
     */
    private function create_activity(): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $record = $this->getDataGenerator()->create_module('vrroom', ['course' => $course->id, 'runtime' => 'companion',
            'livemode' => 1]);
        return [(int)$record->cmid, $course, $DB->get_record('vrroom', ['id' => $record->id], '*', MUST_EXIST)];
    }
}
