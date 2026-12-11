<?php
/**
 * Round results, ranking, tie-breaking, qualification and elimination.
 *
 * Nothing is permanent until the host confirms: results() is a live computation during review;
 * confirm() freezes the results, eliminates teams and completes the round.
 *
 * Qualification modes: top_n | min_score | combined (threshold AND top N) | manual.
 * Tie-break order (configurable): score first, then correct (more is better), incorrect (fewer is better).
 * A tie that straddles the qualification cut-off can never be resolved automatically: the host must pick.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Qualification_Engine {

	private static function sort_key( $row, $tiebreak ) {
		$key = array( -$row['score'] );
		foreach ( $tiebreak as $rule ) {
			if ( 'correct' === $rule ) {
				$key[] = -$row['correct'];
			} elseif ( 'incorrect' === $rule ) {
				$key[] = $row['incorrect'];
			}
		}
		return $key;
	}

	/**
	 * Full results (host view). For a confirmed round the frozen snapshot is returned.
	 */
	public static function results( $round, $competition ) {
		if ( 'completed' === $round['status'] && ! empty( $round['results'] ) ) {
			return $round['results'];
		}
		$cid       = $competition['id'];
		$basis     = $round['rank_basis'];
		$tiebreak  = $round['tiebreak'];
		$round_pts = TQC_Scoring_Engine::totals( $cid, $round['id'] );
		$total_pts = TQC_Scoring_Engine::totals( $cid );
		$round_cnt = TQC_Scoring_Engine::answer_counts( $cid, $round['id'] );
		$total_cnt = TQC_Scoring_Engine::answer_counts( $cid );

		$team_ids = array();
		foreach ( TQC_Question_Allocator::for_round( $round['id'] ) as $a ) {
			$team_ids[ $a['team_id'] ] = true;
		}
		$rows = array();
		foreach ( TQC_Team_Manager::competition_teams( $cid ) as $t ) {
			if ( ! isset( $team_ids[ $t['id'] ] ) ) {
				continue;
			}
			$rc    = $round_cnt[ $t['id'] ] ?? array( 'correct' => 0, 'incorrect' => 0, 'timeouts' => 0 );
			$tc    = $total_cnt[ $t['id'] ] ?? array( 'correct' => 0, 'incorrect' => 0, 'timeouts' => 0 );
			$use   = 'cumulative' === $basis ? $tc : $rc;
			$rows[] = array(
				'team_id'      => $t['id'],
				'name'         => $t['name'],
				'logo_url'     => $t['logo_url'],
				'color'        => $t['color'],
				'round_points' => $round_pts[ $t['id'] ] ?? 0,
				'total_points' => $total_pts[ $t['id'] ] ?? 0,
				'score'        => 'cumulative' === $basis ? ( $total_pts[ $t['id'] ] ?? 0 ) : ( $round_pts[ $t['id'] ] ?? 0 ),
				'correct'      => $use['correct'],
				'incorrect'    => $use['incorrect'],
				'timeouts'     => $use['timeouts'],
				'order'        => (int) $t['turn_order'],
			);
		}
		usort( $rows, function ( $a, $b ) use ( $tiebreak ) {
			$ka = self::sort_key( $a, $tiebreak );
			$kb = self::sort_key( $b, $tiebreak );
			return array_merge( $ka, array( $a['order'] ) ) <=> array_merge( $kb, array( $b['order'] ) );
		} );

		// Ranks (ties share a rank: 1,1,3).
		$prev = null;
		$rank = 0;
		foreach ( $rows as $i => &$r ) {
			$k = wp_json_encode( self::sort_key( $r, $tiebreak ) );
			if ( $k !== $prev ) {
				$rank = $i + 1;
			}
			$r['rank'] = $rank;
			$prev      = $k;
		}
		unset( $r );
		$counts = array_count_values( array_column( $rows, 'rank' ) );
		foreach ( $rows as &$r ) {
			$r['tied'] = $counts[ $r['rank'] ] > 1;
		}
		unset( $r );

		$q = self::qualify( $rows, $round, $tiebreak );
		foreach ( $rows as &$r ) {
			if ( 'manual' === $q['mode'] || 'config' === $q['reason'] ) {
				$r['outcome'] = 'undecided';
			} elseif ( in_array( $r['team_id'], $q['tied_ids'], true ) ) {
				$r['outcome'] = 'tied';
			} elseif ( in_array( $r['team_id'], $q['auto_ids'], true ) ) {
				$r['outcome'] = 'qualified';
			} else {
				$r['outcome'] = 'eliminated';
			}
		}
		unset( $r );

		// Exact-score tie detection (integer points, the scoring engine's precision). Every group of two or
		// more teams with identical final marks is reported, wherever it sits in the table.
		$tie_groups = self::tie_groups( $rows );
		foreach ( $rows as &$r ) {
			$r['tie_group'] = -1;
			foreach ( $tie_groups as $gi => $g ) {
				if ( in_array( $r['team_id'], $g['team_ids'], true ) ) {
					$r['tie_group'] = $gi;
				}
			}
			$r['decision'] = $round['decisions'][ $r['team_id'] ] ?? '';
			// What the round's own rules say: used when the host makes no choice for this team.
			$r['suggested'] = '';
			if ( 'reserve' !== $round['kind'] && 'qualified' === $r['outcome'] ) {
				$r['suggested'] = 'qualified';
			} elseif ( 'reserve' !== $round['kind'] && 'eliminated' === $r['outcome'] ) {
				$r['suggested'] = 'disqualified';
			}
		}
		unset( $r );

		return array(
			'round_id'      => $round['id'],
			'round_title'   => $round['title'],
			'kind'          => $round['kind'],
			'rank_basis'    => $basis,
			'tiebreak'      => $tiebreak,
			'rows'          => $rows,
			'qualification' => $q,
			'tie_groups'    => $tie_groups,
			'confirmed'     => false,
		);
	}

	/** Groups of 2+ teams with exactly equal final scores, best score first. */
	public static function tie_groups( $rows ) {
		$by = array();
		foreach ( $rows as $r ) {
			$by[ (string) (int) $r['score'] ][] = (int) $r['team_id'];
		}
		$groups = array();
		foreach ( $by as $score => $ids ) {
			if ( count( $ids ) > 1 ) {
				$groups[] = array( 'score' => (int) $score, 'team_ids' => $ids );
			}
		}
		usort( $groups, function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		} );
		return $groups;
	}

	/** Team IDs that tied (exact score) in a round. */
	public static function tied_team_ids( $round ) {
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( ! $c || in_array( $round['status'], array( 'draft', 'allocated' ), true ) ) {
			return array();
		}
		$res = self::results( $round, $c );
		$ids = array();
		foreach ( (array) ( $res['tie_groups'] ?? array() ) as $g ) {
			$ids = array_merge( $ids, $g['team_ids'] );
		}
		return array_map( 'intval', $ids );
	}

	/** Compute the automatic qualifier list and whether the host must decide. */
	private static function qualify( $rows, $round, $tiebreak ) {
		$mode = $round['qual_mode'];
		$n    = (int) $round['qual_n'];
		$min  = (int) $round['qual_min_score'];
		$q    = array(
			'mode'            => $mode,
			'n'               => $n,
			'min_score'       => $min,
			'auto_ids'        => array(),
			'sure_ids'        => array(),
			'tied_ids'        => array(),
			'slots'           => 0,
			'requires_manual' => false,
			'reason'          => '',
		);
		if ( 'manual' === $mode ) {
			$q['requires_manual'] = true;
			$q['reason']          = 'manual';
			return $q;
		}
		if ( 'min_score' === $mode ) {
			foreach ( $rows as $r ) {
				if ( $r['score'] >= $min ) {
					$q['auto_ids'][] = $r['team_id'];
				}
			}
			return $q;
		}
		// top_n and combined.
		if ( $n < 1 ) {
			$q['requires_manual'] = true;
			$q['reason']          = 'config';
			return $q;
		}
		$cands = array();
		foreach ( $rows as $r ) {
			if ( 'combined' !== $mode || $r['score'] >= $min ) {
				$cands[] = $r;
			}
		}
		if ( count( $cands ) <= $n ) {
			$q['auto_ids'] = array_column( $cands, 'team_id' );
			return $q;
		}
		$cut  = wp_json_encode( self::sort_key( $cands[ $n - 1 ], $tiebreak ) );
		$next = wp_json_encode( self::sort_key( $cands[ $n ], $tiebreak ) );
		if ( $cut !== $next ) {
			$q['auto_ids'] = array_column( array_slice( $cands, 0, $n ), 'team_id' );
			return $q;
		}
		// Tie across the cut-off: the host decides who fills the remaining slots.
		$sure = array();
		$tied = array();
		foreach ( $cands as $r ) {
			$k = wp_json_encode( self::sort_key( $r, $tiebreak ) );
			if ( $k === $cut ) {
				$tied[] = $r['team_id'];
			} elseif ( count( $tied ) === 0 ) {
				$sure[] = $r['team_id'];
			}
		}
		$q['sure_ids']        = $sure;
		$q['tied_ids']        = $tied;
		$q['slots']           = $n - count( $sure );
		$q['auto_ids']        = $sure;
		$q['requires_manual'] = true;
		$q['reason']          = 'tie';
		return $q;
	}

	/** Safe-for-display subset (no tie internals). */
	public static function public_results( $round, $competition, $confirmed ) {
		$res  = self::results( $round, $competition );
		$rows = array();
		foreach ( $res['rows'] as $r ) {
			$rows[] = array(
				'team_id'   => $r['team_id'],
				'name'      => $r['name'],
				'logo_url'  => $r['logo_url'],
				'color'     => $r['color'],
				'rank'      => $r['rank'],
				'score'     => $r['score'],
				'correct'   => $r['correct'],
				'incorrect' => $r['incorrect'],
				'outcome'   => $confirmed && ! empty( $res['confirmed'] ) ? $r['outcome'] : 'pending',
			);
		}
		return array(
			'round_id'    => $round['id'],
			'round_title' => $round['title'],
			'confirmed'   => $confirmed && ! empty( $res['confirmed'] ),
			'rows'        => $rows,
		);
	}

	/**
	 * Public announcement of PUBLISHED results only (live screen). Names and logos, no private data.
	 *
	 * @return array|null null when the round's results are not published.
	 */
	public static function announcement( $round ) {
		if ( ! TQC_Round_Manager::is_published( $round ) ) {
			return null;
		}
		$res = $round['results'];
		$out = array(
			'round_id'     => $round['id'],
			'round_title'  => $round['title'],
			'kind'         => $round['kind'],
			'qualified'    => array(),
			'disqualified' => array(),
			'reserve'      => array(),
		);
		foreach ( (array) ( $res['rows'] ?? array() ) as $r ) {
			$team = array( 'id' => (int) $r['team_id'], 'name' => (string) $r['name'], 'logo_url' => (string) $r['logo_url'], 'color' => (string) $r['color'] );
			$o    = $r['outcome'] ?? '';
			if ( 'qualified' === $o ) {
				$out['qualified'][] = $team;
			} elseif ( 'disqualified' === $o || 'eliminated' === $o ) {
				$out['disqualified'][] = $team;
			} elseif ( 'reserve' === $o ) {
				$out['reserve'][] = $team;
			}
		}
		return $out;
	}

	/**
	 * Save (not publish) the host's qualify / disqualify choices for an ended round.
	 *
	 * @param array $decisions team_id => 'qualified' | 'disqualified' | '' (clears)
	 * @return array|WP_Error the stored decisions
	 */
	public static function save_decisions( $round_id, $decisions ) {
		global $wpdb;
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round || 'review' !== $round['status'] ) {
			return new WP_Error( 'tqc_bad_state', __( 'Decisions can only be changed after the round has ended and before its results are published.', 'tqc' ), array( 'status' => 409 ) );
		}
		$c       = TQC_Competition_Manager::get( $round['competition_id'] );
		$res     = self::results( $round, $c );
		$players = array_map( 'intval', array_column( $res['rows'], 'team_id' ) );
		$stored  = $round['decisions'];
		foreach ( (array) $decisions as $tid => $d ) {
			$tid = (int) $tid;
			if ( ! in_array( $tid, $players, true ) ) {
				return new WP_Error( 'tqc_invalid', __( 'The selection contains a team that did not play this round.', 'tqc' ), array( 'status' => 400 ) );
			}
			$d = (string) $d;
			if ( '' === $d ) {
				unset( $stored[ $tid ] );
			} elseif ( in_array( $d, TQC_Round_Manager::DECISIONS, true ) ) {
				$stored[ $tid ] = $d;
			} else {
				return new WP_Error( 'tqc_invalid', __( 'A decision must be "qualified" or "disqualified".', 'tqc' ), array( 'status' => 400 ) );
			}
		}
		$wpdb->update( TQC_Database::table( 'rounds' ), array( 'decisions' => TQC_Database::json_encode( (object) $stored ), 'updated_at' => TQC_Database::now() ), array( 'id' => $round['id'] ) );
		TQC_Event_Logger::log( $c['id'], 'decisions_saved', array( 'decisions' => $stored ), $round['id'] );
		return $stored;
	}

	/**
	 * Publish an ended round: freeze its results with the host's decisions, update team statuses and
	 * make the announcement visible. The caller holds the competition lock.
	 *
	 * Every team must be qualified or disqualified, except teams with an exactly tied score in a regular
	 * round: those may stay undecided and are announced as "reserve" (tie-breaker pending).
	 *
	 * @return array|WP_Error
	 */
	public static function publish( $round_id, $decisions = null ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round || 'review' !== $round['status'] ) {
			return new WP_Error( 'tqc_bad_state', __( 'Only an ended round whose results are not yet published can be published.', 'tqc' ), array( 'status' => 409 ) );
		}
		if ( null !== $decisions ) {
			$saved = self::save_decisions( $round_id, $decisions );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$round = TQC_Round_Manager::get( $round_id );
		}
		$c    = TQC_Competition_Manager::get( $round['competition_id'] );
		$res  = self::results( $round, $c );
		$tied = array();
		foreach ( $res['tie_groups'] as $g ) {
			$tied = array_merge( $tied, $g['team_ids'] );
		}
		// Teams the host left untouched follow the round's rules (e.g. top 5). The host's choices win.
		foreach ( $res['rows'] as $r ) {
			if ( '' === ( $round['decisions'][ $r['team_id'] ] ?? '' ) && '' !== $r['suggested'] ) {
				$round['decisions'][ $r['team_id'] ] = $r['suggested'];
			}
		}
		$missing = array();
		foreach ( $res['rows'] as $r ) {
			$d = $round['decisions'][ $r['team_id'] ] ?? '';
			if ( '' === $d && ( 'reserve' === $round['kind'] || ! in_array( (int) $r['team_id'], $tied, true ) ) ) {
				$missing[] = $r['name'];
			}
		}
		if ( $missing ) {
			return new WP_Error(
				'tqc_decision_required',
				/* translators: %s: team names */
				sprintf( __( 'Qualify or disqualify every team before publishing. Undecided: %s', 'tqc' ), implode( ', ', $missing ) ),
				array( 'status' => 409 )
			);
		}
		$qualified    = array();
		$disqualified = array();
		$reserve      = array();
		foreach ( $res['rows'] as &$r ) {
			$d = $round['decisions'][ $r['team_id'] ] ?? '';
			if ( 'qualified' === $d ) {
				$r['outcome'] = 'qualified';
				$qualified[]  = $r['team_id'];
			} elseif ( 'disqualified' === $d ) {
				$r['outcome']   = 'disqualified';
				$disqualified[] = $r['team_id'];
			} else {
				$r['outcome'] = 'reserve';
				$reserve[]    = $r['team_id'];
			}
		}
		unset( $r );
		foreach ( $qualified as $tid ) {
			TQC_Team_Manager::set_status( $c['id'], $tid, 'active' );
		}
		foreach ( $disqualified as $tid ) {
			TQC_Team_Manager::set_status( $c['id'], $tid, 'eliminated', $round['id'] );
		}
		$now                 = TQC_Database::now();
		foreach ( $res['rows'] as &$row ) {
			$row['decision'] = $round['decisions'][ $row['team_id'] ] ?? '';
		}
		unset( $row );
		$res['confirmed']    = true;
		$res['published']    = true;
		$res['confirmed_at'] = $now;
		$res['confirmed_by'] = get_current_user_id();
		$res['is_last']      = 'regular' === $round['kind'] && ! self::has_later_regular( $round );
		TQC_Round_Manager::set_status( $round['id'], 'completed', array( 'results' => TQC_Database::json_encode( $res ), 'completed_at' => $now, 'published_at' => $now ) );
		TQC_Event_Logger::log( $c['id'], 'results_published', array( 'qualified' => $qualified, 'disqualified' => $disqualified, 'reserve' => $reserve ), $round['id'] );
		return array( 'qualified' => $qualified, 'eliminated' => $disqualified, 'disqualified' => $disqualified, 'reserve' => $reserve, 'is_last' => $res['is_last'] );
	}

	private static function has_later_regular( $round ) {
		foreach ( TQC_Round_Manager::regular( $round['competition_id'] ) as $r ) {
			if ( $r['round_number'] > $round['round_number'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reserve-team overview for a round (host only): each exact-score tie group with, per team, the
	 * original score and its tie-breaker status.
	 *
	 * Tie status: tied (no reserve quiz yet) | scheduled | live | ended | resolved (reserve published).
	 */
	public static function reserve_overview( $round, $competition, $res = null ) {
		$res      = $res ? $res : self::results( $round, $competition );
		$reserves = TQC_Round_Manager::reserves_of( $round['id'] );
		$names    = array();
		$scores   = array();
		foreach ( $res['rows'] as $r ) {
			$names[ $r['team_id'] ]  = $r['name'];
			$scores[ $r['team_id'] ] = $r['score'];
		}
		$groups = array();
		foreach ( (array) ( $res['tie_groups'] ?? array() ) as $gi => $g ) {
			$teams = array();
			foreach ( $g['team_ids'] as $tid ) {
				$status  = 'tied';
				$res_id  = 0;
				$outcome = '';
				foreach ( $reserves as $rv ) {
					if ( ! in_array( (int) $tid, $rv['team_ids'], true ) ) {
						continue;
					}
					$res_id = $rv['id'];
					$map    = array( 'draft' => 'scheduled', 'allocated' => 'scheduled', 'active' => 'live', 'review' => 'ended', 'completed' => 'resolved' );
					$status = $map[ $rv['status'] ] ?? 'scheduled';
					if ( 'completed' === $rv['status'] ) {
						foreach ( (array) ( $rv['results']['rows'] ?? array() ) as $rr ) {
							if ( (int) $rr['team_id'] === (int) $tid ) {
								$outcome = (string) ( $rr['outcome'] ?? '' );
							}
						}
					}
				}
				$teams[] = array(
					'team_id'         => (int) $tid,
					'name'            => $names[ $tid ] ?? '#' . $tid,
					'round_title'     => $round['title'],
					'score'           => (int) ( $scores[ $tid ] ?? 0 ),
					'tie_status'      => $status,
					'reserve_round_id' => $res_id,
					'reserve_outcome' => $outcome,
				);
			}
			$groups[] = array( 'index' => $gi, 'score' => (int) $g['score'], 'teams' => $teams );
		}
		return array(
			'round_id'    => $round['id'],
			'round_title' => $round['title'],
			'groups'      => $groups,
			'reserves'    => array_map( function ( $rv ) {
				return array( 'id' => $rv['id'], 'title' => $rv['title'], 'status' => $rv['status'], 'team_ids' => $rv['team_ids'], 'qsm_quiz_id' => $rv['qsm_quiz_id'] );
			}, $reserves ),
		);
	}

	/**
	 * Legacy (v1) confirmation: turns a qualifier list (or the configured rules) into qualify /
	 * disqualify decisions and publishes them. Kept so the v1 REST route keeps working.
	 * The caller holds the competition lock (see TQC_Game_Controller::confirm_round).
	 *
	 * @param int[]|null $ids qualifying team IDs chosen by the host (required for ties / manual mode)
	 * @return array|WP_Error
	 */
	public static function confirm( $round_id, $ids = null ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round || 'review' !== $round['status'] ) {
			return new WP_Error( 'tqc_bad_state', __( 'This round is not awaiting confirmation.', 'tqc' ), array( 'status' => 409 ) );
		}
		$c       = TQC_Competition_Manager::get( $round['competition_id'] );
		$res     = self::results( $round, $c );
		$q       = $res['qualification'];
		$all     = array_column( $res['rows'], 'team_id' );
		$is_last = ! self::has_later_regular( $round );
		if ( null !== $ids ) {
			$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			if ( array_diff( $ids, $all ) ) {
				return new WP_Error( 'tqc_invalid', __( 'The selection contains a team that did not play this round.', 'tqc' ), array( 'status' => 400 ) );
			}
		}
		if ( $q['requires_manual'] ) {
			if ( null === $ids ) {
				$msg = 'tie' === $q['reason']
					? __( 'Teams are tied at the qualification cut-off. Choose which tied teams qualify.', 'tqc' )
					: __( 'This round needs a manual qualification decision from the host.', 'tqc' );
				return new WP_Error( 'tqc_decision_required', $msg, array( 'status' => 409, 'qualification' => $q ) );
			}
		} elseif ( null === $ids ) {
			$ids = $q['auto_ids'];
		}
		if ( ! $is_last && ! $ids && 'regular' === $round['kind'] ) {
			return new WP_Error( 'tqc_no_qualifiers', __( 'No team qualifies for the next round. Adjust the qualification rules or select qualifiers manually.', 'tqc' ), array( 'status' => 409 ) );
		}
		$decisions = array();
		foreach ( $all as $tid ) {
			$decisions[ (int) $tid ] = in_array( (int) $tid, $ids, true ) ? 'qualified' : 'disqualified';
		}
		return self::publish( $round_id, $decisions );
	}
}
