<?php
/**
 * Competition CRUD, settings, lifecycle validation.
 * Status flow: draft -> ready -> active <-> paused -> completed. Archiving is a separate flag.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Competition_Manager {

	const STATUSES = array( 'draft', 'ready', 'active', 'paused', 'completed' );

	public static function default_settings() {
		return array(
			'time_limit'     => 30,
			'scoring'        => array(
				'correct'             => 10,
				'incorrect'           => 0,
				'timeout'             => 0,
				'speed_bonus_points'  => 0,
				'speed_bonus_seconds' => 0,
			),
			'exclude_used'   => 1,
			'public_results' => 0,
			// Presentation screen: seconds after the question appears before option A shows, and between options.
			// General audience: an extra question (own QSM category, no points) after every N team questions.
			'general_enabled' => 0,
			'general_every'   => 6,
			'general_category' => '',
			'option_first'   => 5,
			'option_gap'     => 3,
			// A permanent read-only live-screen link that needs no token (opt-in per competition).
			'public_screen'  => 0,
			'auto_start_turn' => 1,
			'sound_enabled'  => 1,
			// v2: live round scores stay private on the presentation screen unless the host shows the
			// scoreboard or this is switched on. Published results and the final leaderboard always show.
			'live_scoreboard' => 0,
		);
	}

	public static function sanitize_scoring( $in, $base = array() ) {
		$in  = is_array( $in ) ? $in : array();
		$out = is_array( $base ) ? $base : array();
		foreach ( array( 'correct', 'incorrect', 'timeout', 'speed_bonus_points', 'speed_bonus_seconds' ) as $k ) {
			if ( isset( $in[ $k ] ) && '' !== $in[ $k ] ) {
				$out[ $k ] = max( -1000, min( 1000, (int) $in[ $k ] ) );
			}
		}
		if ( isset( $out['speed_bonus_seconds'] ) ) {
			$out['speed_bonus_seconds'] = max( 0, (int) $out['speed_bonus_seconds'] );
		}
		return $out;
	}

	public static function sanitize_settings( $in, $existing = null ) {
		$base = self::default_settings();
		if ( is_array( $existing ) ) {
			$base = array_replace_recursive( $base, $existing );
		}
		$in = is_array( $in ) ? $in : array();
		if ( isset( $in['time_limit'] ) ) {
			$base['time_limit'] = max( 5, min( 3600, (int) $in['time_limit'] ) );
		}
		if ( isset( $in['general_every'] ) && is_numeric( $in['general_every'] ) ) {
			$base['general_every'] = max( 1, min( 50, (int) $in['general_every'] ) );
		}
		if ( isset( $in['general_category'] ) ) {
			$base['general_category'] = sanitize_text_field( (string) $in['general_category'] );
		}
		foreach ( array( 'option_first', 'option_gap' ) as $k ) {
			if ( isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ) {
				$base[ $k ] = round( max( 0, min( 60, (float) $in[ $k ] ) ), 1 );
			}
		}
		if ( isset( $in['scoring'] ) ) {
			$base['scoring'] = self::sanitize_scoring( $in['scoring'], $base['scoring'] );
		}
		foreach ( array( 'exclude_used', 'public_results', 'public_screen', 'general_enabled', 'auto_start_turn', 'sound_enabled', 'live_scoreboard' ) as $flag ) {
			if ( array_key_exists( $flag, $in ) ) {
				$base[ $flag ] = empty( $in[ $flag ] ) ? 0 : 1;
			}
		}
		return $base;
	}

	/** Decode a DB row. */
	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row['id']       = (int) $row['id'];
		$row['logo_id']  = (int) $row['logo_id'];
		$row['settings'] = self::sanitize_settings( array(), TQC_Database::json_decode( $row['settings'] ) );
		$row['pool']     = TQC_QSM_Adapter::sanitize_pool( TQC_Database::json_decode( $row['pool'] ) );
		$row['logo_url'] = $row['logo_id'] ? (string) wp_get_attachment_image_url( $row['logo_id'], 'medium' ) : '';
		$row['archived'] = ! empty( $row['archived_at'] );
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id < 1 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'competitions' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return self::hydrate( $row );
	}

	/**
	 * @param array $args status, archived (false|true|'all'), search, limit, offset
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$t     = TQC_Database::table( 'competitions' );
		$where = array( '1=1' );
		$vals  = array();
		$arch  = $args['archived'] ?? false;
		if ( 'all' !== $arch ) {
			$where[] = $arch ? 'archived_at IS NOT NULL' : 'archived_at IS NULL';
		}
		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$where[] = 'title LIKE %s';
			$vals[]  = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}
		$limit  = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$sql    = 'SELECT * FROM ' . $t . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * @param array $data title, description, logo_id, start_date, num_rounds, team_ids, settings, pool
	 * @return int|WP_Error
	 */
	public static function create( $data ) {
		global $wpdb;
		$title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';
		if ( '' === $title ) {
			return new WP_Error( 'tqc_invalid', __( 'A competition title is required.', 'tqc' ), array( 'status' => 400 ) );
		}
		$num_rounds = max( 1, min( 50, (int) ( $data['num_rounds'] ?? 1 ) ) );
		$cat        = TQC_Round_Manager::category_config( $data['pool'] ?? array() );
		$cat_ok     = TQC_QSM_Adapter::validate_categories( $cat['mode'], $cat['categories'] );
		if ( is_wp_error( $cat_ok ) ) {
			return $cat_ok;
		}
		$settings   = self::sanitize_settings( $data['settings'] ?? array() );
		$now        = TQC_Database::now();
		$ok         = $wpdb->insert(
			TQC_Database::table( 'competitions' ),
			array(
				'title'       => $title,
				'description' => wp_kses_post( $data['description'] ?? '' ),
				'logo_id'     => absint( $data['logo_id'] ?? 0 ),
				'start_date'  => self::clean_date( $data['start_date'] ?? '' ),
				'status'      => 'draft',
				'settings'    => TQC_Database::json_encode( $settings ),
				'pool'        => TQC_Database::json_encode( TQC_QSM_Adapter::sanitize_pool( $data['pool'] ?? array() ) ),
				'created_by'  => get_current_user_id(),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'tqc_db', __( 'Could not create the competition.', 'tqc' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		TQC_State_Manager::ensure( $id );
		TQC_Round_Manager::ensure_rounds( $id, $num_rounds );
		if ( ! empty( $data['team_ids'] ) ) {
			TQC_Team_Manager::set_competition_teams( $id, (array) $data['team_ids'] );
		}
		TQC_Event_Logger::log( $id, 'competition_created', array( 'title' => $title ) );
		return $id;
	}

	private static function clean_date( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$ts = strtotime( $value );
		return $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : null;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( 'completed' === $c['status'] ) {
			return new WP_Error( 'tqc_locked', __( 'A completed competition cannot be edited. Duplicate it instead.', 'tqc' ), array( 'status' => 409 ) );
		}
		$upd = array( 'updated_at' => TQC_Database::now() );
		if ( isset( $data['title'] ) ) {
			$title = sanitize_text_field( $data['title'] );
			if ( '' === $title ) {
				return new WP_Error( 'tqc_invalid', __( 'A competition title is required.', 'tqc' ), array( 'status' => 400 ) );
			}
			$upd['title'] = $title;
		}
		if ( isset( $data['description'] ) ) {
			$upd['description'] = wp_kses_post( $data['description'] );
		}
		if ( isset( $data['logo_id'] ) ) {
			$upd['logo_id'] = absint( $data['logo_id'] );
		}
		if ( array_key_exists( 'start_date', $data ) ) {
			$upd['start_date'] = self::clean_date( $data['start_date'] );
		}
		if ( isset( $data['settings'] ) ) {
			$upd['settings'] = TQC_Database::json_encode( self::sanitize_settings( $data['settings'], $c['settings'] ) );
		}
		$categories_changed = false;
		if ( isset( $data['pool'] ) ) {
			$new_cat = TQC_Round_Manager::category_config( $data['pool'] );
			$cat_ok  = TQC_QSM_Adapter::validate_categories( $new_cat['mode'], $new_cat['categories'] );
			if ( is_wp_error( $cat_ok ) ) {
				return $cat_ok;
			}
			$categories_changed = TQC_Round_Manager::category_config( $c['pool'] ) !== $new_cat;
			$upd['pool']        = TQC_Database::json_encode( TQC_QSM_Adapter::sanitize_pool( $data['pool'] ) );
		}
		$wpdb->update( TQC_Database::table( 'competitions' ), $upd, array( 'id' => $c['id'] ) );
		if ( $categories_changed ) {
			// Rounds that have not started drop their saved draw (they will be re-drawn from the new
			// categories); rounds that have started keep the categories locked at their start.
			TQC_Round_Manager::invalidate_allocations( $c['id'] );
		}
		if ( isset( $data['num_rounds'] ) ) {
			$res = TQC_Round_Manager::ensure_rounds( $c['id'], max( 1, min( 50, (int) $data['num_rounds'] ) ), true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		TQC_Event_Logger::log( $c['id'], 'competition_updated', array_keys( $upd ) );
		return true;
	}

	public static function structure_locked( $competition ) {
		return in_array( $competition['status'], array( 'active', 'paused', 'completed' ), true );
	}

	/** Allowed lifecycle transitions (enforced server side). */
	public static function transition_allowed( $from, $to ) {
		$map = array(
			'draft'     => array( 'ready' ),
			'ready'     => array( 'draft', 'active' ),
			'active'    => array( 'paused', 'completed' ),
			'paused'    => array( 'active', 'completed' ),
			'completed' => array(),
		);
		return isset( $map[ $from ] ) && in_array( $to, $map[ $from ], true );
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$upd = array( 'status' => $status, 'updated_at' => TQC_Database::now() );
		if ( 'completed' === $status ) {
			$upd['completed_at'] = TQC_Database::now();
		}
		$wpdb->update( TQC_Database::table( 'competitions' ), $upd, array( 'id' => (int) $id ) );
	}

	/** draft <-> ready. Validates the setup is complete enough to run. */
	public static function mark_ready( $id ) {
		$c = self::get( $id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( ! self::transition_allowed( $c['status'], 'ready' ) ) {
			return new WP_Error( 'tqc_bad_state', __( 'Only a draft competition can be marked ready.', 'tqc' ), array( 'status' => 409 ) );
		}
		$problems = array();
		if ( count( TQC_Team_Manager::competition_teams( $c['id'] ) ) < 2 ) {
			$problems[] = __( 'Assign at least two teams.', 'tqc' );
		}
		$rounds = TQC_Round_Manager::all( $c['id'] );
		if ( ! $rounds ) {
			$problems[] = __( 'Create at least one round.', 'tqc' );
		}
		if ( $problems ) {
			return new WP_Error( 'tqc_not_ready', implode( ' ', $problems ), array( 'status' => 409, 'problems' => $problems ) );
		}
		self::set_status( $c['id'], 'ready' );
		TQC_Event_Logger::log( $c['id'], 'status_ready' );
		TQC_State_Manager::bump( $c['id'] );
		return true;
	}

	public static function mark_draft( $id ) {
		$c = self::get( $id );
		if ( ! $c || ! self::transition_allowed( $c['status'], 'draft' ) ) {
			return new WP_Error( 'tqc_bad_state', __( 'Only a ready competition can return to draft.', 'tqc' ), array( 'status' => 409 ) );
		}
		self::set_status( $c['id'], 'draft' );
		TQC_Event_Logger::log( $c['id'], 'status_draft' );
		TQC_State_Manager::bump( $c['id'] );
		return true;
	}

	public static function archive( $id, $archive = true ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( $archive && in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
			return new WP_Error( 'tqc_bad_state', __( 'Complete the competition before archiving it.', 'tqc' ), array( 'status' => 409 ) );
		}
		$wpdb->update( TQC_Database::table( 'competitions' ), array( 'archived_at' => $archive ? TQC_Database::now() : null, 'updated_at' => TQC_Database::now() ), array( 'id' => $c['id'] ) );
		TQC_Event_Logger::log( $c['id'], $archive ? 'archived' : 'unarchived' );
		return true;
	}

	/** Copy configuration (teams, rounds, settings). No allocations, scores or history. */
	public static function duplicate( $id ) {
		$c = self::get( $id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$new_id = self::create(
			array(
				/* translators: %s: original title */
				'title'       => sprintf( __( 'Copy of %s', 'tqc' ), $c['title'] ),
				'description' => $c['description'],
				'logo_id'     => $c['logo_id'],
				'start_date'  => '',
				'num_rounds'  => 1,
				'settings'    => $c['settings'],
				'pool'        => $c['pool'],
			)
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		// Replace auto-created round with copies of the originals.
		global $wpdb;
		$wpdb->delete( TQC_Database::table( 'rounds' ), array( 'competition_id' => $new_id ) );
		foreach ( TQC_Round_Manager::regular( $c['id'] ) as $r ) {
			TQC_Round_Manager::create( $new_id, array(
				'qsm_quiz_id'        => $r['qsm_quiz_id'],
				'title'              => $r['title'],
				'questions_per_team' => $r['questions_per_team'],
				'time_limit'         => $r['time_limit'],
				'scoring'            => $r['scoring'],
				'pool'               => $r['pool'],
				'qual_mode'          => $r['qual_mode'],
				'qual_n'             => $r['qual_n'],
				'qual_min_score'     => $r['qual_min_score'],
				'tiebreak'           => $r['tiebreak'],
				'rank_basis'         => $r['rank_basis'],
			) );
		}
		$ids = array();
		foreach ( TQC_Team_Manager::competition_teams( $c['id'] ) as $t ) {
			$ids[] = $t['id'];
		}
		TQC_Team_Manager::set_competition_teams( $new_id, $ids );
		TQC_Event_Logger::log( $new_id, 'competition_duplicated', array( 'source' => $c['id'] ) );
		return $new_id;
	}

	/** Permanently delete a competition and all of its data. */
	public static function delete( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( in_array( $c['status'], array( 'active', 'paused' ), true ) ) {
			return new WP_Error( 'tqc_bad_state', __( 'A live competition cannot be deleted. Complete it first.', 'tqc' ), array( 'status' => 409 ) );
		}
		$cid = $c['id'];
		foreach ( array( 'competition_teams', 'rounds', 'question_allocations', 'turns', 'answers', 'scores', 'game_state', 'events', 'tokens' ) as $tbl ) {
			$wpdb->delete( TQC_Database::table( $tbl ), array( 'competition_id' => $cid ) );
		}
		$wpdb->delete( TQC_Database::table( 'competitions' ), array( 'id' => $cid ) );
		return true;
	}

	/** Summary counts for list screens. */
	public static function counts( $id ) {
		global $wpdb;
		$id = (int) $id;
		return array(
			'teams'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . TQC_Database::table( 'competition_teams' ) . ' WHERE competition_id = %d', $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL
			'rounds' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . TQC_Database::table( 'rounds' ) . " WHERE competition_id = %d AND kind = 'regular'", $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL
		);
	}

	/** Winner(s) of a completed competition, for history. */
	public static function winner( $competition ) {
		if ( 'completed' !== $competition['status'] ) {
			return null;
		}
		$lb = TQC_Scoring_Engine::leaderboard( $competition['id'] );
		return $lb ? $lb[0] : null;
	}
}
