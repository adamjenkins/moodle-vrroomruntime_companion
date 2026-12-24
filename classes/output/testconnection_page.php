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

namespace vrroomruntime_companion\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\connection_tester;
use vrroomruntime_companion\local\token_service;

/**
 * The connection test page: the addresses in use, the results of a run, and the browser checks.
 *
 * Every value is plain text, escaped by the template. The secrets are never part of it.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testconnection_page implements named_templatable, renderable {
    /** @var string Id of the region of the browser's connection check. */
    public const BROWSER_ID = 'vrroom-companion-browsertest';

    /** @var string Id of the region of the browser's voice check. */
    public const VOICE_ID = 'vrroom-companion-voicetest';

    /** @var array Each status: its string and its badge. Dark text on grey: white is below the contrast WCAG AA asks for. */
    private const STATUSES = [
        connection_tester::STATUS_OK => ['testok', 'bg-success'],
        connection_tester::STATUS_FAIL => ['testfail', 'bg-danger'],
        connection_tester::STATUS_SKIP => ['testskipped', 'bg-secondary text-dark'],
    ];

    /**
     * Constructor.
     *
     * @param array|null $results The results of connection_tester::run(), or null before a run.
     * @param array $service What the companion said about itself: connection_tester::service_info().
     */
    public function __construct(
        /** @var array|null The results, or null before a run. */
        private readonly ?array $results = null,
        /** @var array What the companion said about itself. */
        private readonly array $service = [],
    ) {
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'vrroomruntime_companion/testconnection';
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $component = config::COMPONENT;
        $unreadable = array_map(
            fn(string $name): string => get_string($name, $component) . ': ' . get_string('errorsecretunreadable', $component),
            config::unreadable_secrets()
        );
        return [
            'settingsurl' => (new \moodle_url('/admin/settings.php', ['section' => 'vrroomruntimesettingcompanion']))->out(false),
            'installurl' => config::INSTALL_URL,
            'actionurl' => (new \moodle_url('/mod/vrroom/runtime/companion/testconnection.php'))->out(false),
            'sesskey' => sesskey(),
            'companionurl' => config::base_url(),
            'livekiturl' => config::livekit_url(),
            'unreadable' => array_values($unreadable),
            'run' => $this->results === null ? false : $this->run_data(),
            'browser' => $this->browser_data(),
        ];
    }

    /**
     * The results of a run.
     *
     * @return array
     */
    private function run_data(): array {
        $component = config::COMPONENT;
        $checks = [];
        foreach ($this->results as $result) {
            [$status, $badge] = self::STATUSES[$result['status']];
            $checks[] = [
                'name' => get_string('testcheck_' . $result['check'], $component),
                'status' => get_string($status, $component),
                'badge' => $badge,
                'detail' => $result['detail'],
                'raw' => $result['raw'] === '' ? '' : get_string('testtechnical', $component, $result['raw']),
                'hasdetail' => $result['detail'] !== '' || $result['raw'] !== '',
                'hasfix' => (bool)$result['fix'],
                'fix' => array_values($result['fix']),
            ];
        }
        // Whether a teacher's mute is enforced in the voice room (the companion needs LiveKit admin credentials for it).
        $voiceadmin = '';
        if (array_key_exists('livekitadmin', $this->service) && config::voice_configured()) {
            $voiceadmin = get_string($this->service['livekitadmin'] ? 'testlivekitadmin_yes' : 'testlivekitadmin_no', $component);
        }
        // Refused connections in the last hour, once the companion has answered the challenge.
        $refused = false;
        if (array_key_exists('features', $this->service)) {
            $summary = connection_tester::refused_summary($this->service['refused'] ?? null);
            $refused = [
                'text' => $summary['text'],
                // Some were refused: they may be another site's.
                'counted' => ($this->service['refused']['total'] ?? 0) > 0,
                'hasfix' => (bool)$summary['fix'],
                'fix' => array_values($summary['fix']),
            ];
        }
        return [
            'verdict' => connection_tester::verdict($this->results),
            'checks' => $checks,
            'voiceadmin' => $voiceadmin,
            'refused' => $refused,
        ];
    }

    /**
     * The checks the administrator's own browser makes, only with an address to connect to.
     *
     * @return array|false
     */
    private function browser_data(): array|false {
        $syncurl = config::sync_url();
        if ($syncurl === '') {
            return false;
        }
        $voice = false;
        if (config::voice_configured()) {
            // A short-lived token for a throwaway room of one.
            $voice = [
                'id' => self::VOICE_ID,
                'livekiturl' => config::livekit_url(),
                'token' => token_service::livekit_test_token()['token'],
            ];
        }
        return ['id' => self::BROWSER_ID, 'syncurl' => $syncurl, 'voice' => $voice];
    }
}
