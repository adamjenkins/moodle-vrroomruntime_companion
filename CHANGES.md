# Changes

## Unreleased

- **Moodle 5.3 only.** Moodle 5.2 is no longer supported: the plugin now requires Moodle 5.3.0.
- **Two unused texts removed** from the English language file.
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
