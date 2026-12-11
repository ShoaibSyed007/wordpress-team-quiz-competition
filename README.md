# Team Quiz Competition (TQC)

Run live, host-controlled team quiz competitions from WordPress, using the question bank you already have in **Quiz And Survey Master (QSM)**.

Teams are created by the admin and never need to register or log in. One authorized host runs the game from a control panel while a separate presentation screen shows the questions, timer, feedback and scores to the audience.

**Version:** 1.8.2 · **Requires:** WordPress 6.0+, PHP 7.4+, Quiz And Survey Master · **License:** GPL-2.0-or-later

## Features

**Competitions and teams**
- Unlimited competitions with a Draft → Ready → Active → Paused → Completed lifecycle; duplicate, archive, delete and keep history.
- Add, edit and remove teams freely. No participant accounts.

**Questions (from QSM)**
- Questions are read from QSM and never modified or duplicated.
- Filter by QSM category (for example separate male and female competitions).
- Unique questions are allocated to each team per round, and the allocation is saved so it survives a refresh.
- Images, audio and video in questions are supported.

**Rounds, scoring and qualification**
- Per round: questions per team, time limit and a scoring override.
- Qualification by **Top N**, **minimum score**, **both combined**, or **manual** selection by the host.
- Teams outside the cut-off are marked disqualified, and teams tied at the cut-off go to a **reserve** list for the host to decide.
- If the host publishes results without choosing every team, the round's rule decides the rest.

**Live game**
- Host panel with separate **Submit Answer** (host marks correct or incorrect) and **Move to Next Team** actions.
- Server-authoritative countdown timer with start, pause, resume and timeout.
- Automatic team rotation and automatic scoring.
- Game state is kept across browser refreshes and short network drops.

**Presentation screen**
- Read-only screen for a projector or TV: question, active team, timer, correct/incorrect feedback and a live scoreboard.
- Sound effects for correct, incorrect and timeout.
- Round announcement, scoreboard and final screens that fit on one screen.
- Works inside Elementor and normal WordPress pages.

## Installation

1. Install and activate **Quiz And Survey Master**, and create your questions there.
2. Download the latest plugin ZIP from the [Releases](../../releases) page, or zip the plugin files in a folder named `team-quiz-competition`.
3. In WordPress go to **Plugins → Add New Plugin → Upload Plugin**, upload the ZIP and activate it.
4. Open **Team Quiz Competition** in the admin menu and create a competition, its teams and its rounds.
5. Add the shortcodes below to two pages: one for the host, one for the screen.

## Shortcodes

| Shortcode | Purpose |
|---|---|
| `[tqc_host_panel]` | Host control panel (restricted to authorized users) |
| `[tqc_presentation id="123"]` | Live presentation screen |
| `[tqc_leaderboard id="123"]` | Competition leaderboard |
| `[tqc_round_results id="123"]` | Round results |
| `[tqc_competition_info id="123"]` | Competition information |

Replace `123` with the competition's ID.

## Documentation

- [User guide](docs/USER-GUIDE.md): setting up and running a competition.
- [How it works](docs/HOW-IT-WORKS.md): the game flow and the rules behind it.
- [QA report](docs/QA-REPORT.md): what has been checked.

## Repository layout

```
team-quiz-competition.php   plugin entry point
includes/                   game logic: rounds, scoring, qualification, timer, REST API
admin/                      admin screens
frontend/                   shortcodes: host panel, presentation, leaderboard
assets/                     CSS, JavaScript, sounds and fonts
docs/                       user guide and notes
```

## Contributing

Issues and pull requests are welcome. Please describe what you changed and how you tested it. Keep changes to WordPress coding standards, and never write to QSM's own tables.

## License

Copyright (C) 2026 Team Quiz Competition contributors.

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version. It is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY. See the [LICENSE](LICENSE) file for the full text.

The plugin is released under GPL-2.0-or-later, as WordPress plugins are, and this matches the license named in the plugin header and `readme.txt`.
