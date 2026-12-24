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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use vrroomruntime_builtin\local\live\access as builtin_access;
use vrroomruntime_companion\local\access;
use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\peers as people;

/**
 * The details of people in a companion live room, for the caller: how they look, and the person menu's.
 *
 * The companion service relays one roster to everyone and knows only pseudonymous peer ids, so what depends on the
 * viewer (whom they blocked, whom they can message and where) comes from Moodle to the viewer's own browser.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class peers extends external_api {
    /** @var int Most peer ids in one call. */
    public const MAX = 200;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'peerids' => new external_multiple_structure(new external_value(PARAM_ALPHANUM, 'Peer id (32 hex)')),
        ]);
    }

    /**
     * The details, for the peer ids Moodle knows in this activity.
     *
     * @param int $cmid The activity.
     * @param string[] $peerids The people.
     * @return array[]
     * @throws \moodle_exception errorlivedisabled when the activity has no companion live rooms
     */
    public static function execute(int $cmid, array $peerids): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'peerids' => $peerids]);
        [, $context, $vrroom] = builtin_access::load_by_cmid((int)$params['cmid']);
        self::validate_context($context);
        require_capability('mod/vrroom:view', $context);
        if (!access::is_available($vrroom)) {
            throw new \moodle_exception('errorlivedisabled', config::COMPONENT);
        }
        $ids = array_values(array_unique(array_filter($params['peerids'], fn($id) => preg_match('/^[0-9a-f]{32}$/', $id))));
        if (count($ids) > self::MAX) {
            throw new \invalid_parameter_exception('At most ' . self::MAX . ' peer ids.');
        }
        return people::details($vrroom, $context, (int)$USER->id, $ids);
    }

    /**
     * Return structure.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'peerid' => new external_value(PARAM_ALPHANUM, 'Peer id'),
            'moderate' => new external_value(PARAM_BOOL, 'Whether the person may moderate the room (mod/vrroom:moderate)'),
            // The look is JSON made on the server by room_manager::appearances() (the browser parses it), as in
            // vrroomruntime_builtin_live_join: PARAM_RAW for the two JSON strings.
            'appearance' => new external_value(PARAM_RAW, 'JSON of the avatar appearance document (vrroom-avatar/1), '
                . 'empty for today\'s look'),
            'picture' => new external_value(PARAM_URL, 'Profile picture URL for the avatar badge, empty for none'),
            'assets' => new external_value(PARAM_RAW, 'JSON object of the costume model URLs by name (outfit, hat), '
                . 'empty for none'),
            'blocked' => new external_value(PARAM_BOOL, 'Whether the caller blocked this person in Moodle messaging'),
            'canmessage' => new external_value(PARAM_BOOL, 'Whether the person accepts the caller\'s messages'),
            'messageurl' => new external_value(PARAM_URL, 'The person\'s conversation in Moodle messaging, empty when the '
                . 'caller cannot message them'),
        ]));
    }
}
