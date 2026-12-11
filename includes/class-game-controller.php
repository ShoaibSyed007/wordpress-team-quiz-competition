<?php
/**
 * Game controller: every state-changing live action.
 *
 * Each public method:
 *   1. takes the per-competition lock (GET_LOCK) and opens a transaction,
 *   2. RE-LOADS all state inside the lock and validates it server-side,
 *   3. applies the change atomically and bumps the state version,
 *   4. returns the fresh host state (or a WP_Error, in which case nothing was changed).
 *
 * "Submit Answer" and "Move to Next Team" are separate actions, each independently validated.
 * A turn can be finalised exactly once: by an answer OR by a timeout, whichever gets the lock first.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Game_Controller {

	private static function err( $code, $message, $status = 409, $data = array() ) {
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * Run $fn under lock. A closure may return array('__error' => WP_Error) to COMMIT its writes
	 * (e.g. a timeout it just recorded) and still report an error to the caller.
	 */
	private static function run( $competition_id, $fn ) {
		$res = TQC_Database::with_lock( $competition_id, $fn );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( is_array( $res ) && isset( $res['__error'] ) ) {
			return $res['__error'];
		}
		return array(
			'ok'     => true,
			'result' => $res,
			'state'  => TQC_State_Manager::build( $competition_id, 'host' ),
		);
	}

	private static function load_competition( $competition_id ) {
		$c = TQC_Competition_Manager::get( $competition_id );
		return $c ? $c : self::err( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), 404 );
	}

	/* ------------------------------------------------------------------ */
	/* Competition lifecycle                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Start the competition: it becomes active and waits on the live screen. Rounds are then started
	 * one by one by the host (v2). Starting the competition no longer starts Round 1 automatically.
	 */
	public static function start_competition( $competition_id ) {
		return self::run( $competition_id, function () use ( $competition_id ) {
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( 'ready' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition must be marked Ready before it can start.', 'tqc' ) );
			}
			if ( ! TQC_Round_Manager::all( $c['id'] ) ) {
				return self::err( 'tqc_no_rounds', __( 'Create at least one round before starting the competition.', 'tqc' ) );
			}
			TQC_Competition_Manager::set_status( $c['id'], 'active' );
			TQC_Event_Logger::log( $c['id'], 'competition_started' );
			TQC_State_Manager::bump( $c['id'], array( 'phase' => 'idle', 'current_round_id' => 0, 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			return true;
		} );
	}

	public static function pause( $competition_id ) {
		return self::run( $competition_id, function () use ( $competition_id ) {
			global $wpdb;
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'Only an active competition can be paused.', 'tqc' ) );
			}
			$st   = TQC_State_Manager::row( $c['id'] );
			$turn = $st['current_turn_id'] ? TQC_State_Manager::get_turn( $st['current_turn_id'] ) : null;
			if ( $turn && TQC_Timer::is_running( $turn ) ) {
				if ( TQC_Timer::is_expired( $turn ) ) {
					self::apply_timeout( $c, $turn ); // time already ran out: record it, don't freeze a dead timer
				} else {
					$wpdb->update( TQC_Database::table( 'turns' ), TQC_Timer::pause_fields( $turn ), array( 'id' => $turn['id'] ) );
				}
			}
			TQC_Competition_Manager::set_status( $c['id'], 'paused' );
			TQC_Event_Logger::log( $c['id'], 'competition_paused' );
			TQC_State_Manager::bump( $c['id'] );
			return true;
		} );
	}

	public static function resume( $competition_id ) {
		return self::run( $competition_id, function () use ( $competition_id ) {
			global $wpdb;
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( 'paused' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'Only a paused competition can be resumed.', 'tqc' ) );
			}
			$st   = TQC_State_Manager::row( $c['id'] );
			$turn = $st['current_turn_id'] ? TQC_State_Manager::get_turn( $st['current_turn_id'] ) : null;
			if ( $turn && 'active' === $turn['status'] && TQC_Timer::is_paused( $turn ) ) {
				$wpdb->update( TQC_Database::table( 'turns' ), TQC_Timer::resume_fields( $turn ), array( 'id' => $turn['id'] ) );
			}
			TQC_Competition_Manager::set_status( $c['id'], 'active' );
			TQC_Event_Logger::log( $c['id'], 'competition_resumed' );
			TQC_State_Manager::bump( $c['id'] );
			return true;
		} );
	}

	public static function complete( $competition_id, $force = false ) {
		return self::run( $competition_id, function () use ( $competition_id, $force ) {
			global $wpdb;
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( ! TQC_Competition_Manager::transition_allowed( $c['status'], 'completed' ) ) {
				return self::err( 'tqc_bad_state', __( 'Only an active or paused competition can be completed.', 'tqc' ) );
			}
			$st     = TQC_State_Manager::row( $c['id'] );
			$rounds = TQC_Round_Manager::all( $c['id'] );
			if ( ! $force ) {
				if ( in_array( $st['phase'], array( 'turn', 'round_review' ), true ) ) {
					return self::err( 'tqc_round_in_progress', __( 'A round is still in progress. Finish and confirm it, or force-complete to end the competition now.', 'tqc' ), 409, array( 'can_force' => true ) );
				}
				foreach ( $rounds as $r ) {
					if ( 'reserve' === $r['kind'] && in_array( $r['status'], array( 'draft', 'allocated' ), true ) ) {
						continue; // an unused tie-breaker does not block completion
					}
					if ( 'completed' !== $r['status'] ) {
						return self::err( 'tqc_rounds_remaining', __( 'Some rounds have not been played or published. Force-complete to end the competition early.', 'tqc' ), 409, array( 'can_force' => true ) );
					}
				}
			} else {
				// Close an in-flight turn as void; freeze unfinished rounds with the scores as they are.
				if ( $st['current_turn_id'] ) {
					$turn = TQC_State_Manager::get_turn( $st['current_turn_id'] );
					if ( $turn && in_array( $turn['status'], array( 'pending', 'active', 'answered', 'timed_out' ), true ) ) {
						$upd = array( 'status' => 'closed', 'paused_remaining_ms' => null );
						if ( in_array( $turn['status'], array( 'pending', 'active' ), true ) ) {
							$upd['resolution'] = 'void';
						}
						$wpdb->update( TQC_Database::table( 'turns' ), $upd, array( 'id' => $turn['id'] ) );
					}
				}
				foreach ( $rounds as $r ) {
					if ( in_array( $r['status'], array( 'active', 'review' ), true ) ) {
						$res              = TQC_Qualification_Engine::results( $r, $c );
						$res['confirmed'] = true;
						$res['forced']    = true;
						$res['is_last']   = true;
						foreach ( $res['rows'] as &$row ) {
							$row['outcome'] = 'undecided';
						}
						unset( $row );
						TQC_Round_Manager::set_status( $r['id'], 'completed', array( 'results' => TQC_Database::json_encode( $res ), 'completed_at' => TQC_Database::now() ) );
					}
				}
			}
			TQC_Competition_Manager::set_status( $c['id'], 'completed' );
			TQC_Event_Logger::log( $c['id'], 'competition_completed', array( 'forced' => (bool) $force ) );
			TQC_State_Manager::bump( $c['id'], array( 'phase' => 'completed', 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			return true;
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Rounds                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Start any prepared round (regular or reserve) chosen by the host.
	 *
	 * Rules: the competition is active; no round is live; a regular round also needs every ended round
	 * to be published first; a reserve quiz needs its parent round to have ended. A round without a
	 * saved allocation is allocated here first (from its QSM quiz and selected teams).
	 */
	public static function start_round( $round_id ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		$pre = self::can_start_round( $round );
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}
		if ( 'draft' === $round['status'] ) {
			$alloc = TQC_Question_Allocator::allocate( $round['id'] );
			if ( is_wp_error( $alloc ) ) {
				return $alloc;
			}
		}
		return self::run( $round['competition_id'], function () use ( $round_id ) {
			$round = TQC_Round_Manager::get( $round_id );
			$c     = self::load_competition( $round['competition_id'] );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			$pre = self::can_start_round( $round );
			if ( is_wp_error( $pre ) ) {
				return $pre;
			}
			if ( 'allocated' !== $round['status'] ) {
				return self::err( 'tqc_not_allocated', __( 'This round has no saved question allocation (or has already started).', 'tqc' ) );
			}
			$res = self::begin_round( $c, $round );
			return is_wp_error( $res ) ? $res : true;
		} );
	}

	/** Shared start pre-conditions (checked before allocating and again inside the lock). */
	public static function can_start_round( $round ) {
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( ! $c ) {
			return self::err( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), 404 );
		}
		if ( 'active' !== $c['status'] ) {
			return self::err( 'tqc_bad_state', __( 'Start the competition first (it must be active, not paused).', 'tqc' ) );
		}
		if ( ! in_array( $round['status'], array( 'draft', 'allocated' ), true ) ) {
			return self::err( 'tqc_bad_state', __( 'This round has already been played.', 'tqc' ) );
		}
		foreach ( TQC_Round_Manager::all( $c['id'] ) as $r ) {
			if ( 'active' === $r['status'] ) {
				/* translators: %s round title */
				return self::err( 'tqc_round_live', sprintf( __( '"%s" is still running. End it before starting another round.', 'tqc' ), $r['title'] ) );
			}
			if ( 'regular' === $round['kind'] && 'review' === $r['status'] ) {
				/* translators: %s round title */
				return self::err( 'tqc_results_pending', sprintf( __( 'Publish the results of "%s" before starting the next round.', 'tqc' ), $r['title'] ) );
			}
		}
		if ( 'reserve' === $round['kind'] ) {
			$parent = TQC_Round_Manager::get( $round['parent_round_id'] );
			if ( ! $parent || ! in_array( $parent['status'], array( 'review', 'completed' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'A reserve quiz can only start after its round has ended.', 'tqc' ) );
			}
			if ( empty( $round['qsm_quiz_id'] ) ) {
				return self::err( 'tqc_no_quiz', __( 'Select a QSM quiz for the reserve quiz first.', 'tqc' ) );
			}
		}
		return true;
	}

	private static function begin_round( $c, $round ) {
		global $wpdb;
		$allocs = TQC_Question_Allocator::for_round( $round['id'] );
		if ( ! $allocs ) {
			return self::err( 'tqc_not_allocated', __( 'This round has no allocated questions.', 'tqc' ) );
		}
		$active_teams = array();
		foreach ( TQC_Question_Allocator::round_teams( $c['id'], $round ) as $t ) {
			$active_teams[ $t['id'] ] = true;
		}
		foreach ( $allocs as $a ) {
			if ( (int) $a['team_id'] > 0 && ! isset( $active_teams[ $a['team_id'] ] ) ) {
				return self::err( 'tqc_stale_allocation', __( 'The team list changed after allocation. Re-allocate this round.', 'tqc' ) );
			}
		}
		$cat_ok = TQC_Question_Allocator::verify_categories( $round );
		if ( is_wp_error( $cat_ok ) ) {
			return $cat_ok;
		}
		// From here the round's categories and allocations are frozen.
		TQC_Round_Manager::lock_categories( $round['id'] );
		$missing = TQC_Question_Allocator::refresh_snapshots( $round['id'] );
		if ( $missing ) {
			TQC_Event_Logger::log( $c['id'], 'qsm_source_missing', array( 'allocations' => $missing ), $round['id'] );
		}
		$allocs = TQC_Question_Allocator::for_round( $round['id'] );

		$tt       = TQC_Database::table( 'turns' );
		$duration = (int) $round['time_limit'] * 1000;
		$first_id = 0;
		// Order: team questions as allocated; after every N-th team question (not the last one) the next
		// general audience question. General rows are the allocations with team_id 0.
		$team_allocs = array();
		$gen_allocs  = array();
		foreach ( $allocs as $a ) {
			if ( (int) $a['team_id'] > 0 ) { $team_allocs[] = $a; } else { $gen_allocs[] = $a; }
		}
		$every = max( 1, TQC_Round_Manager::general_every( $round, $c ) ?: (int) ( $c['settings']['general_every'] ?? 6 ) );
		$order = array();
		foreach ( $team_allocs as $ti => $ta ) {
			$order[] = $ta;
			if ( $gen_allocs && 0 === ( ( $ti + 1 ) % $every ) && $ti + 1 < count( $team_allocs ) ) {
				$order[] = array_shift( $gen_allocs );
			}
		}
		foreach ( $gen_allocs as $left ) { $order[] = $left; } // any not yet placed go at the end rather than being lost
		$allocs = $order;
		foreach ( $allocs as $i => $a ) {
			$ok = $wpdb->insert( $tt, array(
				'competition_id' => $c['id'],
				'round_id'       => $round['id'],
				'team_id'        => $a['team_id'],
				'allocation_id'  => $a['id'],
				'seq'            => $a['seq'],
				'turn_order'     => $i + 1,
				'status'         => 'pending',
				'duration_ms'    => $duration,
				'created_at'     => TQC_Database::now(),
			) );
			if ( ! $ok ) {
				return self::err( 'tqc_db', __( 'Could not create the turn schedule.', 'tqc' ), 500 );
			}
			if ( 0 === $i ) {
				$first_id = (int) $wpdb->insert_id;
			}
		}
		$wpdb->update( TQC_Database::table( 'question_allocations' ), array( 'status' => 'used' ), array( 'round_id' => $round['id'] ) );
		TQC_Round_Manager::set_status( $round['id'], 'active', array( 'started_at' => TQC_Database::now() ) );
		if ( ! empty( $c['settings']['auto_start_turn'] ) ) {
			self::activate_turn( $first_id, $duration );
		}
		TQC_Event_Logger::log( $c['id'], 'round_started', array( 'turns' => count( $allocs ) ), $round['id'] );
		TQC_State_Manager::bump( $c['id'], array( 'phase' => 'turn', 'current_round_id' => $round['id'], 'current_turn_id' => $first_id, 'feedback' => null, 'view' => 'auto' ) );
		return true;
	}

	private static function activate_turn( $turn_id, $duration_ms ) {
		global $wpdb;
		$pre   = TQC_State_Manager::get_turn( $turn_id );
		$alloc = $pre ? TQC_Question_Allocator::get_allocation( $pre['allocation_id'] ) : null;
		$comp  = $pre ? TQC_Competition_Manager::get( $pre['competition_id'] ) : null;
		$lead  = $alloc ? TQC_Timer::reveal_lead_ms( $alloc['snapshot'], $comp ? $comp['settings'] : null ) : 0; // the clock waits for the options to appear
		$wpdb->update( TQC_Database::table( 'turns' ), TQC_Timer::start_fields( $duration_ms, $lead ), array( 'id' => (int) $turn_id ) );
		$turn = TQC_State_Manager::get_turn( $turn_id );
		TQC_Event_Logger::log( $turn['competition_id'], 'turn_started', array( 'team_id' => $turn['team_id'], 'deadline_ms' => $turn['deadline_ms'] ), $turn['round_id'], $turn['id'] );
	}

	/**
	 * Legacy (v1) "confirm results & qualification" in one step: decisions from a qualifier list (or the
	 * round's rules), then publish. The v2 host panel uses decisions() + publish_round() instead.
	 */
	public static function confirm_round( $round_id, $qualified_ids = null ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		return self::run( $round['competition_id'], function () use ( $round_id, $qualified_ids ) {
			$round = TQC_Round_Manager::get( $round_id );
			$c     = self::load_competition( $round['competition_id'] );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition must be active (not paused) to confirm a round.', 'tqc' ) );
			}
			$res = TQC_Qualification_Engine::confirm( $round['id'], $qualified_ids );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			TQC_State_Manager::bump( $c['id'], array( 'phase' => 'results', 'current_round_id' => $round['id'], 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			return $res;
		} );
	}

	/**
	 * End a running round (host). Unplayed turns are voided (no points), the round moves to "ended"
	 * and its results become available privately to the host / admin. The live screen shows only that
	 * the round has ended.
	 */
	public static function end_round( $round_id ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		return self::run( $round['competition_id'], function () use ( $round_id ) {
			global $wpdb;
			$round = TQC_Round_Manager::get( $round_id );
			$c     = self::load_competition( $round['competition_id'] );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( ! in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not running.', 'tqc' ) );
			}
			if ( 'review' === $round['status'] ) {
				return array( 'duplicate' => true );
			}
			if ( 'active' !== $round['status'] ) {
				return self::err( 'tqc_bad_state', __( 'Only a running round can be ended.', 'tqc' ) );
			}
			$tt     = TQC_Database::table( 'turns' );
			$voided = 0;
			foreach ( TQC_State_Manager::turns_for_round( $round['id'] ) as $turn ) {
				if ( 'active' === $turn['status'] && TQC_Timer::is_expired( $turn ) ) {
					self::apply_timeout( $c, $turn ); // time already ran out: record it like any other timeout
					$turn = TQC_State_Manager::get_turn( $turn['id'] );
				}
				if ( in_array( $turn['status'], array( 'pending', 'active' ), true ) ) {
					$wpdb->update( $tt, array( 'status' => 'closed', 'resolution' => 'void', 'paused_remaining_ms' => null, 'resolved_at' => TQC_Database::now() ), array( 'id' => $turn['id'] ) );
					$voided++;
				} elseif ( in_array( $turn['status'], array( 'answered', 'timed_out' ), true ) ) {
					$wpdb->update( $tt, array( 'status' => 'closed' ), array( 'id' => $turn['id'] ) );
				}
			}
			TQC_Round_Manager::set_status( $round['id'], 'review', array( 'review_at' => TQC_Database::now() ) );
			TQC_Event_Logger::log( $c['id'], 'round_ended', array( 'voided_turns' => $voided ), $round['id'] );
			TQC_State_Manager::bump( $c['id'], array( 'phase' => 'round_review', 'current_round_id' => $round['id'], 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			return array( 'ended' => true, 'voided_turns' => $voided );
		} );
	}

	/** Save qualify / disqualify choices for an ended round (private until published). */
	public static function decisions( $round_id, $decisions ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		return self::run( $round['competition_id'], function () use ( $round_id, $decisions ) {
			$round = TQC_Round_Manager::get( $round_id );
			$res   = TQC_Qualification_Engine::save_decisions( $round_id, $decisions );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			TQC_State_Manager::bump( $round['competition_id'] );
			return array( 'decisions' => (object) $res );
		} );
	}

	/** Publish an ended round's results: only now does the live screen show qualified / disqualified teams. */
	public static function publish_round( $round_id, $decisions = null ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		return self::run( $round['competition_id'], function () use ( $round_id, $decisions ) {
			$round = TQC_Round_Manager::get( $round_id );
			$c     = self::load_competition( $round['competition_id'] );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( ! in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not running.', 'tqc' ) );
			}
			$st  = TQC_State_Manager::row( $c['id'] );
			$res = TQC_Qualification_Engine::publish( $round_id, $decisions );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			// Never replace a live question on the screen: if another round is running, the announcement
			// waits (it stays available to the host and is shown once that round ends).
			if ( 'turn' !== $st['phase'] ) {
				TQC_State_Manager::bump( $c['id'], array( 'phase' => 'results', 'current_round_id' => $round['id'], 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			} else {
				TQC_State_Manager::bump( $c['id'] );
			}
			return $res;
		} );
	}

	/**
	 * Create a reserve (tie-breaker) quiz for teams that tied with exactly equal marks in a round.
	 *
	 * @param array $data team_ids (>= 2 tied teams), qsm_quiz_id, questions_per_team, time_limit, title
	 * @return array|WP_Error { reserve_round_id }
	 */
	public static function create_reserve( $parent_round_id, $data ) {
		$parent = TQC_Round_Manager::get( $parent_round_id );
		if ( ! $parent ) {
			return self::err( 'tqc_not_found', __( 'Round not found.', 'tqc' ), 404 );
		}
		return self::run( $parent['competition_id'], function () use ( $parent_round_id, $data ) {
			$parent = TQC_Round_Manager::get( $parent_round_id );
			$c      = self::load_competition( $parent['competition_id'] );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( ! in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not running.', 'tqc' ) );
			}
			if ( ! in_array( $parent['status'], array( 'review', 'completed' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'Tie-breakers can be set up once the round has ended.', 'tqc' ) );
			}
			$tied = TQC_Qualification_Engine::tied_team_ids( $parent );
			$ids  = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $data['team_ids'] ?? array() ) ) ) ) );
			if ( count( $ids ) < 2 ) {
				return self::err( 'tqc_invalid', __( 'Select at least two tied teams for the reserve quiz.', 'tqc' ), 400 );
			}
			if ( array_diff( $ids, $tied ) ) {
				return self::err( 'tqc_invalid', __( 'Only teams with exactly equal marks in this round can join its reserve quiz.', 'tqc' ), 400 );
			}
			foreach ( TQC_Round_Manager::reserves_of( $parent['id'] ) as $rv ) {
				if ( 'completed' !== $rv['status'] && array_intersect( $ids, $rv['team_ids'] ) ) {
					/* translators: %s reserve quiz title */
					return self::err( 'tqc_duplicate_reserve', sprintf( __( 'Some of these teams are already in "%s". Finish or delete it first.', 'tqc' ), $rv['title'] ) );
				}
			}
			$quiz = absint( $data['qsm_quiz_id'] ?? 0 );
			if ( ! $quiz ) {
				return self::err( 'tqc_no_quiz', __( 'Select a QSM quiz for the reserve quiz.', 'tqc' ), 400 );
			}
			$probe = array( 'id' => 0, 'competition_id' => $c['id'], 'kind' => 'reserve' );
			$ok    = TQC_Round_Manager::check_quiz( $probe, $quiz );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$n     = count( TQC_Round_Manager::reserves_of( $parent['id'] ) ) + 1;
			$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
			if ( '' === $title ) {
				/* translators: 1: round title, 2: reserve number */
				$title = $n > 1 ? sprintf( __( 'Reserve Quiz %2$d - %1$s', 'tqc' ), $parent['title'], $n ) : sprintf( __( 'Reserve Quiz - %s', 'tqc' ), $parent['title'] );
			}
			$id = TQC_Round_Manager::create( $c['id'], array(
				'kind'               => 'reserve',
				'parent_round_id'    => $parent['id'],
				'title'              => $title,
				'qsm_quiz_id'        => $quiz,
				'team_ids'           => $ids,
				'questions_per_team' => isset( $data['questions_per_team'] ) ? (int) $data['questions_per_team'] : $parent['questions_per_team'],
				'time_limit'         => isset( $data['time_limit'] ) ? (int) $data['time_limit'] : $parent['time_limit'],
				'rank_basis'         => 'round',
				'qual_mode'          => 'manual',
				'scoring'            => $parent['scoring'],
			) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			TQC_Event_Logger::log( $c['id'], 'reserve_created', array( 'parent_round_id' => $parent['id'], 'team_ids' => $ids, 'qsm_quiz_id' => $quiz ), $id );
			TQC_State_Manager::bump( $c['id'] );
			return array( 'reserve_round_id' => $id );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Turns                                                               */
	/* ------------------------------------------------------------------ */

	/** Lock held. Record a timeout for an active, expired turn. */
	private static function apply_timeout( $c, $turn ) {
		global $wpdb;
		$round = TQC_Round_Manager::get( $turn['round_id'] );
		$cfg   = TQC_Round_Manager::scoring_for( $round, $c );
		$wpdb->update( TQC_Database::table( 'turns' ), array(
			'status'              => 'timed_out',
			'resolution'          => 'timeout',
			'resolved_at'         => TQC_Database::now(),
			'paused_remaining_ms' => null,
		), array( 'id' => $turn['id'], 'status' => 'active' ) );
		$general = (int) $turn['team_id'] < 1;
		foreach ( $general ? array() : TQC_Scoring_Engine::award( 'timeout', $cfg, 0, 0 ) as $a ) {
			TQC_Scoring_Engine::record( $c['id'], $turn['round_id'], $turn['team_id'], $turn['id'], $a[0], $a[1], $a[2] );
		}
		$team = TQC_Team_Manager::get( $turn['team_id'] );
		TQC_Event_Logger::log( $c['id'], 'turn_timeout', array( 'team_id' => $turn['team_id'] ), $turn['round_id'], $turn['id'] );
		TQC_State_Manager::bump( $c['id'], array( 'feedback' => array(
			'turn_id'   => $turn['id'],
			'team_id'   => $turn['team_id'],
			'team_name' => $team ? $team['name'] : '',
			'general'   => $general,
			'result'    => 'timeout',
			'points'    => $general ? 0 : (int) $cfg['timeout'],
			'at_ms'     => TQC_Timer::now(),
		) ) );
	}

	/** Called by the state layer when a deadline has passed. Safe to call repeatedly / concurrently. */
	public static function expire_turn( $turn_id ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return false;
		}
		return TQC_Database::with_lock( $turn['competition_id'], function () use ( $turn_id ) {
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = TQC_Competition_Manager::get( $turn['competition_id'] );
			if ( $c && 'active' === $c['status'] && TQC_Timer::is_expired( $turn ) ) {
				self::apply_timeout( $c, $turn );
			}
			return true;
		}, 3 );
	}

	/** Explicit timeout request. Only succeeds if the server-side deadline has actually passed. */
	public static function timeout( $turn_id ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return self::err( 'tqc_not_found', __( 'Turn not found.', 'tqc' ), 404 );
		}
		return self::run( $turn['competition_id'], function () use ( $turn_id ) {
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = self::load_competition( $turn['competition_id'] );
			if ( 'timed_out' === $turn['status'] ) {
				return array( 'duplicate' => true );
			}
			if ( 'active' !== $turn['status'] ) {
				return self::err( 'tqc_turn_not_active', __( 'This turn is not running.', 'tqc' ) );
			}
			if ( 'active' !== $c['status'] || ! TQC_Timer::is_expired( $turn ) ) {
				return self::err( 'tqc_not_expired', __( 'The time limit has not been reached.', 'tqc' ), 409, array( 'remaining_ms' => TQC_Timer::remaining_ms( $turn ) ) );
			}
			self::apply_timeout( $c, $turn );
			return array( 'timed_out' => true );
		} );
	}

	public static function start_turn( $turn_id ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return self::err( 'tqc_not_found', __( 'Turn not found.', 'tqc' ), 404 );
		}
		return self::run( $turn['competition_id'], function () use ( $turn_id ) {
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = self::load_competition( $turn['competition_id'] );
			$st   = TQC_State_Manager::row( $turn['competition_id'] );
			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not active.', 'tqc' ) );
			}
			if ( 'active' === $turn['status'] ) {
				return array( 'duplicate' => true );
			}
			if ( 'pending' !== $turn['status'] || $st['current_turn_id'] !== $turn['id'] ) {
				return self::err( 'tqc_not_current_turn', __( 'Only the current pending turn can be started.', 'tqc' ) );
			}
			self::activate_turn( $turn['id'], $turn['duration_ms'] );
			TQC_State_Manager::bump( $c['id'], array( 'feedback' => null ) );
			return true;
		} );
	}

	/** Pause or resume the running timer of the current turn. */
	public static function timer( $turn_id, $action ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return self::err( 'tqc_not_found', __( 'Turn not found.', 'tqc' ), 404 );
		}
		if ( ! in_array( $action, array( 'pause', 'resume' ), true ) ) {
			return self::err( 'tqc_invalid', __( 'Unknown timer action.', 'tqc' ), 400 );
		}
		return self::run( $turn['competition_id'], function () use ( $turn_id, $action ) {
			global $wpdb;
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = self::load_competition( $turn['competition_id'] );
			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not active.', 'tqc' ) );
			}
			if ( 'active' !== $turn['status'] ) {
				return self::err( 'tqc_turn_not_active', __( 'This turn is not running.', 'tqc' ) );
			}
			if ( 'pause' === $action ) {
				if ( TQC_Timer::is_paused( $turn ) ) {
					return array( 'duplicate' => true );
				}
				if ( TQC_Timer::is_expired( $turn ) ) {
					self::apply_timeout( $c, $turn );
					return array( '__error' => self::err( 'tqc_turn_timed_out', __( 'Time has already expired.', 'tqc' ) ) );
				}
				$wpdb->update( TQC_Database::table( 'turns' ), TQC_Timer::pause_fields( $turn ), array( 'id' => $turn['id'] ) );
			} else {
				if ( ! TQC_Timer::is_paused( $turn ) ) {
					return array( 'duplicate' => true );
				}
				$wpdb->update( TQC_Database::table( 'turns' ), TQC_Timer::resume_fields( $turn ), array( 'id' => $turn['id'] ) );
			}
			TQC_Event_Logger::log( $c['id'], 'timer_' . $action, array(), $turn['round_id'], $turn['id'] );
			TQC_State_Manager::bump( $c['id'] );
			return true;
		} );
	}

	/**
	 * ACTION A: Submit Answer. The host decides correct/incorrect.
	 *
	 * @param string $request_id client generated idempotency key (a retried request returns the original result)
	 */
	public static function submit( $turn_id, $decision, $request_id = '' ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return self::err( 'tqc_not_found', __( 'Turn not found.', 'tqc' ), 404 );
		}
		if ( ! in_array( $decision, array( 'correct', 'incorrect' ), true ) ) {
			return self::err( 'tqc_invalid', __( 'Decision must be "correct" or "incorrect".', 'tqc' ), 400 );
		}
		return self::run( $turn['competition_id'], function () use ( $turn_id, $decision, $request_id ) {
			global $wpdb;
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = self::load_competition( $turn['competition_id'] );
			$st   = TQC_State_Manager::row( $turn['competition_id'] );

			if ( 'paused' === $c['status'] ) {
				return self::err( 'tqc_paused', __( 'The competition is paused. Resume it to continue.', 'tqc' ) );
			}
			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not active.', 'tqc' ) );
			}
			if ( 'answered' === $turn['status'] ) {
				$prev = TQC_Answer_Adjudicator::get_for_turn( $turn['id'] );
				if ( $prev && '' !== $request_id && hash_equals( (string) $prev['request_id'], substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $request_id ), 0, 64 ) ) ) {
					return array( 'duplicate' => true, 'decision' => $prev['decision'], 'points' => (int) $prev['points'] );
				}
				return self::err( 'tqc_already_answered', __( 'This turn has already been answered. Move to the next team.', 'tqc' ) );
			}
			if ( 'timed_out' === $turn['status'] ) {
				return self::err( 'tqc_turn_timed_out', __( 'Time expired for this turn; answers are no longer accepted.', 'tqc' ) );
			}
			if ( 'active' !== $turn['status'] ) {
				return self::err( 'tqc_turn_not_active', __( 'This turn is not accepting an answer.', 'tqc' ) );
			}
			if ( $st['current_turn_id'] !== $turn['id'] ) {
				return self::err( 'tqc_not_current_turn', __( 'This is not the current turn.', 'tqc' ) );
			}
			if ( TQC_Timer::is_expired( $turn ) ) {
				self::apply_timeout( $c, $turn ); // commit the timeout, reject the late answer
				return array( '__error' => self::err( 'tqc_turn_timed_out', __( 'Time expired before the answer was submitted.', 'tqc' ) ) );
			}

			$round = TQC_Round_Manager::get( $turn['round_id'] );
			$res   = TQC_Answer_Adjudicator::adjudicate( $c, $round, $turn, $decision, $request_id );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$wpdb->update( TQC_Database::table( 'turns' ), array(
				'status'              => 'answered',
				'resolution'          => $decision,
				'resolved_at'         => TQC_Database::now(),
				'paused_remaining_ms' => null,
			), array( 'id' => $turn['id'] ) );
			$team = TQC_Team_Manager::get( $turn['team_id'] );
			TQC_State_Manager::bump( $c['id'], array( 'feedback' => array(
				'turn_id'   => $turn['id'],
				'team_id'   => $turn['team_id'],
				'team_name' => $team ? $team['name'] : '',
				'general'   => (int) $turn['team_id'] < 1,
				'result'    => $decision,
				'points'    => $res['points'],
				'at_ms'     => TQC_Timer::now(),
			) ) );
			return $res;
		} );
	}

	/**
	 * ACTION B: Move to Next Team. Never submits an answer; requires the turn to be resolved.
	 */
	public static function next( $turn_id ) {
		$turn = TQC_State_Manager::get_turn( $turn_id );
		if ( ! $turn ) {
			return self::err( 'tqc_not_found', __( 'Turn not found.', 'tqc' ), 404 );
		}
		return self::run( $turn['competition_id'], function () use ( $turn_id ) {
			global $wpdb;
			$turn = TQC_State_Manager::get_turn( $turn_id );
			$c    = self::load_competition( $turn['competition_id'] );
			$st   = TQC_State_Manager::row( $turn['competition_id'] );

			if ( 'active' !== $c['status'] ) {
				return self::err( 'tqc_bad_state', __( 'The competition is not active.', 'tqc' ) );
			}
			if ( 'closed' === $turn['status'] ) {
				return self::err( 'tqc_already_advanced', __( 'Already moved on from this turn.', 'tqc' ) );
			}
			if ( $st['current_turn_id'] !== $turn['id'] ) {
				return self::err( 'tqc_not_current_turn', __( 'This is not the current turn.', 'tqc' ) );
			}
			if ( 'active' === $turn['status'] && TQC_Timer::is_expired( $turn ) ) {
				self::apply_timeout( $c, $turn );
				$turn = TQC_State_Manager::get_turn( $turn_id );
			}
			if ( ! in_array( $turn['status'], array( 'answered', 'timed_out' ), true ) ) {
				return self::err( 'tqc_turn_unresolved', __( 'Submit the answer (or wait for the timeout) before moving to the next team.', 'tqc' ) );
			}

			$tt = TQC_Database::table( 'turns' );
			$wpdb->update( $tt, array( 'status' => 'closed' ), array( 'id' => $turn['id'] ) );
			$next = TQC_State_Manager::hydrate_turn( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tt} WHERE round_id = %d AND status = 'pending' ORDER BY turn_order ASC LIMIT 1", $turn['round_id'] ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL

			if ( $next ) {
				if ( ! empty( $c['settings']['auto_start_turn'] ) ) {
					self::activate_turn( $next['id'], $next['duration_ms'] );
				}
				TQC_Event_Logger::log( $c['id'], 'turn_advanced', array( 'to_team' => $next['team_id'] ), $turn['round_id'], $next['id'] );
				TQC_State_Manager::bump( $c['id'], array( 'phase' => 'turn', 'current_turn_id' => $next['id'], 'feedback' => null ) );
				return array( 'next_turn_id' => $next['id'], 'round_finished' => false );
			}
			// Last turn of the round: hold for review. Nothing is final until the host confirms.
			TQC_Round_Manager::set_status( $turn['round_id'], 'review', array( 'review_at' => TQC_Database::now() ) );
			TQC_Event_Logger::log( $c['id'], 'round_review', array(), $turn['round_id'] );
			TQC_State_Manager::bump( $c['id'], array( 'phase' => 'round_review', 'current_turn_id' => 0, 'feedback' => null ) );
			return array( 'next_turn_id' => 0, 'round_finished' => true );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Misc host actions                                                   */
	/* ------------------------------------------------------------------ */

	public static function set_view( $competition_id, $view ) {
		if ( ! in_array( $view, array( 'auto', 'scoreboard' ), true ) ) {
			return self::err( 'tqc_invalid', __( 'Unknown display view.', 'tqc' ), 400 );
		}
		return self::run( $competition_id, function () use ( $competition_id, $view ) {
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			TQC_State_Manager::bump( $c['id'], array( 'view' => $view ) );
			return true;
		} );
	}

	public static function adjust_score( $competition_id, $team_id, $points, $reason ) {
		return self::run( $competition_id, function () use ( $competition_id, $team_id, $points, $reason ) {
			$c = self::load_competition( $competition_id );
			if ( is_wp_error( $c ) ) {
				return $c;
			}
			if ( ! in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
				return self::err( 'tqc_bad_state', __( 'Scores can be adjusted while the competition is active or paused.', 'tqc' ) );
			}
			$st  = TQC_State_Manager::row( $c['id'] );
			$res = TQC_Scoring_Engine::adjust( $c['id'], $team_id, $points, $reason, $st['current_round_id'] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			TQC_State_Manager::bump( $c['id'] );
			return array( 'score_id' => $res );
		} );
	}
}
