# Changes

## 0.2.5 (2026-12-15) — BETA

Needs Moodle 5.3, VR room 0.2.6 (2026120502) or later with its vrroomruntime_builtin 2026120500, and the
vrroom-companion stack 0.2.2 or later. The two new features below need VR room 0.2.8 and the vrroom-companion stack
0.2.3; with older ones they stay off and nothing else changes. No issues or pull requests since 0.2.4, so no reporters
to credit.

Known gaps: voice through the companion has been tried without real audio only (no LiveKit server in the tests), and
not in a headset or in Firefox.

- **Presence in companion live rooms.** A companion that supports it (vrroom-companion 0.2.3, feature `present1`)
  gives each student's browser a signed presence receipt every 30 seconds. The new web service
  `vrroomruntime_companion_present` records in the student's attempt (VR room's presence record) that they were in that
  live room at that time. Moodle takes a receipt only when it was signed with this site's
  shared secret, is meant for Moodle, is current and short-lived, and names the caller's own place in a room of this
  activity they may join now. It must also come with their own attempt in progress there, and each receipt counts
  once. Presence never rests on what the browser says.
- **House rules' let-throughs in companion rooms.** Join tokens now ask the companion for house rules' let-throughs
  (feature `rule1`). A companion that supports them relays a let-through only to the one person it names, as the
  built-in mesh does, so a student at a role-play place can let a classmate past a house rule in a companion room
  too.
- **Fixed: tests of refused receipts.** The tests of a receipt with no expiry or no audience really sign one without
  it. Before, the signing helper put the default back, so those receipts were valid and the tests proved nothing.
