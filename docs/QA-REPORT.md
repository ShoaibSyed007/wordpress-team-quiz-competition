# TQC 1.0.0 — QA / Test Report

Environment: Local (WP, PHP 8.2.27, MySQL via Local), QSM 11.3.4. Fixtures are named `TQC-TEST*` and were removed after each run; the existing QSM quiz ("Al Mustafa Quiz") was never modified (MD5 comparison in the engine suite).

## Automated suites (`tests/integration`, run through WordPress)

| Suite | Result | Covers |
|---|---|---|
| `engine.php` | 121 / 121 | Full 2-round, 4-team game: allocation uniqueness, correct / incorrect / timeout, pause/resume, ties, min_score / combined / manual qualification, confirm, fresh round-2 questions, completion, idempotent submit, double-Next refused, late answer commits the timeout, no answer-key leakage in display payloads, QSM records untouched, duplicate / archive / delete, team-in-use protection |
| `rest-security.php` | 50 / 50 | Anonymous and subscriber denied on every manage/host route; display token valid / revoked / expired / other-competition / garbage; display token cannot drive or read host state; plain token never stored; public-results toggle; bad-token flood returns 429; admin REST actions |
| `admin-render.php` | 17 / 17 | Every admin page and tab renders with no PHP notice/warning (new, details, teams, rounds, live, results; draft and active states); no answer leakage in the allocation table |
| `shortcodes.php` | 16 / 16 | All five shortcodes as anonymous / admin / public-results on; missing and absent ids handled |
| `qsm-removed.php` | 5 / 5 | A live question removed from QSM is still served from its snapshot (display + host) |

## Real HTTP / concurrency (live site, authenticated REST)
* 10 parallel `submit` requests (distinct request ids, mixed correct/incorrect) on one turn: exactly **1 × 200, 9 × 409**, exactly one score row.
* 8 parallel `next` requests: exactly **1 advance**, 7 × 409; no team skipped.

## Browser checks (built-in browser)
* Projector screen via display token: renders, live-syncs, correct-answer overlay with points, ranked scoreboard, "Click to start" unlock overlay, Paused overlay, page refresh recovers state, 375 px mobile layout is single-column and legible.
* Page JS passes `node --check` for all five scripts.

## Defects found and fixed during QA
1. `create_token` returned the wrong id (read `insert_id` after the audit-log insert) → revoking a link hit the wrong row. Fixed; covered by the REST suite.
2. Polling a deleted / nonexistent competition re-created an orphan `game_state` row. Fixed (`poll` checks existence first).
3. "Correct!" result overlay showed through the "Paused" overlay on the projector. Fixed.
4. Earlier: `nocache()` crashed on `WP_Error`; a foreign shortcode in a question leaked through. Fixed with tests.

## NOT verified in a browser — please check on first use
* **Host panel UI (interactive).** The host panel needs a WordPress login and was not driven in a browser. Its REST endpoints, server-side rendering and JS syntax are verified; button wiring, the Submit→Correct/Incorrect flow, review/confirm screen and score-adjust dialog should be smoke-tested once by an administrator.
* Admin form submissions through `admin-post.php` (the dispatcher) were not exercised over HTTP; the pages and the underlying managers they call were.
* Admin media picker / QSM question-search widget (JS) and sound playback (autoplay unlock was displayed, audio not heard).
* Elementor is not installed: only shortcode output was verified.
* Tablet widths and multi-hour soak behaviour were not tested.

## Known design limits
* Synchronisation is REST polling (~1 s), not WebSockets.
* Sounds are synthesised via Web Audio (no audio files); browsers need one click to unlock them.
* `[tqc_competition_info]` (title, status, teams, round count — no scores) is always public.
* Display links are shown once at creation; lost links must be re-created.
