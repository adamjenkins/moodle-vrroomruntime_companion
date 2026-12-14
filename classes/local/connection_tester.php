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
 * The admin page's server-side connection test.
 *
 * Five checks, in order: the settings are complete; the companion service answers its health
 * address; it proves that it holds the same shared secret by answering a challenge with an HMAC
 * (a stranger's server at that address cannot, and the secret itself is never sent); the LiveKit
 * server answers; and it accepts the API key and secret. A failed check skips the checks that
 * depend on it. Results are plain text and never contain a secret or a token.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class connection_tester {
    /** @var string The check passed. */
    public const STATUS_OK = 'ok';

    /** @var string The check failed. */
    public const STATUS_FAIL = 'fail';

    /** @var string The check was not run. */
    public const STATUS_SKIP = 'skip';

    /** @var int Seconds per request. */
    public const TIMEOUT = 5;

    /** @var int Largest clock difference accepted in the challenge answer, seconds. */
    public const MAX_CLOCK_SKEW = 120;

    /** @var string Service name in the companion's answers. */
    private const SERVICE = 'vrroom-sync';

    /** @var int Protocol version this plugin speaks. */
    private const PROTOCOL = 1;

    /** @var int[] cURL error numbers of a failed TLS handshake or an untrusted certificate. */
    private const CURL_TLS_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    /** @var int cURL: the host name could not be resolved. */
    private const CURL_DNS = 6;

    /** @var int cURL: nothing accepted the connection. */
    private const CURL_REFUSED = 7;

    /** @var int cURL: the request timed out. */
    private const CURL_TIMEOUT = 28;

    /** @var string Pattern of a feature name the companion announces. */
    private const FEATURE_PATTERN = '/^[a-z][a-z0-9]{0,31}$/';

    /** @var int Most feature names read from an answer (vrroom-sync lists 16 today; room for more, was 16). */
    private const MAX_FEATURES = 64;

    /** @var string[] Reasons a companion gives for a refused connection (vrroom-sync diagnostics.js), in display order. */
    public const REFUSAL_REASONS = ['signature', 'issuer', 'origin', 'expired', 'times', 'full', 'busy', 'malformed',
        'protocol', 'shape', 'purpose', 'claims', 'subprotocol', 'removed', 'other'];

    /** @var string[] Reasons that point to a setting of this site or of the companion: the teachers' check warns. */
    public const REFUSAL_WARN = ['signature', 'issuer', 'origin', 'expired', 'times'];

    /** @var string[] Reasons that need no fix: a teacher removed the person from the live room (vrroom-sync, person menu). */
    private const REFUSAL_NOFIX = ['removed'];

    /** @var array<string, string> Fix step (refusedfix_<group>) by reason; the rest are 'foreign'. */
    private const REFUSAL_FIX = ['signature' => 'signature', 'issuer' => 'issuer', 'origin' => 'origin', 'expired' => 'clock',
        'times' => 'clock', 'full' => 'full', 'busy' => 'busy', 'malformed' => 'codec', 'protocol' => 'codec'];

    /** @var int Longest counting window taken, in minutes (a day). */
    private const REFUSED_MAX_MINUTES = 1440;

    /** @var int Largest count taken. */
    private const REFUSED_MAX_COUNT = 1000000000;

    /** @var http_client The HTTP client. */
    private http_client $client;

    /** @var int Seconds per request. */
    private int $timeout;

    /** @var array What the companion said about itself in the challenge answer (see service_info()). */
    private array $service = [];

    /**
     * Constructor.
     *
     * @param http_client|null $client The HTTP client (core curl when null).
     * @param int $timeout Seconds per request.
     */
    public function __construct(?http_client $client = null, int $timeout = self::TIMEOUT) {
        $this->client = $client ?? new curl_http_client();
        $this->timeout = $timeout;
    }

    /**
     * What the companion said about itself in its last challenge answer, cleaned. Every key is
     * optional: older companions send none of them.
     *
     * @return array{features?: string[], origin?: string, peers?: int, livekit?: string}
     */
    public function service_info(): array {
        return $this->service;
    }

    /**
     * Run every check.
     *
     * @param int|null $now Current time.
     * @return array<int, array> in check order: each {check, status, kind (of a failure), detail, fix (steps),
     *     raw (technical text)}
     */
    public function run(?int $now = null): array {
        $now = $now ?? time();
        $results = [];

        $settings = $this->check_settings();
        $results[] = $settings;

        $health = $settings['status'] === self::STATUS_OK ? $this->check_health() : $this->skipped('health');
        $results[] = $health;

        $results[] = $health['status'] === self::STATUS_OK ? $this->check_challenge($now) : $this->skipped('challenge');

        if (!config::livekit_any()) {
            $novoice = get_string('testdetail_novoice', config::COMPONENT);
            $results[] = $this->skip('livekit', $novoice);
            $results[] = $this->skip('livekitauth', $novoice);
            return $results;
        }
        if (!config::livekit_configured()) {
            $results[] = $this->fail('livekit', $this->problem('livekitincomplete'));
            $results[] = $this->skipped('livekitauth');
            return $results;
        }
        $livekit = $this->check_livekit();
        $results[] = $livekit;
        $results[] = $livekit['status'] === self::STATUS_OK ? $this->check_livekit_auth($now) : $this->skipped('livekitauth');
        return $results;
    }

    /**
     * The settings are complete, and browsers will be allowed to use the addresses: an https site
     * cannot open ws:// connections (browsers block them as mixed content).
     *
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function check_settings(): array {
        if (!config::is_configured()) {
            return $this->fail('settings', $this->problem('notconfigured'));
        }
        if (str_starts_with(config::issuer(), 'https://')) {
            foreach ([config::base_url(), config::livekit_url()] as $url) {
                if (str_starts_with($url, 'http://') || str_starts_with($url, 'ws://')) {
                    return $this->fail('settings', $this->problem('mixedcontent', $url));
                }
            }
        }
        return $this->ok('settings');
    }

    /**
     * The companion service answers its health address.
     *
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function check_health(): array {
        $response = $this->client->request(
            'GET',
            config::server_url() . config::HEALTH_PATH,
            ['Accept: application/json'],
            '',
            $this->timeout
        );
        $problem = $this->transport_problem($response);
        if ($problem !== null) {
            return $this->fail('health', $problem);
        }
        $data = json_decode($response['body'], true);
        $problem = $this->service_problem($data);
        if ($problem !== null) {
            return $this->fail('health', $problem);
        }
        return $this->ok('health');
    }

    /**
     * The companion service answers the challenge with the right MAC.
     *
     * @param int $now Current time.
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function check_challenge(int $now): array {
        $test = token_service::test_token($now);
        $response = $this->client->request(
            'GET',
            config::server_url() . config::CHALLENGE_PATH,
            ['Accept: application/json', 'Authorization: Bearer ' . $test['token']],
            '',
            $this->timeout
        );
        if ($response['status'] === 401) {
            return $this->fail('challenge', $this->problem('unauthorised'));
        }
        if ($response['status'] === 403) {
            return $this->fail('challenge', $this->problem('forbidden', config::issuer()));
        }
        $problem = $this->transport_problem($response);
        if ($problem !== null) {
            return $this->fail('challenge', $problem);
        }
        $data = json_decode($response['body'], true);
        $problem = $this->service_problem($data);
        if ($problem !== null) {
            return $this->fail('challenge', $problem);
        }
        if (
            !isset($data['nonce'], $data['ts'], $data['mac']) || !is_string($data['nonce']) || !is_int($data['ts'])
                || !is_string($data['mac'])
        ) {
            return $this->fail('challenge', $this->problem('invalid'));
        }
        if (!hash_equals($test['nonce'], $data['nonce'])) {
            return $this->fail('challenge', $this->problem('badmac'));
        }
        $expected = token_service::challenge_mac($test['nonce'], config::issuer(), $data['ts']);
        if (!hash_equals($expected, strtolower($data['mac']))) {
            return $this->fail('challenge', $this->problem('badmac'));
        }
        if (abs($data['ts'] - $now) > self::MAX_CLOCK_SKEW) {
            return $this->fail('challenge', $this->problem('clock'));
        }
        $features = self::features($data['features'] ?? null);
        $this->service = self::clean_service($data, $features);
        if (($this->service['origin'] ?? '') === 'refused') {
            return $this->fail('challenge', $this->problem('originrefused', self::origin(config::issuer())));
        }
        $detail = $features
            ? get_string('testdetail_features', config::COMPONENT, implode(', ', $features))
            : get_string('testdetail_nofeatures', config::COMPONENT);
        return ['check' => 'challenge', 'status' => self::STATUS_OK, 'kind' => '', 'detail' => $detail, 'fix' => [],
            'raw' => ''];
    }

    /**
     * The parts of a challenge answer the pre-flight check uses, kept only when well formed.
     *
     * @param array $data The decoded answer.
     * @param string[] $features Its cleaned feature names.
     * @return array{features: string[], origin?: string, peers?: int, livekit?: string, livekitadmin?: bool,
     *     refused: ?array}
     */
    private static function clean_service(array $data, array $features): array {
        $service = ['features' => $features];
        if (in_array($data['origin'] ?? null, ['allowed', 'refused'], true)) {
            $service['origin'] = $data['origin'];
        }
        $peers = $data['limits']['peers'] ?? null;
        if (is_int($peers) && $peers >= 1) {
            $service['peers'] = $peers;
        }
        $livekit = $data['status']['livekit'] ?? null;
        if (in_array($livekit, ['off', 'incomplete', 'unknown', 'ok', 'unauthorised', 'unreachable'], true)) {
            $service['livekit'] = $livekit;
        }
        // Whether the companion holds LiveKit admin credentials (it then enforces a teacher's mute in the voice room).
        if (is_bool($data['livekitadmin'] ?? null)) {
            $service['livekitadmin'] = $data['livekitadmin'];
        }
        // Refused connections (vrroom-sync 0.2.2): null when the answer has none, or none that is well formed.
        $service['refused'] = array_key_exists('refused', $data) ? self::refused($data['refused']) : null;
        return $service;
    }

    /**
     * The refused connections a companion reports (vrroom-sync 0.2.2, the challenge answer's refused), cleaned.
     *
     * The shape is {minutes: 60, total, reasons: {name: count}} (counts above zero only; total their sum); {window: 3600}
     * in seconds is taken too. A reason name this plugin does not know is counted as 'other'.
     *
     * @param mixed $value The answer's refused value.
     * @return array{minutes: int, total: int, reasons: array<string, int>}|null Null when it is not well formed.
     */
    public static function refused($value): ?array {
        if (!is_array($value) || !is_int($value['total'] ?? null) || !is_array($value['reasons'] ?? null)) {
            return null;
        }
        if (array_key_exists('minutes', $value)) {
            $minutes = $value['minutes'];
        } else if (is_int($value['window'] ?? null) && $value['window'] % 60 === 0) {
            $minutes = intdiv($value['window'], 60);
        } else {
            return null;
        }
        if (!is_int($minutes) || $minutes < 1 || $minutes > self::REFUSED_MAX_MINUTES) {
            return null;
        }
        $total = $value['total'];
        if ($total < 0 || $total > self::REFUSED_MAX_COUNT || count($value['reasons']) > 32) {
            return null;
        }
        $reasons = [];
        $sum = 0;
        foreach ($value['reasons'] as $name => $count) {
            if (!is_string($name) || !is_int($count) || $count < 0 || $count > self::REFUSED_MAX_COUNT) {
                return null;
            }
            $sum += $count;
            if ($count === 0) {
                continue;
            }
            $key = in_array($name, self::REFUSAL_REASONS, true) ? $name : 'other';
            $reasons[$key] = ($reasons[$key] ?? 0) + $count;
        }
        if ($sum !== $total) {
            return null;
        }
        // Most first; equal counts in the order of REFUSAL_REASONS.
        uksort($reasons, fn($a, $b) => [$reasons[$b], array_search($a, self::REFUSAL_REASONS, true)]
            <=> [$reasons[$a], array_search($b, self::REFUSAL_REASONS, true)]);
        return ['minutes' => $minutes, 'total' => $total, 'reasons' => $reasons];
    }

    /**
     * What to say about refused connections: one line, and for an administrator what to do for each reason seen.
     *
     * @param array|null $refused From refused(), null when the companion did not report them.
     * @param bool $admin Whether the reader can change the settings (fix steps are for administrators only).
     * @return array{text: string, fix: string[], warn: bool} warn: a reason that points to a setting was seen.
     */
    public static function refused_summary(?array $refused, bool $admin = true): array {
        $component = config::COMPONENT;
        if ($refused === null) {
            return ['text' => get_string('refused_notreported', $component), 'fix' => [], 'warn' => false];
        }
        if ($refused['total'] === 0) {
            return ['text' => get_string('refused_none', $component), 'fix' => [], 'warn' => false];
        }
        $parts = [];
        $fix = [];
        foreach ($refused['reasons'] as $name => $count) {
            $parts[] = get_string('refusedreason_' . $name, $component) . ' ' . $count;
            if (in_array($name, self::REFUSAL_NOFIX, true)) {
                continue;
            }
            $group = self::REFUSAL_FIX[$name] ?? 'foreign';
            if (!isset($fix[$group])) {
                $site = in_array($group, ['issuer', 'origin'], true)
                    ? ($group === 'origin' ? self::origin(config::issuer()) : config::issuer()) : null;
                $fix[$group] = get_string('refusedfix_' . $group, $component, $site);
            }
        }
        $a = (object)['total' => $refused['total'], 'reasons' => implode(', ', $parts), 'minutes' => $refused['minutes']];
        $text = get_string($refused['minutes'] === 60 ? 'refused_line' : 'refused_lineminutes', $component, $a);
        $warn = (bool)array_intersect(array_keys($refused['reasons']), self::REFUSAL_WARN);
        return ['text' => $text, 'fix' => $admin ? array_values($fix) : [], 'warn' => $warn];
    }

    /**
     * The origin of an address (scheme, host and port), as browsers send it.
     *
     * @param string $url The address.
     * @return string
     */
    public static function origin(string $url): string {
        $parts = parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return $url;
        }
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * The feature names in a companion answer (for example 'hands1'), cleaned: unknown shapes give none.
     *
     * @param mixed $value The answer's features value.
     * @return string[]
     */
    public static function features($value): array {
        if (!is_array($value) || count($value) > self::MAX_FEATURES) {
            return [];
        }
        $features = [];
        foreach ($value as $name) {
            if (is_string($name) && preg_match(self::FEATURE_PATTERN, $name) && !in_array($name, $features, true)) {
                $features[] = $name;
            }
        }
        return $features;
    }

    /**
     * The LiveKit server answers.
     *
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function check_livekit(): array {
        $response = $this->client->request('GET', config::livekit_http_url() . '/', [], '', $this->timeout);
        $problem = $this->transport_problem($response);
        return $problem === null ? $this->ok('livekit') : $this->fail('livekit', $problem);
    }

    /**
     * The LiveKit server accepts a token made with the API key and secret (Twirp ListRooms).
     *
     * @param int $now Current time.
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function check_livekit_auth(int $now): array {
        $token = token_service::livekit_admin_token(['roomList' => true], $now);
        $response = $this->client->request(
            'POST',
            config::livekit_http_url() . '/twirp/livekit.RoomService/ListRooms',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            '{}',
            $this->timeout
        );
        if ($response['status'] === 401 || $response['status'] === 403) {
            return $this->fail('livekitauth', $this->problem('livekitunauthorised'));
        }
        $problem = $this->transport_problem($response);
        return $problem === null ? $this->ok('livekitauth') : $this->fail('livekitauth', $problem);
    }

    /**
     * The problem with a response's transport: no connection or a status other than 200, said as
     * what is probably wrong and what to do about it.
     *
     * @param array $response The client's answer (errno: the cURL error number, when known).
     * @return array|null A problem (see problem()), or null for HTTP 200.
     */
    private function transport_problem(array $response): ?array {
        $status = (int)($response['status'] ?? 0);
        if ($status === 0) {
            $error = (string)($response['error'] ?? '');
            $errno = (int)($response['errno'] ?? 0);
            $kinds = [self::CURL_DNS => 'dns', self::CURL_REFUSED => 'refused', self::CURL_TIMEOUT => 'timeout'];
            if (in_array($errno, self::CURL_TLS_ERRORS, true)) {
                $kind = 'tls';
            } else {
                $kind = $kinds[$errno] ?? 'network';
            }
            return $this->problem($kind, null, $error);
        }
        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            return $this->problem('redirect', $status);
        }
        if ($status === 404) {
            return $this->problem('notfound');
        }
        if (in_array($status, [502, 503, 504], true)) {
            return $this->problem('proxydown', $status);
        }
        if ($status !== 200) {
            return $this->problem('http', $status);
        }
        return null;
    }

    /**
     * The problem with a companion answer's identity: not vrroom-sync, or another protocol.
     *
     * @param mixed $data The decoded JSON.
     * @return array|null A problem (see problem()), or null when it is vrroom-sync protocol 1.
     */
    private function service_problem($data): ?array {
        if (!is_array($data) || ($data['service'] ?? null) !== self::SERVICE) {
            return $this->problem('invalid');
        }
        $protocol = $data['protocol'] ?? null;
        if ($protocol !== self::PROTOCOL) {
            if (!is_int($protocol) && !is_string($protocol)) {
                return $this->problem('invalid');
            }
            return $this->problem('protocol', \core_text::substr((string)$protocol, 0, 20));
        }
        return null;
    }

    /**
     * A passed check.
     *
     * @param string $check The check name.
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function ok(string $check): array {
        return ['check' => $check, 'status' => self::STATUS_OK, 'kind' => '', 'detail' => '', 'fix' => [], 'raw' => ''];
    }

    /**
     * A problem found by a check: its kind (the strings testdetail_<kind> and testfix_<kind>1, 2…),
     * the value the strings name, and the technical text of the error, if any.
     *
     * @param string $kind The kind of problem.
     * @param mixed $a The value for the strings' {$a}.
     * @param string $raw Technical text (a cURL error), shown small and last.
     * @return array{kind: string, a: mixed, raw: string}
     */
    private function problem(string $kind, $a = null, string $raw = ''): array {
        return ['kind' => $kind, 'a' => $a, 'raw' => $raw];
    }

    /**
     * A failed check: what is wrong (one sentence), what to do (steps) and the technical text.
     *
     * @param string $check The check name.
     * @param array $problem From problem().
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function fail(string $check, array $problem): array {
        return [
            'check' => $check,
            'status' => self::STATUS_FAIL,
            'kind' => $problem['kind'],
            'detail' => get_string('testdetail_' . $problem['kind'], config::COMPONENT, $problem['a']),
            'fix' => self::fix_steps($problem['kind'], $problem['a']),
            'raw' => $problem['raw'],
        ];
    }

    /**
     * The steps that fix a kind of problem: the strings testfix_<kind>1, testfix_<kind>2… that exist.
     *
     * @param string $kind The kind of problem.
     * @param mixed $a The value for the strings' {$a}.
     * @return string[]
     */
    public static function fix_steps(string $kind, $a = null): array {
        $strings = get_string_manager();
        $steps = [];
        for ($i = 1; $i <= 9 && $strings->string_exists('testfix_' . $kind . $i, config::COMPONENT); $i++) {
            $steps[] = get_string('testfix_' . $kind . $i, config::COMPONENT, $a);
        }
        return $steps;
    }

    /**
     * One line that sums up the results, for the top of the page.
     *
     * @param array $results From run().
     * @return array{ok: bool, text: string}
     */
    public static function verdict(array $results): array {
        $failed = array_values(array_filter($results, fn(array $r) => $r['status'] === self::STATUS_FAIL));
        if (!$failed) {
            return ['ok' => true, 'text' => get_string('testverdict_ok', config::COMPONENT)];
        }
        if (count($failed) === 1) {
            return ['ok' => false, 'text' => get_string('testverdict_one', config::COMPONENT, $failed[0]['detail'])];
        }
        return ['ok' => false, 'text' => get_string('testverdict_many', config::COMPONENT, (object)[
            'count' => count($failed),
            'first' => $failed[0]['detail'],
        ])];
    }

    /**
     * A check that was not run.
     *
     * @param string $check The check name.
     * @param string $detail Plain-text reason.
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function skip(string $check, string $detail): array {
        return ['check' => $check, 'status' => self::STATUS_SKIP, 'kind' => '', 'detail' => $detail, 'fix' => [], 'raw' => ''];
    }

    /**
     * A check that was not run because the one it needs failed.
     *
     * @param string $check The check name.
     * @return array{check: string, status: string, kind: string, detail: string, fix: string[], raw: string}
     */
    private function skipped(string $check): array {
        return $this->skip($check, get_string('testdetail_skipped', config::COMPONENT));
    }
}
