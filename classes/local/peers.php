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

use vrroomruntime_builtin\local\live\access as builtin_access;
use vrroomruntime_builtin\local\live\room_manager;

/**
 * The people behind a companion room's peer ids, for the person menu, their avatars' looks and reports.
 *
 * Peer ids are pseudonyms (config::peer_id(): a keyed hash of the user and the activity), so the companion service never
 * learns who is who. Moodle works them out again for the people who may view the activity, once per request.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class peers {
    /** @var string The capability of the person menu's teacher actions (mod_vrroom). */
    public const MODERATE = 'mod/vrroom:moderate';

    /** @var array<int, array<string, int>> Peer id => user id, by activity id, for this request. */
    private static array $map = [];

    /**
     * Whether a user may moderate a live room (mod/vrroom:moderate). False on a site whose mod_vrroom does not have
     * the capability yet.
     *
     * @param \context $context The activity's context.
     * @param int $userid The user.
     * @return bool
     */
    public static function may_moderate(\context $context, int $userid): bool {
        return get_capability_info(self::MODERATE) !== null && has_capability(self::MODERATE, $context, $userid);
    }

    /**
     * The activity's person-menu settings the companion enforces: whether moderators may mute each other
     * (vrroom.teachermute, default off) and whether one-to-one talks are allowed (vrroom.onetoone, default on).
     * An older mod_vrroom without the columns gets the defaults.
     *
     * @param \stdClass $vrroom The activity row.
     * @return array{teachermute: bool, onetoone: bool}
     */
    public static function settings(\stdClass $vrroom): array {
        return [
            'teachermute' => !empty($vrroom->teachermute),
            'onetoone' => !isset($vrroom->onetoone) || !empty($vrroom->onetoone),
        ];
    }

    /**
     * The user behind a peer id, among the people who may view the activity (and the site administrators).
     *
     * @param \stdClass $vrroom The activity (id, course).
     * @param string $peerid The peer id.
     * @return int|null
     */
    public static function user_of_peer(\stdClass $vrroom, string $peerid): ?int {
        return self::users_of_peers($vrroom, [$peerid])[$peerid] ?? null;
    }

    /**
     * The users behind peer ids; unknown ones are left out.
     *
     * @param \stdClass $vrroom The activity (id, course).
     * @param string[] $peerids The peer ids.
     * @return array<string, int> Peer id => user id.
     */
    public static function users_of_peers(\stdClass $vrroom, array $peerids): array {
        $vrroomid = (int)$vrroom->id;
        if (!isset(self::$map[$vrroomid])) {
            $cm = get_coursemodule_from_instance('vrroom', $vrroomid, (int)$vrroom->course, false, MUST_EXIST);
            $context = \context_module::instance((int)$cm->id);
            $userids = array_keys(get_users_by_capability($context, 'mod/vrroom:view', 'u.id'));
            $userids = array_merge($userids, array_map('intval', explode(',', (string)get_config('core', 'siteadmins'))));
            $map = [];
            foreach (array_unique(array_filter(array_map('intval', $userids))) as $userid) {
                $map[config::peer_id($userid, $vrroomid)] = $userid;
            }
            self::$map[$vrroomid] = $map;
        }
        return array_intersect_key(self::$map[$vrroomid], array_flip($peerids));
    }

    /**
     * The person menu's details of people in a room, as the viewer may see them.
     *
     * @param \stdClass $vrroom The activity.
     * @param \context_module $context Its context.
     * @param int $viewerid The viewer.
     * @param string[] $peerids The people.
     * @return array[] [{peerid, moderate, appearance, picture, assets, blocked, canmessage, messageurl}], for the peer
     *     ids Moodle knows.
     */
    public static function details(\stdClass $vrroom, \context_module $context, int $viewerid, array $peerids): array {
        $users = self::in_reach($vrroom, $context, $viewerid, self::users_of_peers($vrroom, $peerids));
        $messaging = room_manager::messaging($viewerid, array_values($users));
        // How they look, from the avatar_appearance listeners (local_vravatar), as on the mesh's roster.
        $rows = [];
        foreach ($users as $peerid => $userid) {
            $rows[] = (object)['peerid' => $peerid, 'userid' => $userid];
        }
        $looks = room_manager::appearances($rows, $context);
        $details = [];
        foreach ($users as $peerid => $userid) {
            $look = $looks[$peerid] ?? [];
            $details[] = [
                'peerid' => $peerid,
                'moderate' => self::may_moderate($context, $userid),
                'appearance' => $look['appearance'] ?? '',
                'picture' => $look['picture'] ?? '',
                'assets' => $look['assets'] ?? '',
            ] + $messaging[$userid];
        }
        return $details;
    }

    /**
     * The people who can be in a room the viewer may join, so that nobody learns about a person of another group.
     * Without groups: everyone. With groups: members of the groups whose rooms the viewer may join (builtin's
     * allowed_groups(), all groups for accessallgroups), and those who may join every group's room (accessallgroups),
     * such as a teacher who is in no group. Which room of the group a person is in, Moodle does not know: only the
     * companion service does, and it never tells who anyone is.
     *
     * @param \stdClass $vrroom The activity.
     * @param \context_module $context Its context.
     * @param int $viewerid The viewer.
     * @param array $users Peer id => user id.
     * @return array<string, int> The same, without the people out of the viewer's reach.
     */
    private static function in_reach(\stdClass $vrroom, \context_module $context, int $viewerid, array $users): array {
        $cm = get_fast_modinfo((int)$vrroom->course, $viewerid)->get_cm((int)$context->instanceid);
        if (!$users || groups_get_activity_groupmode($cm) == NOGROUPS) {
            return $users;
        }
        $groupids = array_keys(builtin_access::allowed_groups($cm, $context, $viewerid));
        $members = [];
        foreach ($groupids as $groupid) {
            $members += array_flip(array_map('intval', array_keys(groups_get_members($groupid, 'u.id'))));
        }
        return array_filter($users, fn(int $userid) => isset($members[$userid])
            || has_capability('moodle/site:accessallgroups', $context, $userid));
    }

    /**
     * Forget the peer ids worked out in this request (tests; a new enrolment within a request).
     */
    public static function reset(): void {
        self::$map = [];
    }
}
