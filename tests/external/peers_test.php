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
use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\peers as people;

/**
 * Tests of the person menu's details service and the peer id mapping.
 *
 * @package    vrroomruntime_companion
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(peers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(people::class)]
final class peers_test extends \advanced_testcase {
    /**
     * Configure the companion service; forget earlier mappings.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('url', 'https://companion.example.org', 'vrroomruntime_companion');
        set_config('secret', 'companion-shared-secret-0123456789abcdef', 'vrroomruntime_companion');
        people::reset();
    }

    /**
     * A peer id maps back to the person when they may view the activity; anyone else's, or a made-up one, to nothing.
     */
    public function test_user_of_peer(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_user();
        $admin = get_admin();

        $this->assertSame((int)$student->id, people::user_of_peer($vrroom, config::peer_id((int)$student->id, (int)$vrroom->id)));
        $this->assertSame((int)$admin->id, people::user_of_peer($vrroom, config::peer_id((int)$admin->id, (int)$vrroom->id)));
        $this->assertNull(people::user_of_peer($vrroom, config::peer_id((int)$outsider->id, (int)$vrroom->id)));
        $this->assertNull(people::user_of_peer($vrroom, str_repeat('0', 32)));
        // Another activity's peer id of the same person is not theirs here.
        [, , $other] = $this->create_activity($course);
        $this->assertNull(people::user_of_peer($vrroom, config::peer_id((int)$student->id, (int)$other->id)));

        // Through the run mode, as mod_vrroom's report asks.
        $runtime = new \vrroomruntime_companion\runtime();
        $this->assertSame((int)$student->id, $runtime->user_of_peer($vrroom, config::peer_id((int)$student->id, (int)$vrroom->id)));
    }

    /**
     * The details are the viewer's: moderate from the capability, blocked by the viewer, can message (not when they
     * blocked the viewer), with the conversation's address only then.
     */
    public function test_details(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        $viewer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $blockedbyviewer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $blockedviewer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        \core_message\api::block_user((int)$viewer->id, (int)$blockedbyviewer->id);
        \core_message\api::block_user((int)$blockedviewer->id, (int)$viewer->id);
        $outsider = $this->getDataGenerator()->create_user();

        $peer = fn(\stdClass $user) => config::peer_id((int)$user->id, (int)$vrroom->id);
        $this->setUser($viewer);
        $result = external_api::clean_returnvalue(peers::execute_returns(), peers::execute($cmid, [
            $peer($teacher), $peer($blockedbyviewer), $peer($blockedviewer), $peer($outsider), 'notapeerid', $peer($teacher),
        ]));
        $byid = array_column($result, null, 'peerid');
        $this->assertSame([$peer($teacher), $peer($blockedbyviewer), $peer($blockedviewer)], array_keys($byid));

        $this->assertTrue($byid[$peer($teacher)]['moderate']);
        $this->assertFalse($byid[$peer($teacher)]['blocked']);
        $this->assertTrue($byid[$peer($teacher)]['canmessage']);
        $this->assertSame(
            (new \moodle_url('/message/index.php', ['id' => $teacher->id]))->out(false),
            $byid[$peer($teacher)]['messageurl']
        );

        $this->assertFalse($byid[$peer($blockedbyviewer)]['moderate']);
        $this->assertTrue($byid[$peer($blockedbyviewer)]['blocked']);

        $this->assertFalse($byid[$peer($blockedviewer)]['blocked']);
        $this->assertFalse($byid[$peer($blockedviewer)]['canmessage']);
        $this->assertSame('', $byid[$peer($blockedviewer)]['messageurl']);
    }

    /**
     * How each person looks (mod_vrroom's avatar_appearance listeners, such as local_vravatar) comes with the details,
     * as on the mesh's roster, so the browser dresses their avatars; nobody the listeners leave out, and no listener,
     * means '' (today's look). Without it every companion avatar was a plain mannequin.
     */
    public function test_details_look(): void {
        \mod_vrroom\tests\hook\avatar_appearance_callbacks::install();
        [$cmid, $course, $vrroom] = $this->create_activity();
        $viewer = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $dressed = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $plain = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $peer = fn(\stdClass $user) => config::peer_id((int)$user->id, (int)$vrroom->id);
        $doc = ['schema' => 'vrroom-avatar/1', 'body' => 'broad', 'color' => 'red', 'picture' => true];
        $picture = 'https://example.org/pluginfile.php/1/user/icon/boost/f1';
        $outfit = 'https://example.org/local/vravatar/costumes/robot-screen.glb';
        \mod_vrroom\tests\hook\avatar_appearance_callbacks::$callback =
            function (\mod_vrroom\hook\avatar_appearance $hook) use ($peer, $dressed, $doc, $picture, $outfit): void {
                $hook->set_appearance($peer($dressed), $doc, $picture, ['outfit' => $outfit]);
            };

        $this->setUser($viewer);
        $byid = array_column(external_api::clean_returnvalue(
            peers::execute_returns(),
            peers::execute($cmid, [$peer($dressed), $peer($plain)])
        ), null, 'peerid');
        $this->assertSame($doc, json_decode($byid[$peer($dressed)]['appearance'], true));
        $this->assertSame($picture, $byid[$peer($dressed)]['picture']);
        $this->assertSame(['outfit' => $outfit], json_decode($byid[$peer($dressed)]['assets'], true));
        $this->assertSame(['', '', ''], [$byid[$peer($plain)]['appearance'], $byid[$peer($plain)]['picture'],
            $byid[$peer($plain)]['assets']]);

        // Without listeners every look is today's.
        \mod_vrroom\tests\hook\avatar_appearance_callbacks::install(false);
        $entry = external_api::clean_returnvalue(peers::execute_returns(), peers::execute($cmid, [$peer($dressed)]))[0];
        $this->assertSame(['', '', ''], [$entry['appearance'], $entry['picture'], $entry['assets']]);
    }

    /**
     * With groups, a viewer gets details only of people who can be in a room the viewer may join: members of the
     * viewer's own groups (builtin's allowed_groups()) and people who may enter every group's room (accessallgroups);
     * nobody from another group, and nobody of another activity.
     */
    public function test_details_scope(): void {
        global $DB;
        [$cmid, $course, $vrroom] = $this->create_activity();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cmid]);
        rebuild_course_cache((int)$course->id, true);
        $generator = $this->getDataGenerator();
        $g1 = $generator->create_group(['courseid' => $course->id]);
        $g2 = $generator->create_group(['courseid' => $course->id]);
        $viewer = $generator->create_and_enrol($course, 'student');
        $mate = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->create_group_member(['groupid' => $g1->id, 'userid' => $viewer->id]);
        $generator->create_group_member(['groupid' => $g1->id, 'userid' => $mate->id]);
        $generator->create_group_member(['groupid' => $g2->id, 'userid' => $other->id]);
        [, , $elsewhere] = $this->create_activity($course);

        $peer = fn(\stdClass $user, \stdClass $room) => config::peer_id((int)$user->id, (int)$room->id);
        $this->setUser($viewer);
        $result = external_api::clean_returnvalue(peers::execute_returns(), peers::execute($cmid, [
            $peer($mate, $vrroom), $peer($other, $vrroom), $peer($teacher, $vrroom), $peer($mate, $elsewhere),
        ]));
        $this->assertEqualsCanonicalizing([$peer($mate, $vrroom), $peer($teacher, $vrroom)], array_column($result, 'peerid'));

        // A teacher who may enter every group's room gets everyone.
        $this->setUser($teacher);
        $result = peers::execute($cmid, [$peer($mate, $vrroom), $peer($other, $vrroom)]);
        $this->assertEqualsCanonicalizing([$peer($mate, $vrroom), $peer($other, $vrroom)], array_column($result, 'peerid'));
    }

    /**
     * Someone who cannot view the activity gets an exception; too many peer ids are refused.
     */
    public function test_access_and_limit(): void {
        [$cmid, $course, $vrroom] = $this->create_activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $many = array_map(fn($i) => md5((string)$i), range(1, peers::MAX + 1));
        try {
            peers::execute($cmid, $many);
            $this->fail('Too many peer ids were taken.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString((string)peers::MAX, $e->getMessage());
        }
        $this->assertSame([], peers::execute($cmid, array_slice($many, 0, peers::MAX)));

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        peers::execute($cmid, [config::peer_id((int)$student->id, (int)$vrroom->id)]);
    }

    /**
     * With live mode off, or the companion not set up, nothing is answered, as in the join service.
     */
    public function test_live_off_refused(): void {
        global $DB;
        [$cmid, $course, $vrroom] = $this->create_activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $ids = [config::peer_id((int)$student->id, (int)$vrroom->id)];
        $refused = function () use ($cmid, $ids): string {
            try {
                peers::execute($cmid, $ids);
                return '';
            } catch (\moodle_exception $e) {
                return $e->errorcode;
            }
        };
        $this->assertSame('', $refused());
        $DB->set_field('vrroom', 'livemode', 0, ['id' => $vrroom->id]);
        $this->assertSame('errorlivedisabled', $refused());
        $DB->set_field('vrroom', 'livemode', 1, ['id' => $vrroom->id]);
        set_config('url', '', config::COMPONENT);
        $this->assertSame('errorlivedisabled', $refused());
    }

    /**
     * Create an activity of this run mode with live mode on.
     *
     * @param \stdClass|null $course The course, or null for a new one.
     * @return array [cmid, course, vrroom row]
     */
    private function create_activity(?\stdClass $course = null): array {
        global $DB;
        $course = $course ?? $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_module('vrroom', ['course' => $course->id, 'runtime' => 'companion',
            'livemode' => 1]);
        return [(int)$record->cmid, $course, $DB->get_record('vrroom', ['id' => $record->id], '*', MUST_EXIST)];
    }
}
