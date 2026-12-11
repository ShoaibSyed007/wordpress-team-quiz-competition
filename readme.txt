=== Team Quiz Competition (TQC) ===
Contributors: tqc
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.8.2
License: GPLv2 or later

Live, host-controlled team quiz competitions powered by the Quiz And Survey Master (QSM) question bank.

== Description ==
* Admin-created teams (no registration or login for teams); a single authorized host runs the game.
* Unlimited competitions with Draft > Ready > Active > Paused > Completed lifecycle, duplicate, archive, delete, history.
* Multi-round structure: questions per team, time limit, scoring override, qualification (top N / minimum score / combined / manual), tie handling with host confirmation.
* Persistent unique question allocation per round, pulled read-only from QSM; QSM data is never modified.
* Host panel: separate "Submit Answer" (host marks correct / incorrect) and "Move to Next Team" actions, server-authoritative timer with pause/resume.
* Read-only presentation screen for projector/TV with sounds, multimedia and live scoreboard.
* Shortcodes: [tqc_host_panel], [tqc_presentation id=""], [tqc_leaderboard id=""], [tqc_round_results id=""], [tqc_competition_info id=""].

== Installation ==
1. Make sure Quiz And Survey Master is installed and has questions.
2. Upload the ZIP via Plugins > Add New > Upload, then activate.
3. Open Team Quiz in the admin menu. See docs/USER-GUIDE.md for the full workflow.

== Uninstall ==
Deactivating keeps all data. Deleting the plugin removes data only if "Delete all data on uninstall" is enabled in Team Quiz > Settings.

== Changelog ==
= 1.8.2 =
* Publishing results now applies the round rules (for example top 5) to teams the host did not tick.
* Results, scoreboard and final screens fit the screen with many teams.

= 1.8.1 =
* Each round can set its own general audience frequency (after every 4, 5, 6 ... questions); blank uses the competition's, 0 turns it off for that round.

= 1.8.0 =
* General audience questions: tick a box on the competition, pick the QSM category and how often (default after every 6 team questions). They are drawn only from that category, shown with a General Audience tag, and score nobody. The category is never given to teams.

= 1.7.0 =
* Option timing is set per competition in the backend: seconds before option A appears (default 5) and the gap between options (default 3). The turn clock still starts after the last option.

= 1.6.2 =
* Host panel: a Live quiz link bar at the top (copy, open, or create the link with one click).

= 1.6.1 =
* Two extra logos on the presentation screen header (left and right), uploaded in Team Quiz > Settings, scaled to fit without stretching.

= 1.6.0 =
* Presentation screen redesigned to match the approved poster: header with title/round/LIVE, emblem and buttons, Bismillah; team strip with a mm:ss clock ring; gold Turn/Question tag; hexagon A-D option pills; Participating Teams panel with star avatars and Total Teams; lanterns and a lit mosque skyline.
* Answer options appear 3 s apart, and the turn clock starts only after the last option is on screen (filter tqc_option_delay).

= 1.5.0 =
* Answer options appear one by one, 1.5 s apart (filter tqc_option_delay).
* Bismillah and logo share one line; team names always show in full.
* The standalone live screen fits the display with no scrolling: text is sized from the screen and shrinks for long questions.

= 1.4.0 =
* Re-run a round (and the rounds after it) or the whole competition any number of times, with the same or new questions. Earlier runs are saved under Previous runs.

= 1.3.1 =
* A permanent, copyable Live quiz link on every competition (opt-in, read-only, can be turned off).

= 1.3.0 =
* New Islamic design for the presentation screen: Bismillah header, mihrab-arch question card, eight-pointed-star badges and timer frame, hanging lanterns, mosque skyline, ring countdown, a blessing on correct answers, and a more readable, better aligned layout.

= 1.2.4 =
* After a wrong answer or a timeout, the result screen also shows the correct answer.

= 1.2.3 =
* Urdu text uses Jameel Noori Nastaleeq (installed font, or drop JameelNooriNastaleeq.woff2/.ttf into assets/fonts/), with taller line spacing for Nastaliq. English text is unchanged.

= 1.2.2 =
* Correct answer: confetti and star celebration on the presentation screen, a louder fanfare with applause, and a louder master volume for every sound (compressed so it stays clean).

= 1.2.1 =
* Presentation screen: audible countdown (a tick every second, a brighter tick in the last 10 s, a beep in the last 5 s), an Islamic emerald-and-gold theme with a star pattern, and larger text.

= 1.2.0 =
* New: question-category filtering. A competition (and optionally each round) can draw from All categories, one category or several, read live from QSM. Filtering happens before the random draw, on the server; a round that has started keeps the categories it started with; clear warnings and eligible-question counts in the admin.

= 1.1.0 =
* Start Competition no longer starts a round: the host picks a round from the Host Panel.
* Independent rounds: name, QSM quiz, participating teams, Start / End / View results / Publish.
* No question is ever reused across rounds of a competition; one QSM quiz per regular round.
* Round results stay private after End Round; manual Qualify / Disqualify until Publish Round Results.
* Exact-score tie detection, Reserve Teams list and Reserve Quizzes with their own QSM quiz.
* Live screen: round-ended, official results (qualified / disqualified / reserve) and reserve quiz states.
* Scores are hidden on the public live screen by default (new setting "Show live scoreboard").
* Fix: REST calls on sites using plain permalinks (?rest_route=).
* Database schema v2, migrated automatically.
= 1.0.0 =
Initial release.
