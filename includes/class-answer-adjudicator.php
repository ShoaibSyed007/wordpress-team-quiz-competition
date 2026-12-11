<?php
/**
 * Host-controlled answer adjudication.
 *
 * The host's decision (correct / incorrect) is final. QSM answer keys are NEVER used to
 * override or auto-grade. UNIQUE(turn_id) on tqc_answers makes a second answer for the same
 * turn impossible, even with concurrent requests.
 *
 * The caller (TQC_Game_Controller::submit) holds the competition lock and validates the
 * competition/turn state; this class records the decision and the resulting score entries.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Answer_Adjudicator {

	public static function get_for_turn( $turn_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'answers' ) . ' WHERE turn_id = %d', $turn_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * @return array|WP_Error { answer_id, decision, points, bonus }
	 */
	public static function adjudicate( $competition, $round, $turn, $decision, $request_id ) {
		global $wpdb;
		if ( ! in_array( $decision, array( 'correct', 'incorrect' ), true ) ) {
			return new WP_Error( 'tqc_invalid', __( 'Decision must be "correct" or "incorrect".', 'tqc' ), array( 'status' => 400 ) );
		}
		$alloc    = TQC_Question_Allocator::get_allocation( $turn['allocation_id'] );
		$duration = (int) $turn['duration_ms'];
		$elapsed  = max( 0, $duration - TQC_Timer::remaining_ms( $turn ) );
		$config   = TQC_Round_Manager::scoring_for( $round, $competition );
		$awards   = (int) $turn['team_id'] < 1 ? array() : TQC_Scoring_Engine::award( $decision, $config, $elapsed, $duration ); // general audience: no points

		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			TQC_Database::table( 'answers' ),
			array(
				'turn_id'         => $turn['id'],
				'competition_id'  => $turn['competition_id'],
				'round_id'        => $turn['round_id'],
				'team_id'         => $turn['team_id'],
				'qsm_question_id' => $alloc ? (int) $alloc['qsm_question_id'] : 0,
				'decision'        => $decision,
				'points'          => 0,
				'elapsed_ms'      => $elapsed,
				'request_id'      => substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $request_id ), 0, 64 ),
				'decided_by'      => get_current_user_id(),
				'created_at'      => TQC_Database::now(),
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( ! $ok ) {
			return new WP_Error( 'tqc_already_answered', __( 'This turn has already been answered.', 'tqc' ), array( 'status' => 409 ) );
		}
		$answer_id = (int) $wpdb->insert_id;

		$total = 0;
		$bonus = 0;
		foreach ( $awards as $a ) {
			$rec = TQC_Scoring_Engine::record( $turn['competition_id'], $turn['round_id'], $turn['team_id'], $turn['id'], $a[0], $a[1], $a[2] );
			if ( is_wp_error( $rec ) ) {
				return $rec;
			}
			$total += $a[1];
			if ( 'bonus' === $a[0] ) {
				$bonus = $a[1];
			}
		}
		$wpdb->update( TQC_Database::table( 'answers' ), array( 'points' => $total ), array( 'id' => $answer_id ) );
		TQC_Event_Logger::log( $turn['competition_id'], 'answer_adjudicated', array( 'decision' => $decision, 'points' => $total, 'team_id' => $turn['team_id'], 'question' => $alloc ? (int) $alloc['qsm_question_id'] : 0 ), $turn['round_id'], $turn['id'] );
		return array( 'answer_id' => $answer_id, 'decision' => $decision, 'points' => $total, 'bonus' => $bonus );
	}
}
