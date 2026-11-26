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

    /** @var http_client The HTTP client. */
    private http_client $client;

    /**
     * Constructor.
     *
     * @param http_client|null $client The HTTP client (core curl when null).
     */
    public function __construct(?http_client $client = null) {
        $this->client = $client ?? new curl_http_client();
    }

    /**
     * Run every check.
     *
     * @param int|null $now Current time.
     * @return array<int, array{check: string, status: string, detail: string}> in check order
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
            $results[] = $this->fail('livekit', get_string('errorlivekitincomplete', config::COMPONENT));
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
     * @return array{check: string, status: string, detail: string}
     */
    private function check_settings(): array {
        if (!config::is_configured()) {
            return $this->fail('settings', get_string('testdetail_notconfigured', config::COMPONENT));
        }
        if (str_starts_with(config::issuer(), 'https://')) {
            foreach ([config::base_url(), config::livekit_url()] as $url) {
                if (str_starts_with($url, 'http://') || str_starts_with($url, 'ws://')) {
                    return $this->fail('settings', get_string('testdetail_mixedcontent', config::COMPONENT, $url));
                }
            }
        }
        return $this->ok('settings');
    }

    /**
     * The companion service answers its health address.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function check_health(): array {
        $response = $this->client->request(
            'GET',
            config::server_url() . config::HEALTH_PATH,
            ['Accept: application/json'],
            '',
            self::TIMEOUT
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
     * @return array{check: string, status: string, detail: string}
     */
    private function check_challenge(int $now): array {
        $test = token_service::test_token($now);
        $response = $this->client->request(
            'GET',
            config::server_url() . config::CHALLENGE_PATH,
            ['Accept: application/json', 'Authorization: Bearer ' . $test['token']],
            '',
            self::TIMEOUT
        );
        if ($response['status'] === 401) {
            return $this->fail('challenge', get_string('testdetail_unauthorised', config::COMPONENT));
        }
        if ($response['status'] === 403) {
            return $this->fail('challenge', get_string('testdetail_forbidden', config::COMPONENT, config::issuer()));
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
            return $this->fail('challenge', get_string('testdetail_invalid', config::COMPONENT));
        }
        if (!hash_equals($test['nonce'], $data['nonce'])) {
            return $this->fail('challenge', get_string('testdetail_badmac', config::COMPONENT));
        }
        $expected = token_service::challenge_mac($test['nonce'], config::issuer(), $data['ts']);
        if (!hash_equals($expected, strtolower($data['mac']))) {
            return $this->fail('challenge', get_string('testdetail_badmac', config::COMPONENT));
        }
        if (abs($data['ts'] - $now) > self::MAX_CLOCK_SKEW) {
            return $this->fail('challenge', get_string('testdetail_clock', config::COMPONENT));
        }
        $features = self::features($data['features'] ?? null);
        $detail = $features
            ? get_string('testdetail_features', config::COMPONENT, implode(', ', $features))
            : get_string('testdetail_nofeatures', config::COMPONENT);
        return ['check' => 'challenge', 'status' => self::STATUS_OK, 'detail' => $detail];
    }

    /**
     * The feature names in a companion answer (for example 'hands1'), cleaned: unknown shapes give none.
     *
     * @param mixed $value The answer's features value.
     * @return string[]
     */
    public static function features($value): array {
        if (!is_array($value) || count($value) > 16) {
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
     * @return array{check: string, status: string, detail: string}
     */
    private function check_livekit(): array {
        $response = $this->client->request('GET', config::livekit_http_url() . '/', [], '', self::TIMEOUT);
        $problem = $this->transport_problem($response);
        return $problem === null ? $this->ok('livekit') : $this->fail('livekit', $problem);
    }

    /**
     * The LiveKit server accepts a token made with the API key and secret (Twirp ListRooms).
     *
     * @param int $now Current time.
     * @return array{check: string, status: string, detail: string}
     */
    private function check_livekit_auth(int $now): array {
        $token = token_service::livekit_admin_token(['roomList' => true], $now);
        $response = $this->client->request(
            'POST',
            config::livekit_http_url() . '/twirp/livekit.RoomService/ListRooms',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            '{}',
            self::TIMEOUT
        );
        if ($response['status'] === 401 || $response['status'] === 403) {
            return $this->fail('livekitauth', get_string('testdetail_unauthorised', config::COMPONENT));
        }
        $problem = $this->transport_problem($response);
        return $problem === null ? $this->ok('livekitauth') : $this->fail('livekitauth', $problem);
    }

    /**
     * The problem with a response's transport: no connection or a status other than 200, said as
     * what is probably wrong and what to do about it.
     *
     * @param array $response The client's answer (errno: the cURL error number, when known).
     * @return string|null Plain-text detail, or null for HTTP 200.
     */
    private function transport_problem(array $response): ?string {
        $status = (int)($response['status'] ?? 0);
        if ($status === 0) {
            $error = (string)($response['error'] ?? '');
            $errno = (int)($response['errno'] ?? 0);
            if (in_array($errno, self::CURL_TLS_ERRORS, true)) {
                return get_string('testdetail_tls', config::COMPONENT, $error);
            }
            $keys = [
                self::CURL_DNS => 'testdetail_dns',
                self::CURL_REFUSED => 'testdetail_refused',
                self::CURL_TIMEOUT => 'testdetail_timeout',
            ];
            if (isset($keys[$errno])) {
                return get_string($keys[$errno], config::COMPONENT, $error);
            }
            return get_string('testdetail_network', config::COMPONENT, $error);
        }
        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            return get_string('testdetail_redirect', config::COMPONENT, $status);
        }
        if ($status === 404) {
            return get_string('testdetail_notfound', config::COMPONENT);
        }
        if (in_array($status, [502, 503, 504], true)) {
            return get_string('testdetail_proxydown', config::COMPONENT, $status);
        }
        if ($status !== 200) {
            return get_string('testdetail_http', config::COMPONENT, $status);
        }
        return null;
    }

    /**
     * The problem with a companion answer's identity: not vrroom-sync, or another protocol.
     *
     * @param mixed $data The decoded JSON.
     * @return string|null Plain-text detail, or null when it is vrroom-sync protocol 1.
     */
    private function service_problem($data): ?string {
        if (!is_array($data) || ($data['service'] ?? null) !== self::SERVICE) {
            return get_string('testdetail_invalid', config::COMPONENT);
        }
        $protocol = $data['protocol'] ?? null;
        if ($protocol !== self::PROTOCOL) {
            if (!is_int($protocol) && !is_string($protocol)) {
                return get_string('testdetail_invalid', config::COMPONENT);
            }
            return get_string('testdetail_protocol', config::COMPONENT, \core_text::substr((string)$protocol, 0, 20));
        }
        return null;
    }

    /**
     * A passed check.
     *
     * @param string $check The check name.
     * @return array{check: string, status: string, detail: string}
     */
    private function ok(string $check): array {
        return ['check' => $check, 'status' => self::STATUS_OK, 'detail' => ''];
    }

    /**
     * A failed check.
     *
     * @param string $check The check name.
     * @param string $detail Plain-text reason.
     * @return array{check: string, status: string, detail: string}
     */
    private function fail(string $check, string $detail): array {
        return ['check' => $check, 'status' => self::STATUS_FAIL, 'detail' => $detail];
    }

    /**
     * A check that was not run.
     *
     * @param string $check The check name.
     * @param string $detail Plain-text reason.
     * @return array{check: string, status: string, detail: string}
     */
    private function skip(string $check, string $detail): array {
        return ['check' => $check, 'status' => self::STATUS_SKIP, 'detail' => $detail];
    }

    /**
     * A check that was not run because the one it needs failed.
     *
     * @param string $check The check name.
     * @return array{check: string, status: string, detail: string}
     */
    private function skipped(string $check): array {
        return $this->skip($check, get_string('testdetail_skipped', config::COMPONENT));
    }
}
