<?php
/**
 * [tqc_host_panel] - the live control panel. Requires a logged-in user with the tqc_host capability.
 * Teams never log in; only the host does. All calls carry the REST nonce.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Host_Panel {

	private static function i18n() {
		$keys = array(
			'error' => 'Something went wrong.', 'started' => 'Competition started.', 'paused' => 'Paused.', 'resumed' => 'Resumed.', 'completed' => 'Competition completed.',
			'confirm_complete' => 'Complete the competition and show the final leaderboard?', 'confirm_force' => 'End the competition now anyway? Unfinished rounds will be frozen as they are.',
			'round_started' => 'Round started.', 'allocated' => 'Questions allocated.', 'marked_correct' => 'Marked correct', 'marked_incorrect' => 'Marked incorrect',
			'round_confirmed' => 'Round confirmed.', 'next_alloc_ok' => 'Fresh questions allocated for the next round.', 'next_alloc_fail' => 'Next round could not be allocated: ',
			's_draft' => 'Draft', 's_ready' => 'Ready', 's_active' => 'Active', 's_paused' => 'Paused', 's_completed' => 'Completed',
			'offline' => 'Offline - retrying', 'session' => 'Session expired', 'choose' => 'Choose competition', 'competition' => 'Competition', 'start' => 'Start competition',
			'is_draft' => 'This competition is still a draft. Mark it Ready in the admin area first.', 'need_alloc' => 'Allocate questions for Round 1 in the admin area, then start.',
			'pause' => 'Pause competition', 'resume' => 'Resume competition', 'start_round' => 'Start', 'allocate' => 'Allocate questions for', 'needs_alloc' => 'needs a question allocation (administrator).',
			'all_done' => 'All rounds are complete. Finish the competition to show the final leaderboard.', 'complete' => 'Complete competition', 'host_only' => 'Host only',
			'correct_is' => 'QSM answer key:', 'accepted' => 'Accepted answers:', 'hint' => 'Hint:', 'info' => 'Answer info:', 'source_missing' => 'The QSM source question is unavailable; the saved snapshot is being used.',
			'note_manual' => 'Your decision is final; the QSM key is only a reference.', 'review_msg' => 'Round finished. Review the results below, then confirm.', 'finished' => 'The competition is complete.',
			'no_turn' => 'No turn is active.', 'question' => 'Question', 'turn' => 'Turn', 'pending_msg' => 'Turn is ready. Start it when the team is ready.', 'actions' => 'Turn actions',
			'start_turn' => 'Start turn', 'decide' => 'Host decision:', 'correct' => 'Correct', 'incorrect' => 'Incorrect', 'cancel' => 'Cancel', 'submit' => 'Submit Answer', 'next' => 'Move to Next Team',
			'next_hint' => 'Resolve the turn first (submit an answer or wait for the timeout).', 'timer_pause' => 'Pause timer', 'timer_resume' => 'Resume timer',
			'live_link' => 'Live quiz link', 'copy_link' => 'Copy link', 'copied' => 'Copied', 'open_live' => 'Open live screen', 'live_link_off' => 'Create one permanent link anyone can open to watch the live quiz.', 'live_link_create' => 'Create live quiz link', 'round_results' => 'Round results', 'tie_msg' => 'Tie at the cut-off. Tick the clear qualifiers plus exactly', 'tie_msg2' => 'of the tied teams.', 'manual_msg' => 'Select the qualifying teams manually.',
			'auto_msg' => 'Qualification by rules', 'team' => 'Team', 'score' => 'Score', 'outcome' => 'Outcome', 'qualified' => 'Qualified', 'eliminated' => 'Eliminated', 'tied' => 'Tied', 'undecided' => 'Host decides',
			'confirm_round' => 'Confirm results & qualification', 'scoreboard' => 'Scoreboard', 'progress' => 'Round progress', 'none_yet' => 'No turns yet.', 'adjust' => 'Manual score adjustment',
			'adjust_na' => 'Available while the competition is active or paused.', 'points' => 'Points', 'reason' => 'Reason (required, audit logged)', 'apply' => 'Apply', 'adjust_invalid' => 'Enter points and a reason.',
			'adjusted' => 'Score adjusted.', 'display' => 'Presentation screen', 'show_auto' => 'Auto', 'show_board' => 'Show scoreboard', 'make_link' => 'Create display link', 'link' => 'Display link', 'open' => 'Open',
			'link_note' => 'Shown once. Valid 72 hours. Read-only. Revoke it from the admin area.', 'timeup' => "Time's up", 'session_expired' => 'Your session has expired or you are not allowed to host. Reload the page and log in again.',
			'offline_msg' => 'Connection lost. The competition keeps running on the server; reconnecting...', 'no_comp' => 'No competitions yet. Create one in the admin area.',
		);
		$out = array();
		foreach ( $keys as $k => $v ) {
			$out[ $k ] = __( $v, 'tqc' ); // phpcs:ignore WordPress.WP.I18n
		}
		// v1.1 strings: literal calls so they can be extracted for translation.
		$out = array_merge(
			$out,
			array(
				'add_round' => __( 'Add round', 'tqc' ),
				'available' => __( 'available', 'tqc' ),
				'choose_quiz' => __( 'Choose a QSM quiz', 'tqc' ),
				'choose_round' => __( 'The competition is live. Choose a round below and start it when you are ready.', 'tqc' ),
				'close_setup' => __( 'Close setup', 'tqc' ),
				'confirm_delete_round' => __( 'Delete this round? It has not been played.', 'tqc' ),
				'confirm_end_round' => __( 'End this round now? Unplayed turns get no points and the question disappears from the live screen.', 'tqc' ),
				'confirm_publish' => __( 'Publish these results? The qualified and disqualified teams will appear on the live screen.', 'tqc' ),
				'decision' => __( 'Decision', 'tqc' ),
				'decisions_saved' => __( 'Decisions saved (not published).', 'tqc' ),
				'delete' => __( 'Delete', 'tqc' ),
				'disqualified' => __( 'Disqualified', 'tqc' ),
				'disqualify' => __( 'Disqualify', 'tqc' ),
				'end_round' => __( 'End', 'tqc' ),
				'final_score' => __( 'Final score', 'tqc' ),
				'need_round' => __( 'Create at least one round first.', 'tqc' ),
				'needed' => __( 'needed', 'tqc' ),
				'no_ties' => __( 'No equal final marks: no reserve quiz is needed.', 'tqc' ),
				'orig_round' => __( 'Original round', 'tqc' ),
				'orig_score' => __( 'Original score', 'tqc' ),
				'private_results' => __( 'Results (private)', 'tqc' ),
				'pts' => __( 'pts', 'tqc' ),
				'publish' => __( 'Publish Round Results', 'tqc' ),
				'published' => __( 'Results published to the live screen.', 'tqc' ),
				'q_per_team' => __( 'Questions per team', 'tqc' ),
				'qsm_quiz' => __( 'QSM quiz', 'tqc' ),
				'qualify' => __( 'Qualify', 'tqc' ),
				'questions' => __( 'questions', 'tqc' ),
				'reserve' => __( 'Reserve (tie)', 'tqc' ),
				'reserve_created' => __( 'Reserve quiz created.', 'tqc' ),
				'reserve_msg' => __( 'Teams with exactly equal final marks. Nobody is qualified or eliminated automatically: run a reserve quiz for a tie group, or decide directly in the results above.', 'tqc' ),
				'reserve_quiz' => __( 'Reserve quiz', 'tqc' ),
				'reserve_quiz_sel' => __( 'Reserve QSM quiz', 'tqc' ),
				'reserve_team' => __( 'Reserve team', 'tqc' ),
				'reserve_teams' => __( 'Reserve teams', 'tqc' ),
				'reserve_teams_sel' => __( 'Tied teams in this reserve quiz', 'tqc' ),
				'reserve_two' => __( 'Select at least two tied teams.', 'tqc' ),
				'results_closed_msg' => __( 'This round was closed without publishing.', 'tqc' ),
				'results_private_msg' => __( 'Only you can see these results. The round rules are already ticked; change any team before publishing. Teams tied at the cut-off can be left for a reserve quiz.', 'tqc' ),
				'results_published_msg' => __( 'Published. These decisions are shown on the live screen and kept in the history.', 'tqc' ),
				'round_added' => __( 'Round added. Set its quiz and teams below.', 'tqc' ),
				'round_deleted' => __( 'Round deleted.', 'tqc' ),
				'round_ended' => __( 'Round ended. Its results are private until you publish them.', 'tqc' ),
				'round_name' => __( 'Round name', 'tqc' ),
				'round_running' => __( 'Another round is live.', 'tqc' ),
				'round_saved' => __( 'Round saved.', 'tqc' ),
				'rounds' => __( 'Rounds', 'tqc' ),
				'rounds_draft' => __( 'Rounds can be prepared here; they can be started once the competition is started.', 'tqc' ),
				'rs_active' => __( 'Live', 'tqc' ),
				'rs_allocated' => __( 'Questions ready', 'tqc' ),
				'rs_closed' => __( 'Closed', 'tqc' ),
				'rs_draft' => __( 'Not started', 'tqc' ),
				'rs_published' => __( 'Results published', 'tqc' ),
				'rs_review' => __( 'Ended · results private', 'tqc' ),
				'save_decisions' => __( 'Save decisions', 'tqc' ),
				'save_round' => __( 'Save round', 'tqc' ),
				'seconds' => __( 'Seconds per question', 'tqc' ),
				'select_qualified' => __( 'Select qualified teams', 'tqc' ),
				'setup' => __( 'Set up quiz & teams', 'tqc' ),
				'shortage' => __( 'Not enough unused questions in this quiz:', 'tqc' ),
				'start_reserve' => __( 'Start Reserve Quiz', 'tqc' ),
				'team_sel' => __( 'Participating teams (include / exclude)', 'tqc' ),
				'teams' => __( 'teams', 'tqc' ),
				'tie' => __( 'Tie', 'tqc' ),
				'tie_status' => __( 'Tie status', 'tqc' ),
				'ties_found' => __( 'Equal final marks detected:', 'tqc' ),
				'ties_hint' => __( 'See Reserve Teams below.', 'tqc' ),
				'total_marks' => __( 'Total marks', 'tqc' ),
				'ts_ended' => __( 'Reserve quiz ended', 'tqc' ),
				'ts_live' => __( 'Reserve quiz live', 'tqc' ),
				'ts_resolved' => __( 'Resolved', 'tqc' ),
				'ts_scheduled' => __( 'Reserve quiz prepared', 'tqc' ),
				'ts_tied' => __( 'Tied · no reserve quiz yet', 'tqc' ),
				'view_results' => __( 'View results', 'tqc' ),
			)
		);
		return $out;
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tqc_host_panel' );
		if ( ! is_user_logged_in() ) {
			$link = wp_login_url( ( is_singular() ? get_permalink() : home_url( add_query_arg( null, null ) ) ) );
			return '<div class="tqc-widget"><p class="tqc-notice">' . sprintf(
				/* translators: %s login link */
				esc_html__( 'The host panel is only available to the competition host. %s', 'tqc' ),
				'<a href="' . esc_url( $link ) . '">' . esc_html__( 'Log in', 'tqc' ) . '</a>'
			) . '</p></div>';
		}
		if ( ! TQC_Security::can_host() ) {
			return '<div class="tqc-widget"><p class="tqc-notice">' . esc_html__( 'Your account does not have permission to host competitions.', 'tqc' ) . '</p></div>';
		}
		TQC_Presentation::register_assets();
		wp_enqueue_style( 'tqc-frontend' );
		wp_enqueue_script( 'tqc-host' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$cfg = array(
			'root'          => esc_url_raw( rest_url( TQC_REST_API::NS ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'refreshUrl'    => admin_url( 'admin-ajax.php?action=rest-nonce' ),
			'competitionId' => absint( $atts['id'] ),
			'i18n'          => self::i18n(),
		);
		return '<div id="tqc-host-root"><noscript>' . esc_html__( 'JavaScript is required for the host panel.', 'tqc' ) . '</noscript></div><script type="application/json" id="tqc-host-config">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
	}
}
