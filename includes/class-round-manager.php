<?php
/**
 * Round CRUD. Round status: draft -> allocated -> active -> review -> completed.
 *
 * Multi-round system (schema v2):
 *  - kind 'regular' (Round 1, Semi Final, Final ...) or 'reserve' (tie-breaker quiz for teams that
 *    tied in parent_round_id).
 *  - qsm_quiz_id: the QSM quiz this round draws its questions from (0 = legacy pool settings).
 *  - team_ids: the teams the host selected for this round (empty = all active competition teams).
 *  - review = "ended, results private"; completed + published_at = "results published".
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Round_Manager {

	const QUAL_MODES = array( 'top_n', 'min_score', 'combined', 'manual' );
	const TIEBREAKS  = array( 'score', 'correct', 'incorrect', 'manual' );
	const KINDS      = array( 'regular', 'reserve' );
	const DECISIONS  = array( 'qualified', 'disqualified' );

	public static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'competition_id', 'round_number', 'questions_per_team', 'time_limit', 'qual_n', 'qual_min_score' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		$row['kind']            = ( isset( $row['kind'] ) && 'reserve' === $row['kind'] ) ? 'reserve' : 'regular';
		$row['parent_round_id'] = (int) ( $row['parent_round_id'] ?? 0 );
		$row['qsm_quiz_id']     = (int) ( $row['qsm_quiz_id'] ?? 0 );
		$row['team_ids']        = array_values( array_filter( array_map( 'intval', (array) TQC_Database::json_decode( $row['team_ids'] ?? '' ) ) ) );
		$decisions              = array();
		foreach ( (array) TQC_Database::json_decode( $row['decisions'] ?? '' ) as $tid => $d ) {
			if ( in_array( $d, self::DECISIONS, true ) ) {
				$decisions[ (int) $tid ] = $d;
			}
		}
		$row['decisions']    = $decisions;
		$row['published_at'] = $row['published_at'] ?? null;
		$row['scoring']  = TQC_Database::json_decode( $row['scoring'] );
		$row['pool']     = TQC_Database::json_decode( $row['pool'] );
		$tb              = TQC_Database::json_decode( $row['tiebreak'], null );
		$row['tiebreak'] = is_array( $tb ) && $tb ? $tb : array( 'score', 'correct', 'incorrect', 'manual' );
		$row['results']  = TQC_Database::json_decode( $row['results'] );
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'rounds' ) . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function all( $competition_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'rounds' ) . ' WHERE competition_id = %d ORDER BY round_number ASC', $competition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	public static function next_round( $round ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'rounds' ) . ' WHERE competition_id = %d AND round_number > %d ORDER BY round_number ASC LIMIT 1', $round['competition_id'], $round['round_number'] ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function sanitize( $data, $existing = array() ) {
		$out = array();
		if ( isset( $data['title'] ) ) {
			$out['title'] = sanitize_text_field( $data['title'] );
		}
		if ( isset( $data['questions_per_team'] ) ) {
			$out['questions_per_team'] = max( 1, min( 50, (int) $data['questions_per_team'] ) );
		}
		if ( isset( $data['time_limit'] ) ) {
			$out['time_limit'] = max( 5, min( 3600, (int) $data['time_limit'] ) );
		}
		if ( isset( $data['scoring'] ) ) {
			$out['scoring'] = TQC_Database::json_encode( TQC_Competition_Manager::sanitize_scoring( $data['scoring'], array() ) );
		}
		if ( isset( $data['pool'] ) ) {
			$pool = TQC_QSM_Adapter::sanitize_pool( $data['pool'] );
			if ( 'selected' !== $pool['category_mode'] ) {
				$pool['categories'] = array(); // 'inherit' and 'all' carry no list
				$pool['category_mode'] = 'inherit' === $pool['category_mode'] ? '' : $pool['category_mode'];
			}
			// An empty round pool means "inherit from the competition".
			$out['pool'] = $pool === TQC_QSM_Adapter::default_pool() ? '' : TQC_Database::json_encode( $pool );
		}
		if ( isset( $data['qual_mode'] ) && in_array( $data['qual_mode'], self::QUAL_MODES, true ) ) {
			$out['qual_mode'] = $data['qual_mode'];
		}
		if ( isset( $data['qual_n'] ) ) {
			$out['qual_n'] = max( 0, min( 1000, (int) $data['qual_n'] ) );
		}
		if ( isset( $data['qual_min_score'] ) ) {
			$out['qual_min_score'] = (int) $data['qual_min_score'];
		}
		if ( isset( $data['tiebreak'] ) ) {
			$tb = array_values( array_unique( array_filter( (array) $data['tiebreak'], function ( $t ) {
				return in_array( $t, self::TIEBREAKS, true );
			} ) ) );
			if ( ! in_array( 'score', $tb, true ) ) {
				array_unshift( $tb, 'score' );
			}
			$out['tiebreak'] = TQC_Database::json_encode( $tb );
		}
		if ( isset( $data['rank_basis'] ) && in_array( $data['rank_basis'], array( 'round', 'cumulative' ), true ) ) {
			$out['rank_basis'] = $data['rank_basis'];
		}
		if ( isset( $data['qsm_quiz_id'] ) ) {
			$out['qsm_quiz_id'] = absint( $data['qsm_quiz_id'] );
		}
		if ( isset( $data['team_ids'] ) ) {
			$ids             = array_values( array_unique( array_filter( array_map( 'absint', (array) $data['team_ids'] ) ) ) );
			$out['team_ids'] = $ids ? TQC_Database::json_encode( $ids ) : '';
		}
		return $out;
	}

	public static function create( $competition_id, $data = array() ) {
		global $wpdb;
		$c = TQC_Competition_Manager::get( $competition_id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		// Rounds (and reserve quizzes) can be added while the competition runs; never once it is completed.
		if ( 'completed' === $c['status'] ) {
			return new WP_Error( 'tqc_locked', __( 'Rounds cannot be added to a completed competition.', 'tqc' ), array( 'status' => 409 ) );
		}
		$kind   = ( isset( $data['kind'] ) && 'reserve' === $data['kind'] ) ? 'reserve' : 'regular';
		$parent = $kind === 'reserve' ? absint( $data['parent_round_id'] ?? 0 ) : 0;
		$t      = TQC_Database::table( 'rounds' );
		$number = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(round_number) FROM {$t} WHERE competition_id = %d", $competition_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		/* translators: %d round number (counting regular rounds only) */
		$default_title = sprintf( __( 'Round %d', 'tqc' ), count( self::regular( $competition_id ) ) + 1 );
		$clean         = self::sanitize( $data );
		$now           = TQC_Database::now();
		$row           = array_merge(
			array(
				'competition_id'     => (int) $competition_id,
				'round_number'       => $number,
				'title'              => $default_title,
				'questions_per_team' => 3,
				'time_limit'         => (int) $c['settings']['time_limit'],
				'status'             => 'draft',
				'kind'               => $kind,
				'parent_round_id'    => $parent,
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array_filter( $clean, function ( $v ) {
				return '' !== $v;
			} )
		);
		if ( empty( $row['title'] ) ) {
			$row['title'] = $default_title;
		}
		if ( ! $wpdb->insert( $t, $row ) ) {
			return new WP_Error( 'tqc_db', __( 'Could not create the round.', 'tqc' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		TQC_Event_Logger::log( $competition_id, 'round_created', array( 'round_number' => $number, 'kind' => $kind, 'parent_round_id' => $parent ), $id );
		return $id;
	}

	/** Make sure the competition has exactly $n rounds (only trailing draft rounds may be removed). */
	public static function ensure_rounds( $competition_id, $n, $shrink = false ) {
		$rounds = self::regular( $competition_id );
		while ( count( $rounds ) < $n ) {
			$id = self::create( $competition_id );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$rounds[] = array( 'id' => $id );
		}
		if ( $shrink && count( $rounds ) > $n ) {
			$rounds = self::regular( $competition_id );
			for ( $i = count( $rounds ) - 1; $i >= $n; $i-- ) {
				$res = self::delete( $rounds[ $i ]['id'] );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
			}
		}
		return true;
	}

	private static function editable( $round ) {
		return in_array( $round['status'], array( 'draft', 'allocated' ), true );
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$round = self::get( $id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( ! self::editable( $round ) ) {
			// Only qualification rules may change during review (before confirmation).
			$allowed = 'review' === $round['status'] ? array( 'qual_mode', 'qual_n', 'qual_min_score', 'tiebreak' ) : array();
			$data    = array_intersect_key( (array) $data, array_flip( $allowed ) );
			if ( ! $data ) {
				return new WP_Error( 'tqc_locked', __( 'This round has started and can no longer be edited.', 'tqc' ), array( 'status' => 409 ) );
			}
		}
		if ( isset( $data['qsm_quiz_id'] ) ) {
			$ok = self::check_quiz( $round, $data['qsm_quiz_id'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		if ( isset( $data['pool'] ) ) {
			$p  = TQC_QSM_Adapter::sanitize_pool( $data['pool'] );
			$ok = TQC_QSM_Adapter::validate_categories( $p['category_mode'], $p['categories'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		if ( isset( $data['team_ids'] ) ) {
			$valid = array_map( function ( $t ) {
				return (int) $t['id'];
			}, TQC_Team_Manager::competition_teams( $round['competition_id'] ) );
			$data['team_ids'] = array_values( array_intersect( array_map( 'absint', (array) $data['team_ids'] ), $valid ) );
		}
		$clean = self::sanitize( (array) $data );
		if ( isset( $clean['title'] ) && '' === $clean['title'] ) {
			unset( $clean['title'] );
		}
		if ( ! $clean ) {
			return true;
		}
		$clean['updated_at'] = TQC_Database::now();
		$wpdb->update( TQC_Database::table( 'rounds' ), $clean, array( 'id' => $round['id'] ) );
		// Changing quantity, pool, quiz or teams invalidates existing allocations.
		$after = self::get( $round['id'] );
		if ( 'allocated' === $round['status'] && ( $after['questions_per_team'] !== $round['questions_per_team'] || $after['pool'] !== $round['pool'] || $after['qsm_quiz_id'] !== $round['qsm_quiz_id'] || $after['team_ids'] !== $round['team_ids'] ) ) {
			self::clear_allocation( $round['id'] );
		}
		TQC_Event_Logger::log( $round['competition_id'], 'round_updated', array_keys( $clean ), $round['id'] );
		return true;
	}

	public static function delete( $id ) {
		global $wpdb;
		$round = self::get( $id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( ! self::editable( $round ) ) {
			return new WP_Error( 'tqc_locked', __( 'A started round cannot be deleted.', 'tqc' ), array( 'status' => 409 ) );
		}
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( $c && 'completed' === $c['status'] ) {
			return new WP_Error( 'tqc_locked', __( 'Rounds cannot be removed from a completed competition.', 'tqc' ), array( 'status' => 409 ) );
		}
		$st = TQC_State_Manager::row( $round['competition_id'] );
		if ( $st && (int) $st['current_round_id'] === $round['id'] ) {
			return new WP_Error( 'tqc_locked', __( 'The round currently shown on the live screen cannot be deleted.', 'tqc' ), array( 'status' => 409 ) );
		}
		self::clear_allocation( $round['id'] );
		$wpdb->delete( TQC_Database::table( 'rounds' ), array( 'id' => $round['id'] ) );
		// Renumber so numbers stay contiguous.
		foreach ( self::all( $round['competition_id'] ) as $i => $r ) {
			if ( $r['round_number'] !== $i + 1 ) {
				$wpdb->update( TQC_Database::table( 'rounds' ), array( 'round_number' => $i + 1 ), array( 'id' => $r['id'] ) );
			}
		}
		return true;
	}

	public static function set_status( $id, $status, $extra = array() ) {
		global $wpdb;
		$wpdb->update( TQC_Database::table( 'rounds' ), array_merge( array( 'status' => $status, 'updated_at' => TQC_Database::now() ), $extra ), array( 'id' => (int) $id ) );
	}

	/** Remove allocations for a round that has not started and reset it to draft. */
	public static function clear_allocation( $round_id ) {
		global $wpdb;
		$round = self::get( $round_id );
		if ( ! $round || ! self::editable( $round ) ) {
			return false;
		}
		$wpdb->delete( TQC_Database::table( 'question_allocations' ), array( 'round_id' => (int) $round_id ) );
		self::set_status( $round_id, 'draft' );
		return true;
	}

	/** Drop allocations of every not-yet-started round (used when the team set changes). */
	public static function invalidate_allocations( $competition_id ) {
		foreach ( self::all( $competition_id ) as $r ) {
			if ( self::editable( $r ) ) {
				self::clear_allocation( $r['id'] );
			}
		}
	}

	/** Effective scoring config: competition defaults overridden by the round. */
	public static function scoring_for( $round, $competition ) {
		return TQC_Competition_Manager::sanitize_scoring( $round['scoring'], $competition['settings']['scoring'] );
	}

	/**
	 * Effective question pool. Quiz / include / exclude settings come from the round when it has its own,
	 * else from the competition; the category restriction is resolved separately (effective_categories())
	 * and is ALWAYS applied, including to a round that draws from one QSM quiz.
	 */
	public static function pool_for( $round, $competition ) {
		$pool = TQC_QSM_Adapter::sanitize_pool( $round['pool'] );
		$eff  = self::effective_categories( $round, $competition );
		if ( ! empty( $round['qsm_quiz_id'] ) ) {
			// A selected QSM quiz is the round's whole question set (the round's exclude list still applies).
			$base = array( 'quiz_ids' => array( (int) $round['qsm_quiz_id'] ), 'include_ids' => array(), 'exclude_ids' => $pool['exclude_ids'] );
		} else {
			$own  = array_merge( $pool, array( 'categories' => array(), 'category_mode' => '', 'general_every' => '' ) );
			$base = $own === TQC_QSM_Adapter::default_pool() ? TQC_QSM_Adapter::sanitize_pool( $competition['pool'] ) : $pool;
		}
		$base['categories']    = $eff['categories'];
		$base['category_mode'] = $eff['mode'];
		$gen = trim( (string) ( $competition['settings']['general_category'] ?? '' ) );
		$base['exclude_categories'] = '' !== $gen ? array( $gen ) : array();
		return TQC_QSM_Adapter::sanitize_pool( $base );
	}

	/**
	 * How often this round asks a general audience question: after every N team questions.
	 * The round's own value wins (0 = none in this round); otherwise the competition's. 0 when the
	 * competition has general audience questions switched off.
	 */
	public static function general_every( $round, $competition ) {
		$s = isset( $competition['settings'] ) ? $competition['settings'] : array();
		if ( empty( $s['general_enabled'] ) || '' === trim( (string) ( $s['general_category'] ?? '' ) ) || 'reserve' === ( $round['kind'] ?? '' ) ) {
			return 0;
		}
		$rp = TQC_QSM_Adapter::sanitize_pool( is_array( $round['pool'] ?? null ) ? $round['pool'] : array() );
		if ( '' !== $rp['general_every'] ) {
			return (int) $rp['general_every'];
		}
		return max( 1, (int) ( $s['general_every'] ?? 6 ) );
	}

	/** Normalised category setting of a competition-level pool: mode 'all' | 'selected' + names. */
	public static function category_config( $pool ) {
		$p    = TQC_QSM_Adapter::sanitize_pool( $pool );
		$mode = in_array( $p['category_mode'], array( 'all', 'selected' ), true ) ? $p['category_mode'] : ( $p['categories'] ? 'selected' : 'all' );
		$cats = 'selected' === $mode ? $p['categories'] : array();
		sort( $cats );
		return array( 'mode' => $mode, 'categories' => $cats );
	}

	/**
	 * Which categories a round may draw from, and why.
	 *
	 *  - A round that has started uses the setting locked when it started, so later edits to the
	 *    competition (or anything else) cannot change what that round was drawn from.
	 *  - Otherwise the round's own override (all / selected), if it has one,
	 *  - otherwise the competition's setting.
	 *
	 * @return array { mode: all|selected, categories: string[], source: locked|round|competition }
	 */
	public static function effective_categories( $round, $competition ) {
		$raw = is_array( $round['pool'] ) ? $round['pool'] : array();
		if ( ! self::editable( $round ) && isset( $raw['locked']['mode'] ) ) {
			$l = $raw['locked'];
			return array( 'mode' => $l['mode'], 'categories' => array_values( (array) ( $l['categories'] ?? array() ) ), 'source' => 'locked' );
		}
		$rp = TQC_QSM_Adapter::sanitize_pool( $raw );
		if ( 'all' === $rp['category_mode'] ) {
			return array( 'mode' => 'all', 'categories' => array(), 'source' => 'round' );
		}
		if ( 'selected' === $rp['category_mode'] || ( '' === $rp['category_mode'] && $rp['categories'] ) ) {
			return array( 'mode' => 'selected', 'categories' => $rp['categories'], 'source' => 'round' );
		}
		$cc = self::category_config( $competition['pool'] );
		return array( 'mode' => $cc['mode'], 'categories' => $cc['categories'], 'source' => 'competition' );
	}

	/**
	 * Freeze the round's category setting at the moment it starts (called by the game controller).
	 */
	public static function lock_categories( $round_id ) {
		global $wpdb;
		$round = self::get( $round_id );
		if ( ! $round ) {
			return false;
		}
		$c   = TQC_Competition_Manager::get( $round['competition_id'] );
		$eff = self::effective_categories( $round, $c );
		$raw = is_array( $round['pool'] ) ? $round['pool'] : array();
		$raw['locked'] = array( 'mode' => $eff['mode'], 'categories' => $eff['categories'], 'at' => TQC_Database::now() );
		$wpdb->update( TQC_Database::table( 'rounds' ), array( 'pool' => TQC_Database::json_encode( $raw ) ), array( 'id' => (int) $round['id'] ) );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Multi-round helpers (schema v2)                                     */
	/* ------------------------------------------------------------------ */

	/** Regular (non-reserve) rounds, in order. */
	public static function regular( $competition_id ) {
		return array_values( array_filter( self::all( $competition_id ), function ( $r ) {
			return 'regular' === $r['kind'];
		} ) );
	}

	/** Reserve (tie-breaker) rounds created for a parent round. */
	public static function reserves_of( $parent_round_id ) {
		$parent = self::get( $parent_round_id );
		if ( ! $parent ) {
			return array();
		}
		return array_values( array_filter( self::all( $parent['competition_id'] ), function ( $r ) use ( $parent_round_id ) {
			return 'reserve' === $r['kind'] && (int) $r['parent_round_id'] === (int) $parent_round_id;
		} ) );
	}

	/** Results were published by the host (v2), or confirmed under v1. Forced completion is not a publication. */
	public static function is_published( $round ) {
		return $round && 'completed' === $round['status'] && ! empty( $round['published_at'] );
	}

	/** Not started yet (configuration may change). */
	public static function is_editable( $round ) {
		return self::editable( $round );
	}

	/**
	 * A QSM quiz may back only one regular round of a competition, and a reserve quiz must not reuse a
	 * regular round's quiz. Returns WP_Error on conflict.
	 */
	public static function check_quiz( $round, $quiz_id ) {
		$quiz_id = (int) $quiz_id;
		if ( $quiz_id < 1 ) {
			return true;
		}
		foreach ( self::all( $round['competition_id'] ) as $other ) {
			if ( (int) $other['id'] === (int) $round['id'] || (int) $other['qsm_quiz_id'] !== $quiz_id ) {
				continue;
			}
			if ( 'regular' === $other['kind'] ) {
				return new WP_Error(
					'tqc_quiz_in_use',
					/* translators: %s: round title */
					sprintf( __( 'This QSM quiz is already used by "%s". Every round needs its own quiz.', 'tqc' ), $other['title'] ),
					array( 'status' => 409 )
				);
			}
			if ( 'regular' === $round['kind'] ) {
				return new WP_Error(
					'tqc_quiz_in_use',
					/* translators: %s: round title */
					sprintf( __( 'This QSM quiz is reserved for the tie-breaker "%s". Choose a different quiz for a regular round.', 'tqc' ), $other['title'] ),
					array( 'status' => 409 )
				);
			}
		}
		return true;
	}

	/**
	 * Host-side round setup (title, QSM quiz, teams, questions per team, time limit). Only before the
	 * round starts. Changing teams, quiz or quantity discards a saved allocation.
	 *
	 * @return true|WP_Error
	 */
	public static function setup( $id, $data ) {
		$round = self::get( $id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( ! self::editable( $round ) ) {
			return new WP_Error( 'tqc_locked', __( 'This round has started and can no longer be changed.', 'tqc' ), array( 'status' => 409 ) );
		}
		$data = array_intersect_key( (array) $data, array_flip( array( 'title', 'qsm_quiz_id', 'team_ids', 'questions_per_team', 'time_limit' ) ) );
		if ( isset( $data['qsm_quiz_id'] ) ) {
			$ok = self::check_quiz( $round, $data['qsm_quiz_id'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		if ( isset( $data['team_ids'] ) ) {
			$valid = array();
			foreach ( TQC_Team_Manager::competition_teams( $round['competition_id'] ) as $t ) {
				$valid[] = (int) $t['id'];
			}
			$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $data['team_ids'] ) ) ) );
			if ( array_diff( $ids, $valid ) ) {
				return new WP_Error( 'tqc_invalid', __( 'Only teams assigned to this competition can take part.', 'tqc' ), array( 'status' => 400 ) );
			}
			if ( 'reserve' === $round['kind'] ) {
				$parent = self::get( $round['parent_round_id'] );
				$tied   = $parent ? TQC_Qualification_Engine::tied_team_ids( $parent ) : array();
				if ( array_diff( $ids, $tied ) ) {
					return new WP_Error( 'tqc_invalid', __( 'A reserve quiz can only include teams that tied in its round.', 'tqc' ), array( 'status' => 400 ) );
				}
			}
			if ( count( $ids ) < ( 'reserve' === $round['kind'] ? 2 : 1 ) ) {
				return new WP_Error( 'tqc_invalid', __( 'Select the participating teams (a reserve quiz needs at least two).', 'tqc' ), array( 'status' => 400 ) );
			}
			$data['team_ids'] = $ids;
		}
		$before = array( $round['qsm_quiz_id'], $round['team_ids'], $round['questions_per_team'] );
		$clean  = self::sanitize( $data );
		if ( isset( $clean['title'] ) && '' === $clean['title'] ) {
			unset( $clean['title'] );
		}
		if ( ! $clean ) {
			return true;
		}
		global $wpdb;
		$clean['updated_at'] = TQC_Database::now();
		$wpdb->update( TQC_Database::table( 'rounds' ), $clean, array( 'id' => $round['id'] ) );
		$after = self::get( $round['id'] );
		if ( 'allocated' === $round['status'] && $before !== array( $after['qsm_quiz_id'], $after['team_ids'], $after['questions_per_team'] ) ) {
			self::clear_allocation( $round['id'] );
		}
		TQC_Event_Logger::log( $round['competition_id'], 'round_setup', array_keys( $clean ), $round['id'] );
		TQC_State_Manager::bump( $round['competition_id'] );
		return true;
	}
}
