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
 * Site settings of the companion run mode, the addresses derived from them, and the pseudonyms.
 *
 * The companion service and LiveKit never learn user, activity or group ids: peers and rooms are
 * named by HMACs over a per-site random salt that stays in this site's configuration.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config {
    /** @var string This component. */
    public const COMPONENT = 'vrroomruntime_companion';

    /** @var int Shortest shared secret or LiveKit API secret accepted. */
    public const MIN_SECRET_LENGTH = 32;

    /** @var string[] The settings that hold secrets, stored encrypted with the site's key. */
    public const SECRETS = ['secret', 'livekitsecret'];

    /** @var int Smallest room. */
    public const MIN_USERS = 2;

    /** @var string Where administrators find what to install: the vrroom-companion stack's README. */
    public const INSTALL_URL = 'https://github.com/adamjenkins/vrroom-companion#readme';

    /** @var int Largest room (mod_vrroom clamps livemaxusers to the same value). */
    public const MAX_USERS = 50;

    /** @var int Default largest room. */
    public const DEFAULT_USERS = 50;

    /** @var string WebSocket path of the companion service. */
    public const SYNC_PATH = '/sync';

    /** @var string Health path of the companion service. */
    public const HEALTH_PATH = '/healthz';

    /** @var string Challenge path of the companion service. */
    public const CHALLENGE_PATH = '/v1/challenge';

    /** @var string Config name of the pseudonym salt. */
    public const SALT_NAME = 'pseudonymsalt';

    /** @var int Length of the pseudonym salt. */
    private const SALT_LENGTH = 64;

    /** @var string Characters allowed in a URL path. */
    private const PATH_PATTERN = '~^[A-Za-z0-9._\~/-]*$~';

    /** @var string One label of a DNS name (also matches the parts of an IPv4 address). */
    private const HOST_LABEL = '[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?';

    /** @var string A DNS name or an IPv4 address. */
    private const HOST_PATTERN = '/^' . self::HOST_LABEL . '(\.' . self::HOST_LABEL . ')*$/';

    /**
     * The companion address browsers use: trimmed, without a trailing slash, '' when unset or invalid.
     *
     * @return string
     */
    public static function base_url(): string {
        return self::clean_url((string)get_config(self::COMPONENT, 'url'), ['https', 'http'], true);
    }

    /**
     * The companion address this server uses for the connection test: 'serverurl' when set and
     * valid, else the browser address.
     *
     * @return string
     */
    public static function server_url(): string {
        $url = self::clean_url((string)get_config(self::COMPONENT, 'serverurl'), ['https', 'http'], true);
        return $url !== '' ? $url : self::base_url();
    }

    /**
     * The WebSocket address of the companion service ('' when not configured).
     *
     * @return string wss://… for an https address, ws://… for an http address.
     */
    public static function sync_url(): string {
        if (!self::is_configured()) {
            return '';
        }
        return self::to_websocket(self::base_url()) . self::SYNC_PATH;
    }

    /**
     * The shared secret, trimmed. Never shown or sent anywhere.
     *
     * @return string '' when not set, or when it is stored encrypted and cannot be decrypted (see unreadable_secrets()).
     */
    public static function secret(): string {
        return self::read_secret('secret');
    }

    /**
     * Whether the companion address and the shared secret are set.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return self::base_url() !== '' && strlen(self::secret()) >= self::MIN_SECRET_LENGTH;
    }

    /**
     * The largest room teachers can choose.
     *
     * @return int Between MIN_USERS and MAX_USERS.
     */
    public static function max_users(): int {
        $value = (int)get_config(self::COMPONENT, 'maxusers');
        if ($value <= 0) {
            $value = self::DEFAULT_USERS;
        }
        return min(self::MAX_USERS, max(self::MIN_USERS, $value));
    }

    /**
     * The LiveKit address browsers use: trimmed, without a trailing slash, '' when unset or invalid.
     *
     * @return string
     */
    public static function livekit_url(): string {
        return self::clean_url((string)get_config(self::COMPONENT, 'livekiturl'), ['wss', 'ws'], false);
    }

    /**
     * The LiveKit API key, trimmed ('' when it holds characters an API key cannot have).
     *
     * @return string
     */
    public static function livekit_key(): string {
        $key = trim((string)get_config(self::COMPONENT, 'livekitkey'));
        return preg_match('/^[A-Za-z0-9_-]+$/', $key) ? $key : '';
    }

    /**
     * The LiveKit API secret, trimmed. Never shown or sent anywhere.
     *
     * @return string
     */
    public static function livekit_secret(): string {
        return self::read_secret('livekitsecret');
    }

    /**
     * Read a secret setting. Saved from the settings page it is encrypted with the site's key (\core\encryption); a
     * plain value is used as it is (one forced in config.php, or one stored before 0.2.4 until the upgrade encrypts it).
     *
     * @param string $name 'secret' or 'livekitsecret'.
     * @return string The secret, trimmed; '' when not set or when it cannot be decrypted.
     */
    private static function read_secret(string $name): string {
        $stored = trim((string)get_config(self::COMPONENT, $name));
        if (!self::is_encrypted($stored)) {
            return $stored;
        }
        try {
            return trim(\core\encryption::decrypt($stored));
        } catch (\moodle_exception $e) {
            return '';
        }
    }

    /**
     * Whether a stored value is in \core\encryption's form ("sodium:" and base64).
     *
     * @param string $stored The stored value.
     * @return bool
     */
    public static function is_encrypted(string $stored): bool {
        return str_starts_with($stored, \core\encryption::METHOD_SODIUM . ':');
    }

    /**
     * The secret settings that are stored encrypted but cannot be decrypted with this site's key (the key file in the
     * data directory is missing or was replaced): they count as not set until they are entered again.
     *
     * @return string[] Setting names, of SECRETS.
     */
    public static function unreadable_secrets(): array {
        $names = [];
        foreach (self::SECRETS as $name) {
            $stored = trim((string)get_config(self::COMPONENT, $name));
            if (self::is_encrypted($stored) && self::read_secret($name) === '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * Encrypt the secrets still stored as plain text (the upgrade to 0.2.4). A value forced in config.php is left alone:
     * it is not in the database.
     *
     * @return string[] The names of the settings encrypted.
     */
    public static function encrypt_stored_secrets(): array {
        global $CFG;
        $done = [];
        foreach (self::SECRETS as $name) {
            if (isset($CFG->forced_plugin_settings[self::COMPONENT][$name])) {
                continue;
            }
            $stored = trim((string)get_config(self::COMPONENT, $name));
            if ($stored === '' || self::is_encrypted($stored)) {
                continue;
            }
            set_config($name, \core\encryption::encrypt($stored), self::COMPONENT);
            $done[] = $name;
        }
        return $done;
    }

    /**
     * Whether any of the three LiveKit settings is set (the test reports a partial setup).
     *
     * @return bool
     */
    public static function livekit_any(): bool {
        foreach (['livekiturl', 'livekitkey', 'livekitsecret'] as $name) {
            if (trim((string)get_config(self::COMPONENT, $name)) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the three LiveKit settings are complete and valid (whatever the companion settings).
     *
     * @return bool
     */
    public static function livekit_configured(): bool {
        return self::livekit_url() !== '' && self::livekit_key() !== ''
            && strlen(self::livekit_secret()) >= self::MIN_SECRET_LENGTH;
    }

    /**
     * Whether live rooms of this run mode have voice: companion and LiveKit both configured.
     *
     * @return bool
     */
    public static function voice_configured(): bool {
        return self::is_configured() && self::livekit_configured();
    }

    /**
     * The HTTP address of the LiveKit server, for the server-side checks ('' when not set).
     *
     * @return string https://… for a wss address, http://… for a ws address.
     */
    public static function livekit_http_url(): string {
        $url = self::livekit_url();
        if (str_starts_with($url, 'wss://')) {
            return 'https://' . substr($url, 6);
        }
        if (str_starts_with($url, 'ws://')) {
            return 'http://' . substr($url, 5);
        }
        return '';
    }

    /**
     * The token issuer: this site's address without a trailing slash.
     *
     * @return string
     */
    public static function issuer(): string {
        global $CFG;
        return rtrim((string)$CFG->wwwroot, '/');
    }

    /**
     * Validate a companion address.
     *
     * @param string $url The address ('' is allowed: not configured).
     * @return bool|string true, or the error message.
     */
    public static function validate_base_url(string $url): bool|string {
        $url = trim($url);
        if ($url === '' || self::parse($url, ['https', 'http'], true) !== null) {
            return true;
        }
        return get_string('errorinvalidurl', self::COMPONENT);
    }

    /**
     * Validate a LiveKit address.
     *
     * @param string $url The address ('' is allowed: no voice).
     * @return bool|string true, or the error message.
     */
    public static function validate_livekit_url(string $url): bool|string {
        $url = trim($url);
        if ($url === '' || self::parse($url, ['wss', 'ws'], false) !== null) {
            return true;
        }
        return get_string('errorinvalidlivekiturl', self::COMPONENT);
    }

    /**
     * The per-site pseudonym salt, made on first use. Never shown or sent anywhere.
     *
     * @return string
     */
    public static function salt(): string {
        global $DB;
        $salt = (string)get_config(self::COMPONENT, self::SALT_NAME);
        if (strlen($salt) >= self::SALT_LENGTH) {
            return $salt;
        }
        // First use: two joins at once must not make two salts (the loser's people would sit in
        // another room until their token ran out). Make it under a lock, reading the table itself
        // after the lock is held, since get_config() may hold a copy from before.
        $factory = \core\lock\lock_config::get_lock_factory(self::COMPONENT);
        $lock = $factory->get_lock(self::SALT_NAME, 10);
        if (!$lock) {
            // No lock within 10 s: another join may be making the salt now, so never make a second one here.
            $stored = (string)$DB->get_field('config_plugins', 'value', ['plugin' => self::COMPONENT, 'name' => self::SALT_NAME]);
            if (strlen($stored) >= self::SALT_LENGTH) {
                return $stored;
            }
            throw new \moodle_exception('locktimeout');
        }
        try {
            $stored = (string)$DB->get_field('config_plugins', 'value', ['plugin' => self::COMPONENT, 'name' => self::SALT_NAME]);
            if (strlen($stored) >= self::SALT_LENGTH) {
                $salt = $stored;
            } else {
                $salt = random_string(self::SALT_LENGTH);
                set_config(self::SALT_NAME, $salt, self::COMPONENT);
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
        return $salt;
    }

    /**
     * A pseudonym: the first 32 hex characters of an HMAC-SHA256 over the data with the salt.
     *
     * @param string $data What to name.
     * @return string 32 lowercase hex characters.
     */
    public static function pseudonym(string $data): string {
        return substr(hash_hmac('sha256', $data, self::salt()), 0, 32);
    }

    /**
     * The peer id of a user in an activity (stable, so a second tab replaces the first).
     *
     * @param int $userid The user.
     * @param int $vrroomid The activity.
     * @return string 32 lowercase hex characters.
     */
    public static function peer_id(int $userid, int $vrroomid): string {
        return self::pseudonym("peer|{$userid}|{$vrroomid}");
    }

    /**
     * The room id of an activity's room, or of one of its groups' rooms.
     *
     * @param int $vrroomid The activity.
     * @param int $groupid The group, 0 without groups.
     * @return string 'r' and 32 lowercase hex characters.
     */
    public static function room_id(int $vrroomid, int $groupid): string {
        return 'r' . self::pseudonym("room|{$vrroomid}|{$groupid}");
    }

    /**
     * A setting's address when valid: trimmed, without a trailing slash; '' otherwise.
     *
     * @param string $url The setting.
     * @param string[] $schemes Allowed schemes.
     * @param bool $allowpath Whether a path is allowed.
     * @return string
     */
    private static function clean_url(string $url, array $schemes, bool $allowpath): string {
        $url = trim($url);
        if ($url === '' || self::parse($url, $schemes, $allowpath) === null) {
            return '';
        }
        return rtrim($url, '/');
    }

    /**
     * Check an address: scheme, host (DNS name, IPv4 or bracketed IPv6), optional port and path,
     * no user, password, query or fragment.
     *
     * @param string $url A trimmed, non-empty address.
     * @param string[] $schemes Allowed schemes (lower case).
     * @param bool $allowpath Whether a path is allowed (else only an empty path or '/').
     * @return array|null The parse_url() parts, or null when not valid.
     */
    private static function parse(string $url, array $schemes, bool $allowpath): ?array {
        if (strpbrk($url, "?#@\\ \t\r\n") !== false) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        // Lower-case schemes only, so the derived addresses can swap them by prefix.
        if (!in_array($parts['scheme'], $schemes, true) || !str_starts_with($url, $parts['scheme'] . '://')) {
            return null;
        }
        foreach (['user', 'pass', 'query', 'fragment'] as $forbidden) {
            if (array_key_exists($forbidden, $parts)) {
                return null;
            }
        }
        $host = (string)$parts['host'];
        if (str_starts_with($host, '[')) {
            $inner = str_ends_with($host, ']') ? substr($host, 1, -1) : '';
            if (filter_var($inner, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return null;
            }
        } else if (!preg_match(self::HOST_PATTERN, $host) || strlen($host) > 253) {
            return null;
        }
        if (array_key_exists('port', $parts) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
            return null;
        }
        $path = (string)($parts['path'] ?? '');
        if ($allowpath) {
            if (!preg_match(self::PATH_PATTERN, $path) || str_contains($path, '//')) {
                return null;
            }
        } else if ($path !== '' && $path !== '/') {
            return null;
        }
        return $parts;
    }

    /**
     * Turn an http(s) address into the matching ws(s) address.
     *
     * @param string $url A valid https or http address.
     * @return string
     */
    private static function to_websocket(string $url): string {
        if (str_starts_with($url, 'https://')) {
            return 'wss://' . substr($url, 8);
        }
        if (str_starts_with($url, 'http://')) {
            return 'ws://' . substr($url, 7);
        }
        return $url;
    }
}
