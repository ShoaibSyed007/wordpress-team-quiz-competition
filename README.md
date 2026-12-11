# WordPress Team Quiz Competition (TQC)

A feature-rich WordPress plugin for organizing and managing live team-based quiz competitions, integrated with the existing **Quiz and Survey Master (QSM)** question bank.

TQC transforms your WordPress website into a live quiz competition platform where administrators can manage teams, organize multiple rounds, allocate unique questions, control gameplay, calculate scores, and display synchronized results on a presentation screen.

## Features

- **Competition Management:** Create and manage multiple competitions with configurable rounds and settings.
- **Team Management:** Add, edit, remove, and organize unlimited teams without requiring participant registration.
- **QSM Integration:** Use your existing QSM question bank without duplicating or modifying original questions.
- **Category-Based Filtering:** Allocate questions from selected categories, such as Male and Female, for separate competitions.
- **Unique Question Allocation:** Assign different questions to teams within each round.
- **Round Management:** Configure question counts, timers, scoring rules, and qualification criteria.
- **Live Host Control Panel:** Control gameplay and manually validate correct or incorrect answers.
- **Team Rotation:** Automatically advance between participating teams.
- **Countdown Timer:** Manage question timing with start, pause, resume, and timeout controls.
- **Multimedia Questions:** Support images, audio, and video.
- **Automated Scoring:** Calculate team scores and maintain competition rankings.
- **Qualification and Elimination:** Manage advancing teams and subsequent rounds.
- **Live Presentation Screen:** Display questions, active teams, timers, feedback, and scores on a separate screen.
- **Live Synchronization:** Keep the host panel and presentation screen synchronized.
- **Sound Effects:** Provide correct-answer, incorrect-answer, and timeout audio feedback.
- **Leaderboards:** Display round results and final competition rankings.
- **Elementor Compatibility:** Use dedicated shortcodes inside Elementor and standard WordPress pages.
- **Competition Recovery:** Preserve game state and allocations across browser refreshes and temporary network interruptions.

## Technology

- WordPress
- PHP
- MySQL / MariaDB
- JavaScript
- WordPress REST API
- Quiz and Survey Master (QSM)
- Elementor compatibility

## Installation

1. Download the plugin ZIP from the Releases section.
2. Open your WordPress dashboard.
3. Navigate to Plugins → Add New Plugin → Upload Plugin.
4. Upload and activate the plugin.
5. Ensure Quiz and Survey Master (QSM) is installed and activated.
6. Configure your competitions, teams, rounds, and question categories.

## Shortcodes

The plugin provides dedicated shortcodes for embedding its frontend interfaces:

- `[tqc_host_panel]` — Host control panel.
- `[tqc_presentation id="123"]` — Live presentation screen.
- `[tqc_leaderboard id="123"]` — Competition leaderboard.
- `[tqc_round_results id="123"]` — Round results.
- `[tqc_competition_info id="123"]` — Competition information.

## Project Status

Development status: live

This project is designed to provide a flexible and extensible team quiz competition system for educational institutions, organizations, community events, and live quiz competitions.

## Requirements

- WordPress
- Compatible PHP and MySQL/MariaDB versions
- Quiz and Survey Master (QSM)

## License

