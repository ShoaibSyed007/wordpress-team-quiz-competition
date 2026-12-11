<?php
/**
 * Persistent, unique question allocation.
 *
 * Guarantees (enforced by code AND unique keys):
 *  - a question is allocated to at most one team per round   (UNIQUE round_id, qsm_question_id)
 *  - each team has one question per sequence slot            (UNIQUE round_id, team_id, seq)
 *  - allocations are saved before the round starts and never reshuffled on refresh
 *  - questions used in earlier rounds are excluded by default (competition setting exclude_used)
 *  - shortages block the round and are reported precisely
 *
 * Each allocation stores a snapshot of the normalised QSM question so a live game keeps working
 * even if QSM is deactivated or the source question is edited/deleted.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Question_Allocator {

	/**
	 * Teams that will play a round: the host's selection for that round (schema v2), otherwise the
	 * teams still active in the competition (v1 behaviour). Competition turn order is kept.
	 */
	public static function round_teams( $competition_id, $round = null ) {
		if ( $round && ! empty( $round['team_ids'] ) ) {
			$want = array_flip( $round['team_ids'] );
			return array_values( array_filter( TQC_Team_Manager::competition_teams( $competition_id ), function ( $t ) use ( $want ) {
				return isset( $want[ (int) $t['id'] ] );
			} ) );
		}
		return TQC_Team_Manager::competition_teams( $competition_id, 'active' );
	}

	/** [enabled, every, category] for the competition's general audience questions. */
	public static function general_config( $competition ) {
		$s = isset( $competition['settings'] ) ? $competition['settings'] : array();
		return array( ! empty( $s['general_enabled'] ), max( 1, (int) ( $s['general_every'] ?? 6 ) ), trim( (string) ( $s['general_category'] ?? '' ) ) );
	}

	/** How many general audience questions a round needs: one after every N team questions, but none after the last. */
	public static function general_needed( $competition, $team_turns, $round = null ) {
		list( $on, $every, $cat ) = self::general_config( $competition );
		if ( $round ) {
			$every = TQC_Round_Manager::general_every( $round, $competition ); // this round's own setting
			$on    = $every > 0;
		}
		if ( ! $on || '' === $cat || $team_turns < 1 || $every < 1 ) {
			return 0;
		}
		return (int) floor( ( $team_turns - 1 ) / $every );
	}

	/** Question IDs allocated in OTHER rounds of this competition. */
	public static function used_question_ids( $competition_id, $except_round_id = 0 ) {
		global $wpdb;
		$t = TQC_Database::table( 'question_allocations' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT qsm_question_id FROM {$t} WHERE competition_id = %d AND round_id <> %d", $competition_id, $except_round_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Feasibility report used by the admin UI and the allocate endpoint.
	 *
	 * @return array|WP_Error
	 */
	public static function plan( $round_id ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$c       = TQC_Competition_Manager::get( $round['competition_id'] );
		$teams   = self::round_teams( $c['id'], $round );
		$needed  = count( $teams ) * $round['questions_per_team'];
		// Rounds with their own QSM quiz never repeat a question used elsewhere in the competition.
		$exclude = ( ! empty( $c['settings']['exclude_used'] ) || ! empty( $round['qsm_quiz_id'] ) ) ? self::used_question_ids( $c['id'], $round['id'] ) : array();
		$pool    = TQC_Round_Manager::pool_for( $round, $c );
		$ids     = TQC_QSM_Adapter::is_available() ? TQC_QSM_Adapter::pool_ids( $pool, $exclude ) : array();
		$cats    = TQC_Round_Manager::effective_categories( $round, $c );
		$g_need  = ( 'reserve' === $round['kind'] ) ? 0 : self::general_needed( $c, $needed, $round );
		$g_have  = 0;
		if ( $g_need > 0 && TQC_QSM_Adapter::is_available() ) {
			$g_have = count( TQC_QSM_Adapter::pool_ids( array( 'categories' => array( self::general_config( $c )[2] ), 'category_mode' => 'selected' ), $exclude ) );
		}
		return array(
			'general_needed' => $g_need,
			'general_available' => $g_have,
			'categories' => $cats,
			'in_categories' => TQC_QSM_Adapter::is_available() ? count( TQC_QSM_Adapter::pool_ids( $pool ) ) : 0, // before the used-in-earlier-rounds exclusion
			'teams'     => count( $teams ),
			'per_team'  => $round['questions_per_team'],
			'needed'    => $needed,
			'available' => count( $ids ),
			'shortage'  => max( 0, $needed - count( $ids ) ),
			'excluded_used' => count( $exclude ),
			'ids'       => $ids,
		);
	}

	/** Deterministic shuffle: ordering derives only from the stored seed. */
	private static function seeded_shuffle( array $items, $seed ) {
		usort(
			$items,
			function ( $a, $b ) use ( $seed ) {
				return strcmp( hash( 'sha256', $seed . ':' . $a ), hash( 'sha256', $seed . ':' . $b ) );
			}
		);
		return $items;
	}

	/**
	 * Allocate questions for a round.
	 *
	 * @param bool $reallocate replace an existing (not yet started) allocation
	 * @return true|WP_Error
	 */
	public static function allocate( $round_id, $reallocate = false ) {
		global $wpdb;
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( 'completed' === $c['status'] ) {
			return new WP_Error( 'tqc_locked', __( 'The competition is completed.', 'tqc' ), array( 'status' => 409 ) );
		}
		return TQC_Database::with_lock( $c['id'], function () use ( $round_id, $reallocate, $wpdb ) {
			$round = TQC_Round_Manager::get( $round_id );
			$c     = TQC_Competition_Manager::get( $round['competition_id'] );

			if ( ! in_array( $round['status'], array( 'draft', 'allocated' ), true ) ) {
				return new WP_Error( 'tqc_locked', __( 'Questions can only be allocated before the round starts.', 'tqc' ), array( 'status' => 409 ) );
			}
			if ( 'allocated' === $round['status'] && ! $reallocate ) {
				return new WP_Error( 'tqc_already_allocated', __( 'This round already has a saved allocation. Use re-allocate to replace it.', 'tqc' ), array( 'status' => 409 ) );
			}
			// v1 required the previous round to be confirmed first. With host-selected teams (v2) the host
			// decides who plays, so rounds may be prepared in any order.
			if ( empty( $round['team_ids'] ) && 'regular' === $round['kind'] && $round['round_number'] > 1 ) {
				foreach ( TQC_Round_Manager::all( $c['id'] ) as $prev ) {
					if ( $prev['round_number'] < $round['round_number'] && in_array( $prev['status'], array( 'active', 'review' ), true ) ) {
						return new WP_Error( 'tqc_previous_round_incomplete', __( 'A previous round is still running or awaiting published results. Publish it first, or select this round\'s teams explicitly.', 'tqc' ), array( 'status' => 409 ) );
					}
				}
			}
			if ( 'reserve' === $round['kind'] && count( $round['team_ids'] ) < 2 ) {
				return new WP_Error( 'tqc_no_teams', __( 'Select at least two tied teams for the reserve quiz.', 'tqc' ), array( 'status' => 409 ) );
			}
			if ( ! TQC_QSM_Adapter::is_available() ) {
				return new WP_Error( 'tqc_qsm_missing', __( 'Quiz And Survey Master is not active, so questions cannot be allocated.', 'tqc' ), array( 'status' => 424 ) );
			}
			$quiz_ok = TQC_Round_Manager::check_quiz( $round, $round['qsm_quiz_id'] );
			if ( is_wp_error( $quiz_ok ) ) {
				return $quiz_ok;
			}
			$cat_eff = TQC_Round_Manager::effective_categories( $round, $c );
			$cat_ok  = TQC_QSM_Adapter::validate_categories( $cat_eff['mode'], $cat_eff['categories'] );
			if ( is_wp_error( $cat_ok ) ) {
				return $cat_ok;
			}
			$teams = self::round_teams( $c['id'], $round );
			if ( ! $teams ) {
				return new WP_Error( 'tqc_no_teams', __( 'There are no active teams for this round.', 'tqc' ), array( 'status' => 409 ) );
			}

			$plan = self::plan( $round['id'] );
			if ( $plan['available'] < $plan['needed'] && 'selected' === $plan['categories']['mode'] ) {
				return new WP_Error(
					'tqc_insufficient_questions',
					sprintf(
						/* translators: 1: needed, 2: available, 3: categories, 4: shortage */
						__( 'Not enough eligible questions in the selected categories (%3$s): %1$d needed, %2$d available. Add %4$d more question(s) to those categories, choose more categories, or reduce the questions per team.', 'tqc' ),
						$plan['needed'],
						$plan['available'],
						implode( ', ', $plan['categories']['categories'] ),
						$plan['shortage']
					),
					array( 'status' => 409, 'plan' => array_diff_key( $plan, array( 'ids' => 1 ) ) )
				);
			}
			if ( $plan['available'] < $plan['needed'] ) {
				return new WP_Error(
					'tqc_insufficient_questions',
					sprintf(
						/* translators: 1: needed, 2: available, 3: shortage */
						__( 'Not enough eligible questions: %1$d needed (%2$d teams x %3$d), %4$d available. Add %5$d more question(s) to the pool or reduce the questions per team.', 'tqc' ),
						$plan['needed'],
						$plan['teams'],
						$plan['per_team'],
						$plan['available'],
						$plan['shortage']
					),
					array( 'status' => 409, 'plan' => array_diff_key( $plan, array( 'ids' => 1 ) ) )
				);
			}

			// General audience questions for this round (own category, no team).
			$g_ids  = array();
			$g_need = ( 'reserve' === $round['kind'] ) ? 0 : self::general_needed( $c, $plan['needed'], $round );
			if ( $g_need > 0 ) {
				$g_cat = self::general_config( $c )[2];
				$g_ok  = TQC_QSM_Adapter::validate_categories( 'selected', array( $g_cat ) );
				if ( is_wp_error( $g_ok ) ) {
					return $g_ok;
				}
				if ( $plan['general_available'] < $g_need ) {
					return new WP_Error(
						'tqc_insufficient_general',
						/* translators: 1 needed, 2 available, 3 category */
						sprintf( __( 'Not enough general audience questions in "%3$s": %1$d needed, %2$d available.', 'tqc' ), $g_need, $plan['general_available'], $g_cat ),
						array( 'status' => 409 )
					);
				}
			}
			$seed       = bin2hex( random_bytes( 8 ) );
			$candidates = self::seeded_shuffle( $plan['ids'], $seed );
			$t          = TQC_Database::table( 'question_allocations' );
			$wpdb->delete( $t, array( 'round_id' => $round['id'] ) );

			$now   = TQC_Database::now();
			$ci    = 0;
			$total = count( $candidates );
			$rows  = array();
			for ( $seq = 1; $seq <= $round['questions_per_team']; $seq++ ) {
				foreach ( $teams as $team ) {
					$snap = null;
					while ( $ci < $total ) {
						$qid  = $candidates[ $ci++ ];
						$snap = TQC_QSM_Adapter::get_question( $qid );
						if ( $snap && $snap['supported'] ) {
							break;
						}
						$snap = null; // deleted/changed between listing and reading: skip
					}
					if ( ! $snap ) {
						return new WP_Error( 'tqc_insufficient_questions', __( 'Not enough readable questions to complete the allocation.', 'tqc' ), array( 'status' => 409 ) );
					}
					$rows[] = array( $team['id'], $seq, $snap );
				}
			}
			// Pick the general audience questions (seeded, like the team draw) and add them as team 0 rows.
			if ( $g_need > 0 ) {
				$g_pool = TQC_QSM_Adapter::pool_ids( array( 'categories' => array( self::general_config( $c )[2] ), 'category_mode' => 'selected' ), $exclude_ids_for_general = ( ! empty( $c['settings']['exclude_used'] ) || ! empty( $round['qsm_quiz_id'] ) ) ? self::used_question_ids( $c['id'], $round['id'] ) : array() );
				$g_cand = self::seeded_shuffle( $g_pool, $seed . 'g' );
				$gi     = 0;
				for ( $k = 1; $k <= $g_need; $k++ ) {
					$snap = null;
					while ( $gi < count( $g_cand ) ) {
						$snap = TQC_QSM_Adapter::get_question( $g_cand[ $gi++ ] );
						if ( $snap && $snap['supported'] ) {
							break;
						}
						$snap = null;
					}
					if ( ! $snap ) {
						return new WP_Error( 'tqc_insufficient_general', __( 'Not enough readable general audience questions.', 'tqc' ), array( 'status' => 409 ) );
					}
					$rows[] = array( 0, 1000 + $k, $snap ); // team 0 = general audience; seq 1001... keeps the unique keys apart from team turns
				}
			}
			foreach ( $rows as $r ) {
				$ok = $wpdb->insert( $t, array(
					'competition_id'       => $c['id'],
					'round_id'             => $round['id'],
					'team_id'              => $r[0],
					'seq'                  => $r[1],
					'qsm_question_id'      => $r[2]['id'],
					'original_question_id' => $r[2]['id'],
					'status'               => 'allocated',
					'snapshot'             => TQC_Database::json_encode( $r[2] ),
					'created_at'           => $now,
					'updated_at'           => $now,
				) );
				if ( ! $ok ) {
					return new WP_Error( 'tqc_db', __( 'Could not save the allocation (a question may be duplicated).', 'tqc' ), array( 'status' => 500 ) );
				}
			}
			TQC_Round_Manager::set_status( $round['id'], 'allocated', array( 'seed' => $seed ) );
			TQC_Event_Logger::log( $c['id'], 'round_allocated', array( 'questions' => count( $rows ), 'seed' => $seed ), $round['id'] );
			return true;
		} );
	}

	/** Allocations (with decoded snapshot) in play order. */
	public static function for_round( $round_id ) {
		global $wpdb;
		$a  = TQC_Database::table( 'question_allocations' );
		$ct = TQC_Database::table( 'competition_teams' );
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, ct.sort_order AS team_order FROM {$a} a LEFT JOIN {$ct} ct ON ct.team_id = a.team_id AND ct.competition_id = a.competition_id WHERE a.round_id = %d ORDER BY a.seq ASC, ct.sort_order ASC, a.id ASC", $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $rows as &$r ) {
			$r['id']              = (int) $r['id'];
			$r['team_id']         = (int) $r['team_id'];
			$r['seq']             = (int) $r['seq'];
			$r['qsm_question_id'] = (int) $r['qsm_question_id'];
			$r['snapshot']        = TQC_Database::json_decode( $r['snapshot'] );
		}
		return (array) $rows;
	}

	public static function get_allocation( $allocation_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'question_allocations' ) . ' WHERE id = %d', $allocation_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $row ) {
			$row['snapshot'] = TQC_Database::json_decode( $row['snapshot'] );
		}
		return $row;
	}

	/**
	 * Manually swap one allocated question before the round begins.
	 *
	 * @return true|WP_Error
	 */
	public static function replace( $allocation_id, $new_question_id, $allow_reuse = false ) {
		global $wpdb;
		$alloc = self::get_allocation( $allocation_id );
		if ( ! $alloc ) {
			return new WP_Error( 'tqc_not_found', __( 'Allocation not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$new_question_id = absint( $new_question_id );
		return TQC_Database::with_lock( (int) $alloc['competition_id'], function () use ( $alloc, $new_question_id, $allow_reuse, $wpdb ) {
			$round = TQC_Round_Manager::get( $alloc['round_id'] );
			if ( ! $round || 'allocated' !== $round['status'] ) {
				return new WP_Error( 'tqc_locked', __( 'Questions can only be replaced before the round starts.', 'tqc' ), array( 'status' => 409 ) );
			}
			if ( (int) $alloc['qsm_question_id'] === $new_question_id ) {
				return true;
			}
			$snap = TQC_QSM_Adapter::get_question( $new_question_id );
			if ( ! $snap ) {
				return new WP_Error( 'tqc_question_missing', __( 'That QSM question does not exist or is unavailable.', 'tqc' ), array( 'status' => 404 ) );
			}
			if ( ! $snap['supported'] ) {
				return new WP_Error( 'tqc_unsupported', sprintf( /* translators: reason */ __( 'That question type cannot be used: %s', 'tqc' ), $snap['unsupported_reason'] ), array( 'status' => 422 ) );
			}
			$cat_eff = TQC_Round_Manager::effective_categories( $round, TQC_Competition_Manager::get( (int) $alloc['competition_id'] ) );
			if ( 'selected' === $cat_eff['mode'] && ! in_array( $new_question_id, TQC_QSM_Adapter::pool_ids( array( 'categories' => $cat_eff['categories'], 'category_mode' => 'selected' ) ), true ) ) {
				return new WP_Error(
					'tqc_wrong_category',
					/* translators: %s: category names */
					sprintf( __( 'That question is not in this round\'s categories (%s).', 'tqc' ), implode( ', ', $cat_eff['categories'] ) ),
					array( 'status' => 409 )
				);
			}
			$g_cat = self::general_config( TQC_Competition_Manager::get( (int) $alloc['competition_id'] ) )[2];
			if ( (int) $alloc['team_id'] > 0 && '' !== $g_cat && in_array( $new_question_id, TQC_QSM_Adapter::pool_ids( array( 'categories' => array( $g_cat ), 'category_mode' => 'selected' ) ), true ) ) {
				return new WP_Error( 'tqc_general_question', __( 'That question belongs to the general audience category and cannot be given to a team.', 'tqc' ), array( 'status' => 409 ) );
			}
			$t = TQC_Database::table( 'question_allocations' );
			$in_round = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE round_id = %d AND qsm_question_id = %d", $alloc['round_id'], $new_question_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( $in_round ) {
				return new WP_Error( 'tqc_duplicate_question', __( 'That question is already allocated to another team in this round.', 'tqc' ), array( 'status' => 409 ) );
			}
			if ( ! $allow_reuse && in_array( $new_question_id, self::used_question_ids( (int) $alloc['competition_id'], (int) $alloc['round_id'] ), true ) ) {
				return new WP_Error( 'tqc_question_used', __( 'That question was already used in an earlier round of this competition.', 'tqc' ), array( 'status' => 409 ) );
			}
			$ok = $wpdb->update( $t, array(
				'qsm_question_id'      => $new_question_id,
				'original_question_id' => (int) $alloc['original_question_id'] ? (int) $alloc['original_question_id'] : (int) $alloc['qsm_question_id'],
				'snapshot'             => TQC_Database::json_encode( $snap ),
				'updated_at'           => TQC_Database::now(),
			), array( 'id' => (int) $alloc['id'] ) );
			if ( false === $ok ) {
				return new WP_Error( 'tqc_db', __( 'Could not replace the question.', 'tqc' ), array( 'status' => 500 ) );
			}
			TQC_Event_Logger::log( (int) $alloc['competition_id'], 'allocation_replaced', array( 'allocation_id' => (int) $alloc['id'], 'from' => (int) $alloc['qsm_question_id'], 'to' => $new_question_id ), (int) $alloc['round_id'] );
			return true;
		} );
	}

	/**
	 * Re-read each allocated question from QSM at round start. If a question was deleted or QSM is
	 * unavailable, the earlier snapshot is kept so the round can still be played.
	 *
	 * @return array list of allocation IDs whose source question is missing.
	 */
	public static function refresh_snapshots( $round_id ) {
		global $wpdb;
		$missing = array();
		$t       = TQC_Database::table( 'question_allocations' );
		foreach ( self::for_round( $round_id ) as $a ) {
			$fresh = TQC_QSM_Adapter::is_available() ? TQC_QSM_Adapter::get_question( $a['qsm_question_id'] ) : null;
			if ( $fresh && $fresh['supported'] ) {
				$wpdb->update( $t, array( 'snapshot' => TQC_Database::json_encode( $fresh ), 'updated_at' => TQC_Database::now() ), array( 'id' => $a['id'] ) );
			} else {
				$missing[] = $a['id'];
			}
		}
		return $missing;
	}

	/**
	 * Server-side check at round start: every saved allocation must still lie inside the round's
	 * categories. (A question's QSM category can be edited after allocation; such a round has to be
	 * re-allocated rather than quietly played with an out-of-category question.)
	 *
	 * @return true|WP_Error
	 */
	public static function verify_categories( $round ) {
		$c   = TQC_Competition_Manager::get( $round['competition_id'] );
		$eff = TQC_Round_Manager::effective_categories( $round, $c );
		if ( 'selected' !== $eff['mode'] ) {
			return true;
		}
		$ok = TQC_QSM_Adapter::validate_categories( $eff['mode'], $eff['categories'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$eligible = array_flip( TQC_QSM_Adapter::pool_ids( array( 'categories' => $eff['categories'], 'category_mode' => 'selected' ) ) );
		$outside  = array();
		foreach ( self::for_round( $round['id'] ) as $a ) {
			if ( (int) $a['team_id'] < 1 ) {
				continue; // general audience rows follow their own category
			}
			if ( ! isset( $eligible[ $a['qsm_question_id'] ] ) ) {
				$outside[] = '#' . $a['qsm_question_id'];
			}
		}
		if ( $outside ) {
			return new WP_Error(
				'tqc_category_mismatch',
				/* translators: 1: question ids, 2: categories */
				sprintf( __( 'Question(s) %1$s are no longer in the round\'s categories (%2$s). Re-allocate the round before starting it.', 'tqc' ), implode( ', ', $outside ), implode( ', ', $eff['categories'] ) ),
				array( 'status' => 409 )
			);
		}
		return true;
	}

	/** Allocations whose QSM question is no longer available (admin warning). */
	public static function missing_sources( $round_id ) {
		$missing = array();
		foreach ( self::for_round( $round_id ) as $a ) {
			if ( ! TQC_QSM_Adapter::is_available() || ! TQC_QSM_Adapter::question_exists( $a['qsm_question_id'] ) ) {
				$missing[] = $a['id'];
			}
		}
		return $missing;
	}
}
