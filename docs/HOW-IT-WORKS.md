# Team Quiz Competition (TQC) — How It Works

## 1. Overview
TQC runs live, host-controlled team quiz competitions using questions from your existing QSM question bank. Teams are created by an admin (no registration or login). One authorized host runs the game; a read-only presentation screen shows it to the audience. QSM is only read, never modified.

Roles
| Role | Capability | Can do |
|---|---|---|
| Admin | `tqc_manage` | Teams, competitions, rounds, allocation, links, settings |
| Host | `tqc_host` | Run the live game (administrators have both) |
| Audience | display token | Watch the projector screen (read-only) |

## 2. Competition lifecycle
`Draft → Ready → Active ⇄ Paused → Completed`
* Draft: everything editable. Ready: validated and waiting. Active/Paused: live. Completed: frozen, kept as history.
* Competitions can be duplicated, archived and (when not live) deleted by typing the title.

## 3. Setup (admin)
1. **Teams** — name, colour, logo.
2. **Competition** — title, description, logo, start date, number of rounds, default seconds per question, default scoring, QSM question pool (quizzes, categories, question types).
3. **Teams tab** — choose teams and their turn order.
4. **Rounds & Questions tab** — per round: questions per team, seconds, scoring override, qualification rule, tie-break rule, optional pool override.
5. **Allocate questions** — see section 4.
6. **Live & Links tab** — Mark Ready, create a display link, Start.

Scoring: points for correct, penalty for incorrect, timeout points, optional bonus; a round can override the competition defaults.

Qualification modes: Top N, Minimum score, Minimum score AND Top N, or Manual (host chooses). Ranking can use this round only or the cumulative total.

## 4. Question allocation
* The plugin counts needed questions (teams × questions per team) against eligible QSM questions and shows any shortage. A shortage blocks the round.
* Questions are drawn with a stored random seed; each is used **once per round**, and earlier rounds' questions are excluded from later ones.
* Each allocation stores a snapshot (public part for display, host-only part with the answer). A live game therefore survives QSM edits, deletion or deactivation.
* Before a round starts, any single question can be replaced (by QSM ID or search) or the whole round re-drawn.
* Unsupported question types are excluded; text-style types are shown to the host for manual judging.

## 5. Running the game (host panel)
Open **Team Quiz → Host Panel** or use `[tqc_host_panel]`.

Per turn:
1. Active team, question, media and countdown are shown; the host also sees the correct answer.
2. **Submit Answer** — host marks Correct or Incorrect. The host's decision is final; QSM's key never overrides it.
3. **Move to Next Team** — a separate action that advances to the next turn.
4. The host can pause/resume the timer or the whole competition, and apply manual score adjustments (a reason is required and logged).

Rules enforced on the server for every request:
* A turn can be answered once; a timeout and an answer can never both finalize it.
* A late answer after the deadline records the timeout.
* "Next" is refused until the turn is resolved, and double clicks or parallel requests are rejected (idempotent request IDs, unique database keys, a per-competition lock).
* Timer: the server stores the absolute deadline (epoch ms). Pause stores remaining time; resume sets a new deadline. Refreshing any screen restores the exact state.

## 6. Between rounds and finishing
When the last turn of a round ends, the panel shows the round review (ranks, points, correct/incorrect/timeouts).
* If teams tie across the qualification cut-off, the host must choose who advances — never automatic.
* **Confirm** validates the selection, freezes the results and auto-allocates the next round for qualified teams only.
* The last round does not eliminate teams; confirming it completes the competition.
* Final leaderboard and winner appear in Results & History and on the screen.

## 7. Presentation screen
* URL: `/?tqc_screen=ID&tqc_token=TOKEN` (standalone page, no theme, noindex) or `[tqc_presentation id="ID" token="TOKEN"]`.
* Tokens are shown once, expire (12 h – 30 days), can be revoked, and are stored only as an HMAC hash.
* Shows current team, question, images/audio/video, countdown, correct/incorrect overlay with points, scoreboard, pause and round-review views.
* Sounds are synthesised in the browser; one click ("Click to start the show") unlocks audio and full-screen.
* It never receives answers or host data.

## 8. Synchronisation
Screens poll REST about once a second. Every change bumps a `version`; a poll that sends the current version gets a tiny "unchanged" reply. Older responses are ignored, failures back off and retry, and the screen recovers automatically after a network drop or refresh.

## 9. Scoring and audit
* Every point change is a row in a score ledger, unique per turn and kind; totals are computed server-side.
* An event log records starts, pauses, answers, timeouts, allocations, replacements, score changes, confirmations and token actions (with user and time). Results & History shows it.

## 10. Shortcodes
| Shortcode | Shows | Access |
|---|---|---|
| `[tqc_host_panel]` | Live host controls | `tqc_host` users |
| `[tqc_presentation id token]` | Projector screen | Valid token or admin |
| `[tqc_leaderboard id]` | Live scoreboard | Public only if enabled on the competition |
| `[tqc_round_results id round]` | Confirmed round results | Same |
| `[tqc_competition_info id]` | Title, status, teams, round count | Always public (no scores) |

## 11. Data and security
* 11 custom `tqc_` tables (competitions, teams, competition_teams, rounds, question_allocations, turns, answers, scores, game_state, events, tokens) created with `dbDelta`, versioned migrations.
* Cookie + REST nonce for admin/host; capability checks on every route; transient rate limits on display requests; input sanitised and output escaped.
* Deactivation keeps all data. Deleting the plugin removes data only if "Delete all data on uninstall" is ticked in Settings.

## 12. Limits
Polling (not WebSockets), synthesised sounds, display links shown once, and the host panel's interactive UI should be smoke-tested once after install (see QA-REPORT.md).

## 13. Version 1.1: rounds, published results and reserve quizzes
- **Schema v2** (automatic migration): `tqc_rounds` gains `kind` (`regular` | `reserve`), `parent_round_id`, `qsm_quiz_id`, `team_ids`, `decisions` and `published_at`. Rounds confirmed in 1.0 are marked published.
- **Round life cycle**: draft → allocated → active → review (ended, results private) → completed + `published_at` (published). Phases: idle → turn → round_review → results.
- **Start Competition** only activates the competition (phase idle). The host starts any startable round; one live round at a time; a regular round needs the previous one published.
- **Questions**: a round with a QSM quiz draws only from that quiz, and never a question already allocated in the same competition. One QSM quiz cannot back two regular rounds; reserve quizzes must use a quiz no regular round uses.
- **Results**: `TQC_Qualification_Engine::results()` adds exact-score `tie_groups`. `publish()` freezes the results (qualified / disqualified / reserve), sets team status (disqualified → eliminated) and logs `results_published`.
- **Reserve quiz**: a round with `kind = reserve` and `parent_round_id`, containing only tied teams of the parent. It reuses the turn engine and live screen, has its own private results and publishing, and its points are excluded from the main standings.
- **Privacy**: the public state carries `round_results` only after publishing (names and logos, no scores), and scores only when "Show live scoreboard" is on, the host shows the scoreboard, or the competition is complete. `GET /rounds/{id}/results` returns 403 for unpublished rounds to anyone but hosts and managers.
- **New REST routes** (all nonce + capability checked): `POST /rounds/{id}/setup`, `/end`, `/decisions`, `/publish`, `/reserve`; `GET /qsm/quizzes`.
