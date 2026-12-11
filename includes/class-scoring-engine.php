<?php
/**
 * Server-side scoring. Scores are an append-only ledger (tqc_scores); a team's score is the SUM.
 * UNIQUE (turn_id, kind) makes double-scoring a turn impossible even under concurrent requests.
 * Manual adjustments have turn_id NULL and a mandatory reason.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Scoring_Engine {

	/**
	 * Points for a decision.
	 *
	 * @return array[] list of [ kind, points, reason ]
	 */
	public static function award( $decision, $config, $elapsed_ms, $duration_ms ) {
		$out = array();
		if ( 'correct' === $decision ) {
			$out[] = array( 'correct', (int) $config['correct'], '' );
			$bonus_s = (int) ( $config['speed_bonus_seconds'] ?? 0 );
			$bonus_p = (int) ( $config['speed_bonus_points'] ?? 0 );
			if ( $bonus_s > 0 && 0 !== $bonus_p && $elapsed_ms <= $bonus_s * 1000 ) {
				/* translators: %d seconds */
				$out[] = array( 'bonus', $bonus_p, sprintf( __( 'Answered within %d s', 'tqc' ), $bonus_s ) );
			}
		} elseif ( 'incorrect' === $decision ) {
			$out[] = array( 'incorrect', (int) $config['incorrect'], '' );
		} elseif ( 'timeout' === $decision ) {
			$out[] = array( 'timeout', (int) $config['timeout'], '' );
		}
		return $out;
	}

	/**
	 * Append a ledger entry. Returns the new id, or WP_Error('tqc_duplicate_score') if (turn, kind) exists.
	 */
	public static function record( $competition_id, $round_id, $team_id, $turn_id, $kind, $points, $reason = '' ) {
		global $wpdb;
		if ( (int) $team_id < 1 && null !== $turn_id && (int) $turn_id > 0 ) {
			return 0; // a general audience turn: no team, so nothing is scored
		}
		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			TQC_Database::table( 'scores' ),
			array(
				'competition_id' => (int) $competition_id,
				'round_id'       => (int) $round_id,
				'team_id'        => (int) $team_id,
				'turn_id'        => $turn_id ? (int) $turn_id : null,
				'kind'           => $kind,
				'points'         => (int) $points,
				'reason'         => substr( sanitize_text_field( $reason ), 0, 255 ),
				'created_by'     => get_current_user_id(),
				'created_at'     => TQC_Database::now(),
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( ! $ok ) {
			return new WP_Error( 'tqc_duplicate_score', __( 'This turn has already been scored.', 'tqc' ), array( 'status' => 409 ) );
		}
		$id = (int) $wpdb->insert_id;
		TQC_Event_Logger::log( $competition_id, 'score_changed', array( 'team_id' => (int) $team_id, 'kind' => $kind, 'points' => (int) $points, 'reason' => $reason, 'score_id' => $id ), $round_id, (int) $turn_id );
		return $id;
	}

	/**
	 * Manual adjustment (audit logged). Caller holds the competition lock.
	 */
	public static function adjust( $competition_id, $team_id, $points, $reason, $round_id = 0 ) {
		$points = (int) $points;
		$reason = trim( sanitize_text_field( $reason ) );
		if ( 0 === $points || abs( $points ) > 1000 ) {
			return new WP_Error( 'tqc_invalid', __( 'Enter a non-zero point adjustment between -1000 and 1000.', 'tqc' ), array( 'status' => 400 ) );
		}
		if ( '' === $reason ) {
			return new WP_Error( 'tqc_invalid', __( 'A reason is required for manual score adjustments.', 'tqc' ), array( 'status' => 400 ) );
		}
		$member = false;
		foreach ( TQC_Team_Manager::competition_teams( $competition_id ) as $t ) {
			if ( (int) $t['id'] === (int) $team_id ) {
				$member = true;
			}
		}
		if ( ! $member ) {
			return new WP_Error( 'tqc_invalid', __( 'That team is not part of this competition.', 'tqc' ), array( 'status' => 400 ) );
		}
		return self::record( $competition_id, $round_id, $team_id, null, 'manual', $points, $reason );
	}

	/* ------------------------------------------------------------------ */
	/* Aggregates                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * SQL fragment excluding reserve (tie-breaker) rounds from competition-wide aggregates: reserve
	 * results are kept separately and never change the main standings.
	 */
	private static function exclude_reserve_sql( $competition_id ) {
		global $wpdb;
		return $wpdb->prepare( ' AND round_id NOT IN (SELECT id FROM ' . TQC_Database::table( 'rounds' ) . " WHERE competition_id = %d AND kind = 'reserve')", $competition_id ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** @return array team_id => points (all regular rounds, or a single round) */
	public static function totals( $competition_id, $round_id = 0 ) {
		global $wpdb;
		$t   = TQC_Database::table( 'scores' );
		$sql = "SELECT team_id, SUM(points) AS pts FROM {$t} WHERE competition_id = %d";
		$arg = array( $competition_id );
		if ( $round_id ) {
			$sql  .= ' AND round_id = %d';
			$arg[] = $round_id;
		} else {
			$sql .= str_replace( '%', '%%', self::exclude_reserve_sql( $competition_id ) );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' GROUP BY team_id', $arg ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['team_id'] ] = (int) $r['pts'];
		}
		return $out;
	}

	/** @return array team_id => [correct, incorrect, timeouts] */
	public static function answer_counts( $competition_id, $round_id = 0 ) {
		global $wpdb;
		$tt   = TQC_Database::table( 'turns' );
		$sql  = "SELECT team_id, resolution, COUNT(*) AS c FROM {$tt} WHERE competition_id = %d AND resolution <> ''";
		$arg  = array( $competition_id );
		if ( $round_id ) {
			$sql  .= ' AND round_id = %d';
			$arg[] = $round_id;
		} else {
			$sql .= str_replace( '%', '%%', self::exclude_reserve_sql( $competition_id ) );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' GROUP BY team_id, resolution', $arg ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$tid = (int) $r['team_id'];
			if ( ! isset( $out[ $tid ] ) ) {
				$out[ $tid ] = array( 'correct' => 0, 'incorrect' => 0, 'timeouts' => 0 );
			}
			if ( 'correct' === $r['resolution'] ) {
				$out[ $tid ]['correct'] = (int) $r['c'];
			} elseif ( 'incorrect' === $r['resolution'] ) {
				$out[ $tid ]['incorrect'] = (int) $r['c'];
			} elseif ( 'timeout' === $r['resolution'] ) {
				$out[ $tid ]['timeouts'] = (int) $r['c'];
			}
		}
		return $out;
	}

	/**
	 * Overall leaderboard, ranked (ties share a rank). Eliminated teams stay listed with their status.
	 */
	public static function leaderboard( $competition_id ) {
		$totals = self::totals( $competition_id );
		$counts = self::answer_counts( $competition_id );
		$rows   = array();
		foreach ( TQC_Team_Manager::competition_teams( $competition_id ) as $t ) {
			$c      = $counts[ $t['id'] ] ?? array( 'correct' => 0, 'incorrect' => 0, 'timeouts' => 0 );
			$rows[] = array(
				'team_id'   => $t['id'],
				'name'      => $t['name'],
				'logo_url'  => $t['logo_url'],
				'color'     => $t['color'],
				'status'    => $t['comp_status'],
				'score'     => $totals[ $t['id'] ] ?? 0,
				'correct'   => $c['correct'],
				'incorrect' => $c['incorrect'],
				'timeouts'  => $c['timeouts'],
				'order'     => (int) $t['turn_order'],
			);
		}
		usort( $rows, function ( $a, $b ) {
			return array( $b['score'], $b['correct'], $a['incorrect'], $a['order'] ) <=> array( $a['score'], $a['correct'], $b['incorrect'], $b['order'] );
		} );
		$prev = null;
		$rank = 0;
		foreach ( $rows as $i => &$r ) {
			$key = $r['score'] . '|' . $r['correct'] . '|' . $r['incorrect'];
			if ( $key !== $prev ) {
				$rank = $i + 1;
			}
			$r['rank'] = $rank;
			$prev      = $key;
			unset( $r['order'] );
		}
		return $rows;
	}

	/** Audit trail of every score change. */
	public static function ledger( $competition_id, $limit = 200 ) {
		global $wpdb;
		$t = TQC_Database::table( 'scores' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE competition_id = %d ORDER BY id DESC LIMIT %d", $competition_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}
