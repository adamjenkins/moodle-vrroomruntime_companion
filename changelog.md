# Changelog

All notable changes to this plugin are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.2.7] - 2026-12-26

What an administrator must do, also in the vrroom-companion stack, is in CHANGES.md.

### Fixed

- `preflight::check()` makes no warning of `refused` in the challenge answer; administrators see the count. Strings
  `preflight_refused` and `preflight_refuseddetail` are gone. Test: `tests/local/preflight_test.php`.
- HTTP 429 from the challenge is its own problem kind `ratelimited` (`testdetail_ratelimited`, `testfix_ratelimited1`), which
  is no failure in the pre-flight check. Tests: `tests/local/preflight_test.php`, `tests/local/connection_tester_test.php`.

### Changed

- README: the voice channel, refused connections in the live room check, and which sites may share a stack.

## [0.2.6] - 2026-12-24

Requires Moodle 5.3, VR room 0.2.6 (`mod_vrroom` 2026120502) or later and `vrroomruntime_builtin` 2026120500 (composer:
`adamjenkins/moodle-mod_vrroom` `^0.2.6`), and the vrroom-companion stack 0.2.2 or later, unchanged. Building molecules
together in VR Makerspace over the companion needs the stack 0.2.4.

### Fixed

- `vrroomruntime_companion_peers` refuses with `errorlivedisabled` when live mode is off or the companion is not set up,
  as the join, presence and voice check services do. Test: `tests/external/peers_test.php`.
- `present::statement_id()` is made from a receipt's header and payload, so a receipt counts once however its signature
  is written. Test: `tests/external/present_test.php`.

### Changed

- The connection test page is rendered by `classes/output/testconnection_page.php` and `templates/testconnection.mustache`
  instead of `html_writer` calls in `testconnection.php`; the warning above a secret that cannot be read is
  `templates/unreadablesecret.mustache`. Test: `tests/output/testconnection_page_test.php`.
- The connection test page shows titles, results and buttons only; the string `testintro` is gone.
- README and camp listing: the vrroom-companion version each feature needs, and what the stack receives (no Moodle ids, but
  the name shown in the room, the role and the IP address).
- Comments no longer refer to internal documents.

## [0.2.5] - 2026-12-15

Requires Moodle 5.3, VR room 0.2.6 (`mod_vrroom` 2026120502) or later and `vrroomruntime_builtin` 2026120500 (composer:
`adamjenkins/moodle-mod_vrroom` `^0.2.6`), and the vrroom-companion stack 0.2.2 or later, unchanged. Presence and
let-throughs need VR room 0.2.8 and the stack 0.2.3; with older ones they stay off. No issue reports went into this
release.

### Added

- Presence receipts (feature `present1`): every join token carries the claim `receipts: true`; the browser
  (`transport_companion`) passes each receipt the companion sends to the new web service
  `vrroomruntime_companion_present` (`classes/external/present.php`, a write service with `mod/vrroom:view`). The
  service checks the receipt is HS256 signed with the shared secret, has audience `vrroom-moodle` and purpose `present`,
  lasts at most 120 s and is current. It must name the caller's own peer id and a room of this activity the caller may
  join now (the join service's access checks), and come with the caller's own attempt in progress in this activity.
  Each receipt is recorded once through `\mod_vrroom\local\live\presence`; a mod_vrroom without that class records
  nothing. New strings `errorpresenceattempt`, `errorpresencepeer`, `errorpresencereceipt`, `errorpresenceroom`.
  Tests: `tests/external/present_test.php` (including a cross-course receipt and another activity's attempt),
  `tests/local/token_service_test.php`, `tests/external/join_test.php`.
- House rules' let-throughs (feature `rule1`): every join token carries the claim `rules: true`. A companion that knows
  them lists `rule1` in that session's welcome, and `transport_companion` relays each let-through to the one person it
  names. An older companion lists nothing new (`hasFeature('rule1')` false). Test: `tests/js/syncprotocol.test.mjs`.

### Fixed

- The refusal tests sign a receipt without a claim really without it: `sign()` had put the default back, so the
  receipts meant to have no expiry or no audience were valid.

## [0.2.4] - 2026-12-11

Requires Moodle 5.3, VR room 0.2.6 (`mod_vrroom` 2026120502) or later and `vrroomruntime_builtin` 2026120500 (composer:
`adamjenkins/moodle-mod_vrroom` `^0.2.6`), and the vrroom-companion stack 0.2.2 or later; unchanged from 0.2.3. No issue
reports went into this release: the fixes came from the Marketplace round's own audit.

Checked on Moodle 5.3.2: PHPUnit (110 tests), Behat (2 scenarios), node tests (23), phpcs and phpdoc with no warnings,
phplint, phpcpd, validate, savepoints, ESLint, stylelint, and the upgrade from a plain stored secret on the test site.

### Security
- The secrets `secret` and `livekitsecret` are stored with `\core\encryption` (`setting_secret::write_setting()`,
  `get_setting()`; `config::read_secret()`); a plain value is read as it is (forced in `config.php`, or stored before
  the upgrade). `db/upgrade.php` 2026121100 encrypts stored plain values (`config::encrypt_stored_secrets()`). A value
  the site's key cannot decrypt counts as not set (`config::unreadable_secrets()`), with a warning on the settings
  page and the test page (string `errorsecretunreadable`). Test `settings_test::test_secrets_stored_encrypted` (failed
  first: the stored value was the plain secret), plus `test_upgrade_encrypts_plain_secrets`, `test_unreadable_secret`
  and `test_forced_plain_secret`. `$plugin->version` 2026121100.

### Fixed
- `testconnection.php` passes the addresses and the voice test token in `data-*` attributes; `js_call_amd()` gets the
  two element ids only. Long addresses raised core's "Too much data passed as arguments to js_call_amd" debugging
  (Behat `testconnection.feature`, second scenario, failed first on that message).
- The "Not run" badge is `bg-secondary text-dark` (white on Boost's light grey was below WCAG AA).
- The address settings get `max-width: 100%` (`styles.css`): the settings page was 546 px wide on a 390 px phone.

### Added
- Behat: `tests/behat/testconnection.feature` (the settings page with a secret saved, the test page) and the CI Behat
  step.

## [0.2.3] - 2026-12-06

Requires Moodle 5.3, VR room 0.2.6 (`mod_vrroom` 2026120502) or later and `vrroomruntime_builtin` 2026120500 (composer:
`adamjenkins/moodle-mod_vrroom` ^0.2.6). Companion server: vrroom-companion 0.2.2 (`welcome.features` fly1, poke1,
follow1, message1, moderate1, onetoone1, group1). `$plugin->version` 2026120600, `$plugin->release` 0.2.3. Known gaps: real voice audio, headsets and Firefox untested.

### Added
- Refused connections (vrroom-sync 0.2.2's challenge `refused`: `{minutes, total, reasons}`): parsed and checked by
  `connection_tester::refused()`, shown by `refused_summary()` on `testconnection.php` (line, scope note, a fix per
  reason group) and in the teachers' live room check (`preflight::check()`: a warning for signature, issuer, origin,
  expired and times; the line in the detail otherwise). An older companion: "not reported".
- The students' voice check: the web service `vrroomruntime_companion_voicecheck` hands out a LiveKit test token
  (`token_service::livekit_test_token()`, a throwaway room of one) once per Moodle session and at most
  `voicecheck::LIMIT` (3) an hour per user (`classes/local/voicecheck.php`). The transport runs the admin page's
  `checkVoice()` once per session (the result kept in session storage) and sends the voice event with reason
  `checkfailed` when it fails, unless the real voice room has connected. New strings `voicecheckfailed` and
  `voicecheckfailedshort`. `$plugin->version` 2026120500 (new service).
- Person menu (mod_vrroom's spec `SPEC-2026-12-05-person-menu-wire.md`): join token claims `moderate: true`
  (mod/vrroom:moderate), `teachermute: true` and `onetoone: false` (the activity's settings), each left out at its
  default; web service `vrroomruntime_companion_peers(cmid, peerids[])` (moderate, blocked, canmessage, messageurl for
  the caller; `local\peers` maps pseudonymous peer ids back to the users who may view the activity, and calls builtin's
  `room_manager::messaging()`); `runtime::user_of_peer()` for reports; transport `getPeerDetails(peerids)` and
  `setTalkCircle(peerids|null)` and `setOneToOnePartner(peerid|null)` (LiveKit `setTrackSubscriptionPermissions` and unsubscribing everyone else); close
  code 4412 'removed' (no retry, string `liveremoved`); refused reason 'removed' ("removed by a teacher", no fix step); the test page's line on enforced mute (the challenge's
  `livekitadmin`). Privacy texts name the moderate role, one-to-one messages, one-to-one and group talk partners and teacher
  actions; `livepeers:look`. Avatar looks in companion rooms: `vrroomruntime_companion_peers` returns appearance,
  picture and assets (builtin's `room_manager::appearances()`, the avatar_appearance hook), and the transport asks for
  them as people join (batched, 200 ms) and on each token refresh, and carries them on its peers (`peerupdated`), as
  the mesh does; test `peers_test::test_details_look` (failed first: no appearance key). With groups, the details are only of people in the viewer's groups (builtin's `allowed_groups()`) or with accessallgroups; test `test_details_scope` (failed first: another group's student was returned). Dependencies: mod_vrroom 2026120502, vrroomruntime_builtin 2026120500. `$plugin->version` 2026120501.
- `livekit-licences.txt`: each bundled package's licence file, written by `tools/build-livekit.sh`.

### Changed
- Moodle 5.3 only: `$plugin->requires` 2026100500 (5.3.0), `$plugin->supported` [503, 503]; composer
  `moodle/moodle` >=5.3 <5.4; camp listing. Moodle 5.2 is dropped.

- `tools/build-livekit.sh` drops the bundled packages' own `eslint-disable`/`eslint-enable` comments (reported as
  unused under the file's first-line disable) and fails if any remain; `tests/js/livekitbundle.test.mjs` checks the
  bundle and the licence file.

### Removed
- The unused strings `errorlivekitincomplete` and `notconfigured` (`tests/lang_test.php` checks that every string is
  used).

## [0.2.2] - 2026-12-01

### Changed
- Maturity: beta (`MATURITY_BETA`, was alpha). `$plugin->version` 2026120100, `$plugin->release` 0.2.2. Dependencies
  unchanged (`mod_vrroom` and `vrroomruntime_builtin` 2026112901).
- CI: each push to a branch has a run of its own (the commit's sha is the concurrency group), so a later commit no
  longer cancels a release commit's run.

### Fixed (release check, 2026-11-29)
- Privacy metadata names the `kind` and `present` claims the companion service and the others in a live room receive
  (`role` on `vrroomcompanion` and `livepeers`).
- The pseudonym salt is never made without its lock: when the lock is not had within 10 s, the stored salt is used, or
  the join fails with `locktimeout` (`config::salt()`).
- Reason comments on the five raw parameter types (`setting_baseurl`, `join` returns); GPL header in `styles.css`.

## [0.2.1] - 2026-11-29

### Changed
- The LiveKit client is the module `vrroomruntime_companion/livekit-lazy` (`amd/src/livekit-lazy.js`, built by
  `tools/build-livekit.sh`), which Moodle leaves out of `core/first.js`; `transport_companion` and
  `testconnection` import it by that name.
- Privacy: the field `actions` on the `vrroomcompanion` and `livepeers` locations.

### Added
- The join token's `present` claim (true only), set from `mod/vrroom:present` in `join`; the transport takes a
  peer's `present` from the server's `welcome` and `join` frames only. Browsers take a presenter's floor and
  questions record (`floor1`), slides and exhibits from such peers. A server without it leaves the claim unused.

## [0.2.0] - 2026-11-27

Requires `mod_vrroom` 2026112700 (0.2.0). The challenge keys `origin` and `limits` come from vrroom-sync 0.2.0; without them the origin and room-size checks are skipped.

### Added

- Transport: `welcome.features` is kept (cleaned list of up to 16 short names) and exposed as `capabilities.features`, `joinInfo().features` and `hasFeature()`; a `voice` event `{available, reason, message}` and `getVoiceState()`; state events carry a plain-language `message`.
- Failure reasons `sessionexpired`, `refused`, `servererror` and `mismatch`; after three protocol closes (4000) in a row, each within 30 s of its welcome, the transport leaves with `mismatch` instead of reconnecting.
- Connection test: settings check for mixed content; advice for HTTP 301/302/303/307/308, 404, 502/503/504 and cURL TLS, DNS, refused and timeout errors (`http_client` answers may carry `errno`); challenge features shown; skipped checks explained; a browser voice check with a short-lived LiveKit token for a throwaway room of one (`token_service::livekit_test_token()`).
- `pix/icon.svg`; `config::INSTALL_URL`, linked from the settings heading and the test page.
- Test results carry `fix` (steps from the strings `testfix_<kind>1…`) and `raw` (technical text) beside `detail`; `connection_tester::verdict()` and `fix_steps()`; the test page leads with the verdict and shows "What is wrong" and "What to do" columns.
- Launch block `noticeshort` (string `livenoticeshort`); the `voice` event also carries `brief` (string `voiceunreachableshort`) for the 3D view.
- `runtime::live_preflight()` for mod_vrroom's hook of the same name, built on `local\preflight`: the connection test run with 3 s timeouts, summarised as problem kinds and kept for 60 s in an ad-hoc application cache keyed on the settings; returns `{status: ok|warning|fail, headline, detail, fix[], link}`.
- Launch block `fallback {brief, message}` whenever the activity asks for companion live rooms (`access::wants_live()`); with the companion not set up, `available` is false and `reason` is `notconfigured`.
- Connection test: `connection_tester::service_info()` (the challenge answer's `features`, `origin`, `limits.peers` and `status.livekit`, cleaned), a failed check for `origin: 'refused'` (`originrefused`), `connection_tester::origin()`, a per-request timeout argument, and a `kind` key on every result.

### Changed

- `$plugin->version` 2026112700, `$plugin->release` 0.2.0; dependency `mod_vrroom` 2026112700; `composer.json` requires `adamjenkins/moodle-mod_vrroom` `^0.2`.
- `serverurl_desc`, the README and `curl_http_client` say that the teachers' live room check makes the server-side requests too, and that they skip the blocked-hosts list.
- Tests: `preflight_test`'s request counter is `count_request()` (PHPUnit's `count()` is final); `runtime_test` expects the launch block keys `fallback` and `reach` and the not-configured display name.
- While joining, close codes 4401/4410 (after the refresh) and 4403 now give `refused` instead of `notallowed`, 4000 gives `mismatch`, and 1000/1009/4429/unknown codes give `servererror` instead of `error`. Moodle's `requireloginerror`, `servicerequireslogin` and `invalidsesskey` give `sessionexpired`.
- The pseudonym salt is created under a lock and re-read from the database (audit finding VRC-2).
- Transport: a failed join with reason `full` carries the message `livefullsolo`. After the socket fails to connect (reason `network`), the browser fetches the companion's `/healthz` (`no-cors`, 4 s; `syncprotocol.healthUrl()`), and the failed event's message becomes `livefailsocket` (answered), `livefailblocked` (no answer, launch block `reach` is `ok`) or `livefailprobe` (no answer otherwise). The option `fetch` is for tests.
- Launch block `reach` (`preflight::reach()`): whether this site reached the companion at a check at most 15 minutes old, from the cache only.
- The connection test's results table carries `data-label` cells and stacks below 768 px (`styles.css`).
- `runtime::readiness()` is always ready, and `capabilities()` offers the site's room size even while not configured (voice only when configured). `get_display_name()` says "(not set up on this site)" while not configured.

## [0.1.2] - 2026-11-15

### Added

- `composer.json` (package `adamjenkins/moodle-vrroomruntime_companion`, type `moodle-vrroomruntime`, requiring `moodle/moodle` `>=5.2 <5.4` and `moodle/composer-installer` `^1.0`, plus `adamjenkins/moodle-mod_vrroom` `^0.1`) for installing from Packagist.

### Changed

- CI (`.github/workflows/ci.yml`) clones the public `mod_vrroom` repository without a token.

## [0.1.1] - 2026-10-11

### Added

- Camp listing screenshots with captions (`.camp/screenshots/`, `screenshots:` in `.camp/listing.yml`).
- `.gitattributes` with export-ignore rules (`.github`, `.gitattributes`, `.gitignore`, `.camp`,
  `tests`, `node_modules`), which camp's release workflow requires; v0.1.0 failed to publish to
  camp without it.

### Changed

- `$plugin->version` 2026101100, `$plugin->release` 0.1.1. No code changes.

## [0.1.0] - 2026-10-11

### Added

- camp registry listing (`.camp/listing.yml`) and release workflow
  (`.github/workflows/camp-release.yml`).
- Run mode `vrroomruntime_companion` (*Companion service*) for `mod_vrroom`: the built-in viewer with
  live rooms of up to 50 people through the vrroom-companion stack (`vrroom-sync` WebSocket service
  for presence, poses and states; LiveKit for voice).
- Web service `vrroomruntime_companion_join`: after the built-in live mode's access checks, returns
  a five-minute HS256 room token for `vrroom-sync` (signed with the shared secret) and, unless
  renewing, a LiveKit token allowing the microphone only (signed with the LiveKit API secret).
  Peer and room ids are HMAC pseudonyms over a per-site salt.
- Site settings: companion address, optional server-side address, shared secret, maximum people
  per room (2 to 50), LiveKit address, API key and API secret.
- Admin page *Test the companion connection*: settings, health, an HMAC challenge proving the
  service holds the shared secret, LiveKit health and API key; plus a WebSocket check from the
  administrator's browser.
- Browser transport `vrroomruntime_companion/transport_companion` for the built-in live controller,
  the wire-protocol module `syncprotocol`, and the vendored `livekit-client` bundle.
- Privacy metadata: the companion service, the LiveKit server and the other participants as
  external locations. No tables.
- GitHub Actions workflow (Moodle 5.3; PHP 8.3 + MariaDB 11.4, PHP 8.4 + PostgreSQL 17), installing
  `mod_vrroom` first.

### Changed

- `$plugin->supported` widened to `[502, 503]`.
