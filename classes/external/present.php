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
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use mod_vrroom\local\attempt\attempt_manager;
use vrroomruntime_builtin\local\live\access as builtin_access;
use vrroomruntime_companion\local\access;
use vrroomruntime_companion\local\config;

/**
 * Record a student's presence in a companion live room from a receipt the companion server signed.
 *
 * Moodle never sees the companion's connections, so the companion vouches for them (feature present1): every 30 s it
 * gives each connected student's browser a receipt, an HS256 JWT signed with the shared secret, saying that this peer
 * is in this room now. The browser passes it here. Presence never rests on the browser's say-so: the receipt must be
 * signed with the secret, meant for Moodle ('vrroom-moodle', purpose 'present'), short-lived and current; it must name
 * the caller's own peer id in this activity and a room of this activity the caller may join now (the join service's
 * checks); and the attempt must be the caller's own, in this activity and in progress. Only then is presence recorded
 * in the attempt (\mod_vrroom\local\live\presence), at the receipt's time and once per receipt.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class present extends external_api {
    /** @var string Audience of a receipt: Moodle (a join token's is 'vrroom-sync', so neither passes for the other). */
    public const AUDIENCE = 'vrroom-moodle';

    /** @var string Purpose claim of a receipt. */
    public const PURPOSE = 'present';

    /** @var int Longest lifetime of a receipt (exp - iat), in seconds. */
    public const MAX_LIFETIME = 120;

    /** @var int Clock leeway, in seconds. */
    public const LEEWAY = 5;

    /** @var int Longest receipt accepted, in characters (one is about 350). */
    public const MAX_RECEIPT = 2048;

    /** @var string Source of the presence rows written here. */
    public const SOURCE = 'companion';

    /** @var int The room number within a group's companion room (the companion has one room per group). */
    public const ROOM = 1;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'The caller\'s attempt in progress'),
            // Raw: a JWT (three base64url parts) that is trusted only after its HS256 signature is verified with the
            // shared secret below; it is never shown or stored, only its hash (the statement id).
            'receipt' => new external_value(PARAM_RAW, 'Presence receipt signed by the companion service'),
        ]);
    }

    /**
     * Check the receipt and record the caller's presence.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid The caller's attempt.
     * @param string $receipt The companion's receipt.
     * @return array{recorded: bool}
     * @throws \moodle_exception errorlivedisabled, errorpresencereceipt, errorpresencepeer, errorpresenceattempt or
     *     errorpresenceroom
     */
    public static function execute(int $cmid, int $attemptid, string $receipt): array {
        global $DB, $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'attemptid' => $attemptid, 'receipt' => $receipt]
        );

        [$cm, $context, $vrroom] = builtin_access::load_by_cmid((int)$params['cmid']);
        // The web service form of a course module login check (external_api::validate_context()).
        self::validate_context($context);
        require_capability('mod/vrroom:view', $context);
        if (!access::is_available($vrroom)) {
            throw new \moodle_exception('errorlivedisabled', config::COMPONENT);
        }
        $userid = (int)$USER->id;
        $vrroomid = (int)$vrroom->id;

        // The companion's signature, audience, purpose and times.
        $claims = self::decode((string)$params['receipt']);

        // The caller's own receipt: peer ids are keyed hashes of the user and the activity, so another person's
        // receipt, or one of another activity (in this or another course), names another peer.
        if (!hash_equals(config::peer_id($userid, $vrroomid), $claims->sub)) {
            throw new \moodle_exception('errorpresencepeer', config::COMPONENT);
        }

        // The caller's own attempt, in this activity, in progress.
        $attempt = $DB->get_record('vrroom_attempts', ['id' => (int)$params['attemptid'], 'vrroomid' => $vrroomid,
            'userid' => $userid]);
        if (
            !$attempt || $attempt->state !== attempt_manager::STATE_INPROGRESS
            || attempt_manager::is_overdue($attempt)
        ) {
            throw new \moodle_exception('errorpresenceattempt', config::COMPONENT);
        }

        // A room of this activity that the caller may join now, with the join service's own checks.
        $groupid = self::room_group($cm, $context, $vrroomid, $userid, $claims->room);
        if ($groupid === null) {
            throw new \moodle_exception('errorpresenceroom', config::COMPONENT);
        }
        try {
            $joined = access::check_join($cm, $context, $vrroom, (int)$attempt->id, $userid, $groupid);
        } catch (\moodle_exception $e) {
            throw new \moodle_exception('errorpresenceroom', config::COMPONENT);
        }
        if ($joined['kind'] !== builtin_access::KIND_ATTEMPT || (int)$joined['groupid'] !== $groupid) {
            throw new \moodle_exception('errorpresenceroom', config::COMPONENT);
        }

        // An older mod_vrroom has no presence record: nothing to write.
        if (!class_exists('\mod_vrroom\local\live\presence')) {
            return ['recorded' => false];
        }
        $recorded = \mod_vrroom\local\live\presence::record(
            $attempt,
            \mod_vrroom\local\live\presence::room_key($groupid, self::ROOM),
            (int)$claims->iat,
            self::SOURCE,
            self::statement_id((string)$params['receipt'])
        );
        return ['recorded' => (bool)$recorded];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'recorded' => new external_value(PARAM_BOOL, 'Whether presence was recorded (false: this receipt was taken before)'),
        ]);
    }

    /**
     * Verify a receipt and return its claims.
     *
     * @param string $receipt The receipt.
     * @return \stdClass Claims with string sub and room and int iat.
     * @throws \moodle_exception errorpresencereceipt
     */
    public static function decode(string $receipt): \stdClass {
        $secret = config::secret();
        if ($secret === '' || $receipt === '' || strlen($receipt) > self::MAX_RECEIPT) {
            throw new \moodle_exception('errorpresencereceipt', config::COMPONENT);
        }
        // The leeway of php-jwt is a static of the library: set it for this call only.
        $leeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY;
        try {
            // Checks the HS256 signature, and exp, nbf and iat against now with the leeway.
            $claims = JWT::decode($receipt, new Key($secret, 'HS256'));
        } catch (\Exception $e) {
            throw new \moodle_exception('errorpresencereceipt', config::COMPONENT);
        } finally {
            JWT::$leeway = $leeway;
        }
        $now = time();
        $iat = $claims->iat ?? null;
        $exp = $claims->exp ?? null;
        $ok = ($claims->aud ?? null) === self::AUDIENCE
            && ($claims->vrroom ?? null) === self::PURPOSE
            && ($claims->v ?? null) === 1
            && is_int($iat) && is_int($exp)
            && $exp > $iat && $exp - $iat <= self::MAX_LIFETIME
            && $iat <= $now + self::LEEWAY && $exp >= $now - self::LEEWAY
            && is_string($claims->sub ?? null) && preg_match('/^[0-9a-f]{32}$/', $claims->sub)
            && is_string($claims->room ?? null) && preg_match('/^r[0-9a-f]{32}$/', $claims->room)
            // The companion names the site that issued the peer's join token; when it does, it must be this one.
            && (!isset($claims->iss) || $claims->iss === config::issuer());
        if (!$ok) {
            throw new \moodle_exception('errorpresencereceipt', config::COMPONENT);
        }
        return $claims;
    }

    /**
     * The group whose companion room a room id names, among the rooms of this activity the user may join.
     *
     * @param \cm_info $cm Course module.
     * @param \context_module $context Module context.
     * @param int $vrroomid The activity.
     * @param int $userid The user.
     * @param string $roomid The room id of the receipt.
     * @return int|null The group id (0 without groups), or null when it is none of them.
     */
    private static function room_group(\cm_info $cm, \context_module $context, int $vrroomid, int $userid, string $roomid): ?int {
        if (groups_get_activity_groupmode($cm) == NOGROUPS) {
            $candidates = [0];
        } else {
            $candidates = array_keys(builtin_access::allowed_groups($cm, $context, $userid));
        }
        foreach ($candidates as $groupid) {
            if (hash_equals(config::room_id($vrroomid, (int)$groupid), $roomid)) {
                return (int)$groupid;
            }
        }
        return null;
    }

    /**
     * The statement id of the presence row of a receipt: uuid-shaped, from a SHA-1 of what the receipt says (its header
     * and payload, not its signature, which can be written in more than one way), so that one receipt is taken once
     * (vrroom_events.statementid is unique).
     *
     * @param string $receipt The receipt.
     * @return string Lowercase uuid (version 5 layout).
     */
    public static function statement_id(string $receipt): string {
        $signed = substr($receipt, 0, (int)strrpos($receipt, '.'));
        $hash = sha1('vrroomruntime_companion/present|' . $signed);
        $hash[12] = '5';
        $hash[16] = dechex((hexdec($hash[16]) & 0x3) | 0x8);
        return substr($hash, 0, 8) . '-' . substr($hash, 8, 4) . '-' . substr($hash, 12, 4) . '-'
            . substr($hash, 16, 4) . '-' . substr($hash, 20, 12);
    }
}
