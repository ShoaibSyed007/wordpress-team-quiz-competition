<?php
/**
 * Teams are plain records managed by administrators. No WordPress users, no registration.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Team_Manager {

	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row['id']       = (int) $row['id'];
		$row['logo_id']  = (int) $row['logo_id'];
		$row['logo_url'] = $row['logo_id'] ? (string) wp_get_attachment_image_url( $row['logo_id'], 'medium' ) : '';
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'teams' ) . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function all( $search = '' ) {
		global $wpdb;
		$t = TQC_Database::table( 'teams' );
		if ( '' !== $search ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE name LIKE %s ORDER BY sort_order ASC, id ASC", '%' . $wpdb->esc_like( $search ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY sort_order ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	public static function create( $data ) {
		global $wpdb;
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'tqc_invalid', __( 'A team name is required.', 'tqc' ), array( 'status' => 400 ) );
		}
		$t     = TQC_Database::table( 'teams' );
		$order = 1 + (int) $wpdb->get_var( "SELECT MAX(sort_order) FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$now   = TQC_Database::now();
		$ok    = $wpdb->insert(
			$t,
			array(
				'uid'         => strtolower( wp_generate_password( 12, false, false ) ),
				'name'        => $name,
				'description' => sanitize_textarea_field( $data['description'] ?? '' ),
				'logo_id'     => absint( $data['logo_id'] ?? 0 ),
				'color'       => TQC_Security::clean_color( $data['color'] ?? '' ),
				'sort_order'  => $order,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'tqc_db', __( 'Could not create the team.', 'tqc' ), array( 'status' => 500 ) );
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$team = self::get( $id );
		if ( ! $team ) {
			return new WP_Error( 'tqc_not_found', __( 'Team not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$upd = array( 'updated_at' => TQC_Database::now() );
		if ( isset( $data['name'] ) ) {
			$name = sanitize_text_field( $data['name'] );
			if ( '' === $name ) {
				return new WP_Error( 'tqc_invalid', __( 'A team name is required.', 'tqc' ), array( 'status' => 400 ) );
			}
			$upd['name'] = $name;
		}
		if ( isset( $data['description'] ) ) {
			$upd['description'] = sanitize_textarea_field( $data['description'] );
		}
		if ( isset( $data['logo_id'] ) ) {
			$upd['logo_id'] = absint( $data['logo_id'] );
		}
		if ( isset( $data['color'] ) ) {
			$upd['color'] = TQC_Security::clean_color( $data['color'] );
		}
		$wpdb->update( TQC_Database::table( 'teams' ), $upd, array( 'id' => $team['id'] ) );
		return true;
	}

	/** Competitions (non-draft/ready) that use this team. */
	private static function locked_usage( $team_id ) {
		global $wpdb;
		$ct = TQC_Database::table( 'competition_teams' );
		$c  = TQC_Database::table( 'competitions' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ct} ct INNER JOIN {$c} c ON c.id = ct.competition_id WHERE ct.team_id = %d AND c.status NOT IN ('draft','ready')", $team_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function delete( $id ) {
		global $wpdb;
		$team = self::get( $id );
		if ( ! $team ) {
			return new WP_Error( 'tqc_not_found', __( 'Team not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( self::locked_usage( $team['id'] ) ) {
			return new WP_Error( 'tqc_in_use', __( 'This team took part in a started or completed competition, so it is kept for history and cannot be deleted.', 'tqc' ), array( 'status' => 409 ) );
		}
		$ct = TQC_Database::table( 'competition_teams' );
		$cids = $wpdb->get_col( $wpdb->prepare( "SELECT competition_id FROM {$ct} WHERE team_id = %d", $team['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$wpdb->delete( $ct, array( 'team_id' => $team['id'] ) );
		foreach ( (array) $cids as $cid ) {
			TQC_Round_Manager::invalidate_allocations( (int) $cid );
		}
		$wpdb->delete( TQC_Database::table( 'teams' ), array( 'id' => $team['id'] ) );
		return true;
	}

	public static function reorder( $ordered_ids ) {
		global $wpdb;
		$t = TQC_Database::table( 'teams' );
		foreach ( array_values( array_map( 'absint', (array) $ordered_ids ) ) as $i => $id ) {
			$wpdb->update( $t, array( 'sort_order' => $i + 1 ), array( 'id' => $id ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Competition membership                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Teams of a competition in turn order, with their status.
	 *
	 * @param string|array $status optional filter ('active', 'eliminated' ...)
	 */
	public static function competition_teams( $competition_id, $status = null ) {
		global $wpdb;
		$ct   = TQC_Database::table( 'competition_teams' );
		$t    = TQC_Database::table( 'teams' );
		$sql  = "SELECT t.*, ct.sort_order AS turn_order, ct.status AS comp_status, ct.eliminated_round_id FROM {$ct} ct INNER JOIN {$t} t ON t.id = ct.team_id WHERE ct.competition_id = %d";
		$args = array( $competition_id );
		if ( $status ) {
			$status = (array) $status;
			$sql   .= ' AND ct.status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
			$args   = array_merge( $args, $status );
		}
		$sql .= ' ORDER BY ct.sort_order ASC, ct.id ASC';
		return array_map( array( __CLASS__, 'hydrate' ), (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Ensure structure edits are allowed. */
	private static function check_editable( $competition_id ) {
		$c = TQC_Competition_Manager::get( $competition_id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( TQC_Competition_Manager::structure_locked( $c ) ) {
			return new WP_Error( 'tqc_locked', __( 'Teams cannot be changed once the competition has started.', 'tqc' ), array( 'status' => 409 ) );
		}
		return $c;
	}

	/** Replace the competition's team list (order preserved). */
	public static function set_competition_teams( $competition_id, $team_ids ) {
		global $wpdb;
		$c = self::check_editable( $competition_id );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$ct    = TQC_Database::table( 'competition_teams' );
		$ids   = array();
		foreach ( (array) $team_ids as $id ) {
			$id = absint( $id );
			if ( $id && self::get( $id ) && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		$existing = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT team_id FROM {$ct} WHERE competition_id = %d", $competition_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$changed  = $existing !== $ids && ( array_diff( $existing, $ids ) || array_diff( $ids, $existing ) );
		foreach ( array_diff( $existing, $ids ) as $remove ) {
			$wpdb->delete( $ct, array( 'competition_id' => $competition_id, 'team_id' => $remove ) );
		}
		foreach ( $ids as $i => $id ) {
			if ( in_array( $id, $existing, true ) ) {
				$wpdb->update( $ct, array( 'sort_order' => $i + 1 ), array( 'competition_id' => $competition_id, 'team_id' => $id ) );
			} else {
				$wpdb->insert( $ct, array( 'competition_id' => $competition_id, 'team_id' => $id, 'sort_order' => $i + 1, 'status' => 'active', 'created_at' => TQC_Database::now() ) );
			}
		}
		if ( $changed ) {
			TQC_Round_Manager::invalidate_allocations( $competition_id );
		}
		TQC_Event_Logger::log( $competition_id, 'teams_set', array( 'team_ids' => $ids ) );
		return true;
	}

	public static function add_to_competition( $competition_id, $team_id ) {
		$ids = array_map( function ( $t ) {
			return $t['id'];
		}, self::competition_teams( $competition_id ) );
		$ids[] = (int) $team_id;
		return self::set_competition_teams( $competition_id, $ids );
	}

	public static function remove_from_competition( $competition_id, $team_id ) {
		$ids = array_filter( array_map( function ( $t ) {
			return $t['id'];
		}, self::competition_teams( $competition_id ) ), function ( $i ) use ( $team_id ) {
			return (int) $i !== (int) $team_id;
		} );
		return self::set_competition_teams( $competition_id, array_values( $ids ) );
	}

	public static function reorder_in_competition( $competition_id, $ordered_ids ) {
		return self::set_competition_teams( $competition_id, $ordered_ids );
	}

	public static function set_status( $competition_id, $team_id, $status, $round_id = 0 ) {
		global $wpdb;
		$wpdb->update(
			TQC_Database::table( 'competition_teams' ),
			array( 'status' => $status, 'eliminated_round_id' => 'eliminated' === $status ? (int) $round_id : 0 ),
			array( 'competition_id' => (int) $competition_id, 'team_id' => (int) $team_id )
		);
	}
}
