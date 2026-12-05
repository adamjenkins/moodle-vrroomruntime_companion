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
use vrroomruntime_builtin\local\live\access as builtin_access;
use vrroomruntime_companion\local\access;
use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\token_service;
use vrroomruntime_companion\local\voicecheck as limiter;

/**
 * A LiveKit test token for the students' voice check: can voice reach this browser?
 *
 * The browser connects with it to a throwaway room of one (no microphone, nothing received) and says so when it cannot.
 * One per Moodle session, and at most voicecheck::LIMIT an hour per user.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class voicecheck extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * A test token, or why there is none.
     *
     * @param int $cmid The VR room activity.
     * @return array {status: ok|none|done|ratelimited, url, token}
     */
    public static function execute(int $cmid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, $context, $vrroom] = builtin_access::load_by_cmid((int)$params['cmid']);
        self::validate_context($context);
        require_capability('mod/vrroom:view', $context);

        $none = ['status' => 'none', 'url' => '', 'token' => ''];
        if (!access::is_available($vrroom) || !config::voice_configured()) {
            return $none;
        }
        $status = limiter::claim((int)$USER->id);
        if ($status !== limiter::GRANTED) {
            return ['status' => $status, 'url' => '', 'token' => ''];
        }
        return ['status' => 'ok', 'url' => config::livekit_url(), 'token' => token_service::livekit_test_token()['token']];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'ok, none (no voice here), done (this session checked) or ratelimited'),
            // Raw, as in join: the LiveKit wss:// address from the settings (PARAM_URL refuses ws(s)://) and a signed JWT.
            'url' => new external_value(PARAM_RAW, 'LiveKit address, empty unless ok'),
            'token' => new external_value(PARAM_RAW, 'LiveKit test token for a throwaway room of one, empty unless ok'),
        ]);
    }
}
