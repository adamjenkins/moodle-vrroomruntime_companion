# Changes

## 0.2.4 (2026-12-11) — BETA

Needs Moodle 5.3, VR room 0.2.6 (2026120502) or later with its vrroomruntime_builtin 2026120500, and the
vrroom-companion stack 0.2.2 or later. Unchanged from 0.2.3.

Known gaps: voice through the companion has been tried without real audio only (no LiveKit server in the tests), and
not in a headset or in Firefox.

- **Secrets stored encrypted.** The companion's shared secret and the LiveKit API secret are now stored encrypted with
  the site's key, so a copy of the database alone does not give them away. Secrets saved before are encrypted by the
  upgrade and keep working. If the site's key is lost or replaced, the settings page and the connection test say so,
  and the secrets must be entered again.
- **Settings page on a phone.** The address fields no longer make the page wider than the screen.
- **Connection test.** The "Not run" label is easier to read (dark text on grey), and very long addresses no longer
  cause a developer warning on the page.

## 0.2.3 (2026-12-06) — BETA

Needs Moodle 5.3, VR room 0.2.6 (2026120502) or later with its vrroomruntime_builtin 2026120500, and the
vrroom-companion stack 0.2.2 (its room service offers the features fly1, poke1, follow1, message1, moderate1,
onetoone1 and group1).

Known gaps: voice through the companion has been tried without real audio only (no LiveKit server in the tests), and
not in a headset or in Firefox.

- **Moodle 5.3 only.** Moodle 5.2 is no longer supported: the plugin now requires Moodle 5.3.0.
- **Two unused texts removed** from the English language file.
- **Refused connections.** The connection test page, and the live room check teachers see before a session, now say
  how many people the companion service turned away in the last hour and why, for example "Refused in the last hour:
  12 (wrong secret 10, site not allowed 2)", with what to do about each reason. The teachers' check warns when a reason
  points to a setting. A companion older than 0.2.2 does not report this, and the page says so.
- **Students learn when voice cannot reach them.** When a student joins a live room with voice, their browser checks
  once per login that it can reach the voice server. If it cannot (a school network that blocks it, for example), the
  room says plainly that voice will not reach them there. Moodle hands out at most 3 of these checks an hour to a
  person.
- **The person menu in companion rooms** (with VR room's person menu). Click a person to mute them for yourself,
  hear them clearly, message them in Moodle, report them, or invite them to a one-to-one talk; teachers can bring
  everyone to them, mute or remove a person. Moodle tells each browser whom it may message and whom it blocked; the
  companion service never learns who anyone is. Someone a teacher removed is told "A teacher removed you from this live
  room." One-to-one talks and group talks at a teacher's talk orb are enforced by the voice server: nobody
  outside can listen in. The connection test says whether a teacher's mute is enforced by the voice server (it needs the companion's LiveKit admin settings).
  Needs VR room 0.2.6 (2026120502) or later and the vrroom-companion stack 0.2.2.
- **Dressed avatars in companion rooms.** People in a companion live room now see each other's avatars as each person
  dressed them in VR avatar, with their profile picture where shown, as in rooms without the companion. Before, every
  avatar there was a plain mannequin.
- **Licence texts of the bundled voice library.** The LiveKit client and the packages bundled with it now ship with
  their licence texts, in `livekit-licences.txt`.

## 0.2.2 (2026-12-01) — BETA

Needs mod_vrroom 0.2.1 and the vrroom-companion stack 0.2.1, as 0.2.1 did. Not yet tried in a headset, and voice through
the companion has not been tried with more than a few people.

- **Maturity: beta.** The plugin is now marked beta instead of alpha.
- **Privacy page.** It now also says that the companion service and the others in a live room learn whether you are
  taking part or previewing the room as a teacher, and whether you may present on its screens.
- **A rare first-join problem fixed.** On a new site, if two people joined a live room at the very same moment while
  Moodle's lock service was stuck, each could get a differently named room for a few minutes. Now, if the lock can't be
  had, the join uses the room name already made, or fails with a message, instead of making a second one.
