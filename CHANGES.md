# Changes

## 0.2.1 (2026-11-29) — ALPHA

Needs mod_vrroom 0.2.1 and the vrroom-companion stack 0.2.1. Not yet tried in a headset, and voice through the
companion has not been tried with more than a few people.

For teachers

- **Lighter pages across the site.** The voice library (about 0.76 MB of JavaScript) is now loaded only when
  a live room connects through the companion, or the connection test runs, instead of on every page of the site.
  The privacy page now lists what the others in a live room see of you (your seat, a raised hand, a dance move,
  where you are walking to) and that the companion service passes it on.
- **Raised hands and the floor work through the companion.** In a live room the person you let speak to the whole
  room ("Give the floor") and the "Questions open" switch now work when the room runs through the companion
  service, as they do in small rooms. Moodle signs into each join who may present (the "Present in live rooms"
  capability), and the companion passes it on. Shared slides and exhibits use the same mark, so a teacher's slide
  changes and exhibit steps are followed through the companion too. Needs vrroom-sync with the same change.
