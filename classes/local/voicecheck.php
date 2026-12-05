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
 * The students' voice check: may this user have a LiveKit test token now?
 *
 * Each test token makes the voice server open a throwaway room, so a user gets one per Moodle session, and at most
 * LIMIT in WINDOW seconds across sessions (a new login does not reset that).
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class voicecheck {
    /** @var int Test tokens a user may have in WINDOW. */
    public const LIMIT = 3;

    /** @var int The window of the limit, in seconds. */
    public const WINDOW = 3600;

    /** @var string Granted: a token was issued. */
    public const GRANTED = 'ok';

    /** @var string This Moodle session had its check already. */
    public const DONE = 'done';

    /** @var string Too many checks lately. */
    public const LIMITED = 'ratelimited';

    /** @var string The session flag. */
    private const SESSION_FLAG = 'vrroomruntime_companion_voicecheck';

    /**
     * Ask for a test token for a user: one per session, LIMIT per WINDOW. Records the grant.
     *
     * @param int $userid The user.
     * @param int|null $now Current time.
     * @return string GRANTED, DONE or LIMITED.
     */
    public static function claim(int $userid, ?int $now = null): string {
        global $SESSION;
        $now = $now ?? time();
        if (!empty($SESSION->{self::SESSION_FLAG})) {
            return self::DONE;
        }
        $cache = self::cache();
        $key = 'u' . $userid;
        $times = array_values(array_filter(
            (array)($cache->get($key) ?: []),
            fn($t) => is_int($t) && $t > $now - self::WINDOW
        ));
        if (count($times) >= self::LIMIT) {
            return self::LIMITED;
        }
        $times[] = $now;
        $cache->set($key, $times);
        $SESSION->{self::SESSION_FLAG} = $now;
        return self::GRANTED;
    }

    /**
     * The cache of grants per user (application-wide, so every session of a user counts).
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_APPLICATION, config::COMPONENT, 'voicecheck');
    }
}
