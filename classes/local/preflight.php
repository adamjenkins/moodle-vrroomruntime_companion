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
 * The pre-flight check teachers see on the activity settings page and the room's page: "Live rooms
 * will work" or "Live rooms will not work, because …", with what to do.
 *
 * It runs the admin connection test (connection_tester) with short timeouts and keeps a summary for
 * a minute in an ad-hoc application cache, so a busy page does not probe the companion on every
 * view. The summary holds problem kinds, not text, so each reader gets their own language. A change
 * of settings changes the cache key.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preflight {
    /** @var string Everything works. */
    public const OK = 'ok';

    /** @var string Live rooms work, with something missing (voice, room size). */
    public const WARNING = 'warning';

    /** @var string Live rooms will not work: students get a room of their own. */
    public const FAIL = 'fail';

    /** @var int Seconds a probe result is kept. */
    public const TTL = 60;

    /** @var int Seconds a probe result may be old to tell students that this site reached the companion. */
    public const REACH_AGE = 900;

    /** @var int Seconds per request of the probe (the admin test page waits longer). */
    public const TIMEOUT = 3;

    /** @var string[] Problem kinds that mean "this site cannot reach the companion". */
    private const UNREACHABLE = ['dns', 'refused', 'timeout', 'network', 'tls', 'redirect', 'notfound', 'proxydown', 'http'];

    /** @var string[] Problem kinds with their own reason; the rest of a kind's reason is its own key. */
    private const REASONS = [
        'notconfigured' => 'notconfigured',
        'mixedcontent' => 'mixedcontent',
        'invalid' => 'invalid',
        'protocol' => 'outdated',
        'unauthorised' => 'secret',
        'badmac' => 'secret',
        'forbidden' => 'origin',
        'originrefused' => 'origin',
        'clock' => 'clock',
    ];

    /** @var string[] What the companion may say about its voice server that means voice is down. */
    private const VOICE_DOWN = ['incomplete', 'unauthorised', 'unreachable'];

    /**
     * The check, ready for mod_vrroom's live_preflight hook.
     *
     * @param \stdClass|null $vrroom The activity, or null on the "add" form.
     * @param \context $context The module context, or the course context on the "add" form.
     * @param connection_tester|null $tester The tester (a real one with short timeouts when null).
     * @return array{status: string, headline: string, detail: string, fix: string[], link: ?array}
     */
    public static function check(?\stdClass $vrroom, \context $context, ?connection_tester $tester = null): array {
        $summary = self::summary($tester);
        $admin = has_capability('moodle/site:config', \context_system::instance());
        $link = $admin ? [
            'url' => (new \moodle_url('/mod/vrroom/runtime/companion/testconnection.php'))->out(false),
            'text' => get_string('preflight_testlink', config::COMPONENT),
        ] : null;
        $component = config::COMPONENT;

        if ($summary['kind'] !== '') {
            $reason = self::reason($summary['kind']);
            $fix = $admin ? connection_tester::fix_steps($summary['kind'], $summary['a'])
                : [get_string('preflight_fixteacher', $component), get_string('preflight_fixbuiltin', $component)];
            return [
                'status' => self::FAIL,
                'headline' => get_string('preflight_fail', $component, get_string('preflight_' . $reason, $component)),
                'detail' => get_string('preflight_solo', $component),
                'fix' => $fix,
                'link' => $link,
            ];
        }

        // Refused connections in the last hour, when the companion reports them (vrroom-sync 0.2.2; an older one says
        // nothing here, and the administrators' test page says it is not reported).
        $refused = empty($summary['answered']) || empty($summary['refused']) ? null
            : connection_tester::refused_summary($summary['refused'], $admin);
        $withrefused = function (string $detail) use ($refused): string {
            return $refused === null ? $detail : $detail . ' ' . $refused['text'];
        };

        $peers = $vrroom ? access::max_peers($vrroom) : config::max_users();
        if ($refused !== null && $refused['warn']) {
            return [
                'status' => self::WARNING,
                'headline' => get_string('preflight_warn', $component, get_string('preflight_refused', $component)),
                'detail' => get_string(
                    'preflight_refuseddetail',
                    $component,
                    (object)['line' => $refused['text'], 'scope' => get_string('refused_scope', $component)]
                ),
                'fix' => $admin ? $refused['fix'] : [get_string('preflight_fixteacher', $component)],
                'link' => $link,
            ];
        }
        if ($summary['peers'] !== null && $summary['peers'] < $peers) {
            $a = (object)['server' => $summary['peers'], 'activity' => $peers];
            return [
                'status' => self::WARNING,
                'headline' => get_string('preflight_warn', $component, get_string('preflight_limit', $component, $a)),
                'detail' => $withrefused(get_string('preflight_limitdetail', $component, $summary['peers'])),
                'fix' => $admin ? [get_string('preflight_fixlimit', $component)] : [get_string('preflight_fixteacher', $component)],
                'link' => $link,
            ];
        }
        if ($summary['voice'] !== '') {
            return [
                'status' => self::WARNING,
                'headline' => get_string('preflight_warn', $component, get_string('preflight_novoice', $component)),
                'detail' => $withrefused(get_string('preflight_novoicedetail', $component, $peers)),
                'fix' => $admin ? connection_tester::fix_steps($summary['voice'])
                    : [get_string('preflight_fixteacher', $component)],
                'link' => $link,
            ];
        }
        $detail = config::voice_configured() ? 'preflight_okvoice' : 'preflight_oknovoice';
        return [
            'status' => self::OK,
            'headline' => get_string('preflight_ok', $component),
            'detail' => $withrefused(get_string($detail, $component, $peers)),
            'fix' => [],
            'link' => null,
        ];
    }

    /**
     * The reason string (preflight_<reason>) of a problem kind.
     *
     * @param string $kind The kind of problem (see connection_tester).
     * @return string
     */
    public static function reason(string $kind): string {
        if (in_array($kind, self::UNREACHABLE, true)) {
            return 'unreachable';
        }
        return self::REASONS[$kind] ?? 'error';
    }

    /**
     * What the probe found, from the cache when it is fresh.
     *
     * @param connection_tester|null $tester The tester, or null for a real one.
     * @return array{kind: string, a: mixed, voice: string, peers: ?int, answered: bool, refused: ?array}
     */
    public static function summary(?connection_tester $tester = null): array {
        if (!config::is_configured()) {
            // No network call needed to know this, and nothing to cache.
            return ['kind' => 'notconfigured', 'a' => null, 'voice' => '', 'peers' => null, 'answered' => false,
                'refused' => null];
        }
        $cached = self::cached(self::TTL);
        if ($cached !== null) {
            return $cached;
        }
        $tester = $tester ?? new connection_tester(null, self::TIMEOUT);
        $summary = self::summarise($tester->run(), $tester->service_info());
        self::cache()->set(self::cache_key(), ['time' => time(), 'summary' => $summary]);
        return $summary;
    }

    /**
     * Whether this site reached the companion at its last check, for the students' launch block: the
     * browser then knows whether a companion it cannot reach is down or blocked on its own network.
     * Reads the cache only, never probes (student pages must not wait).
     *
     * @return string 'ok' (reached, at most REACH_AGE ago), 'fail' (not reached), or '' (not known).
     */
    public static function reach(): string {
        if (!config::is_configured()) {
            return '';
        }
        $cached = self::cached(self::REACH_AGE);
        if ($cached === null) {
            return '';
        }
        if ($cached['kind'] === '') {
            return 'ok';
        }
        return in_array($cached['kind'], self::UNREACHABLE, true) ? 'fail' : '';
    }

    /**
     * The cached summary of the current settings, when it is at most $maxage seconds old.
     *
     * @param int $maxage Seconds.
     * @return array|null
     */
    private static function cached(int $maxage): ?array {
        $cached = self::cache()->get(self::cache_key());
        if (is_array($cached) && ($cached['time'] ?? 0) > time() - $maxage) {
            return $cached['summary'];
        }
        return null;
    }

    /**
     * The ad-hoc application cache of the summaries.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make_from_params(\cache_store::MODE_APPLICATION, config::COMPONENT, 'preflight');
    }

    /**
     * The cache key: changes with any setting the check depends on.
     *
     * @return string
     */
    private static function cache_key(): string {
        return sha1(implode("\n", [config::base_url(), config::secret(), config::livekit_url(), config::livekit_key(),
            config::livekit_secret(), config::issuer()]));
    }

    /**
     * Sum up a connection test: the first failure of the live room itself, then voice and room size.
     *
     * @param array $results From connection_tester::run().
     * @param array $service From connection_tester::service_info().
     * @return array{kind: string, a: mixed, voice: string, peers: ?int, answered: bool, refused: ?array}
     */
    public static function summarise(array $results, array $service): array {
        // Refused connections only when the challenge was answered (service has its features): null = not reported.
        $summary = ['kind' => '', 'a' => null, 'voice' => '', 'peers' => $service['peers'] ?? null,
            'answered' => array_key_exists('features', $service), 'refused' => $service['refused'] ?? null];
        foreach ($results as $result) {
            if ($result['status'] !== connection_tester::STATUS_FAIL) {
                continue;
            }
            if (in_array($result['check'], ['settings', 'health', 'challenge'], true)) {
                $summary['kind'] = $result['kind'];
                $values = ['forbidden' => config::issuer(), 'originrefused' => connection_tester::origin(config::issuer())];
                $summary['a'] = $values[$result['kind']] ?? null;
                return $summary;
            }
            if ($summary['voice'] === '') {
                $summary['voice'] = $result['kind'];
            }
        }
        $livekit = $service['livekit'] ?? '';
        if ($summary['voice'] === '' && config::voice_configured() && in_array($livekit, self::VOICE_DOWN, true)) {
            // This site reaches the voice server, but the companion says its own link to it is down.
            $summary['voice'] = 'voicedown';
        }
        return $summary;
    }
}
