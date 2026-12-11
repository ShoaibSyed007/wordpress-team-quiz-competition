<?php
/**
 * Capabilities, read-only display tokens, rate limiting, permission callbacks.
 *
 * Authorization model:
 *  - tqc_manage : create/edit competitions, teams, rounds, allocations (administrators).
 *  - tqc_host   : run a live competition (administrators; can be granted to other roles).
 *  - display token : read-only, per competition, hashed at rest, expiring, revocable.
 * Competition IDs are never treated as authorization.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Security {

	const CAP_MANAGE = 'tqc_manage';
	const CAP_HOST   = 'tqc_host';

	public static function register_caps() {
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP_MANAGE );
			$role->add_cap( self::CAP_HOST );
		}
	}

	public static function can_manage() {
		return current_user_can( self::CAP_MANAGE ) || current_user_can( 'manage_options' );
	}

	public static function can_host() {
		return current_user_can( self::CAP_HOST ) || current_user_can( 'manage_options' );
	}

	/* ------------------------------------------------------------------ */
	/* REST permission callbacks                                           */
	/* ------------------------------------------------------------------ */

	private static function deny( $logged_in_msg = null ) {
		return new WP_Error(
			is_user_logged_in() ? 'tqc_forbidden' : 'tqc_unauthenticated',
			$logged_in_msg ? $logged_in_msg : __( 'You are not allowed to perform this action.', 'tqc' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	public static function permission_manage() {
		return self::can_manage() ? true : self::deny();
	}

	public static function permission_host() {
		return self::can_host() ? true : self::deny();
	}

	/**
	 * Read access to public display data: a host/manager, or a valid token for this competition.
	 * Anonymous callers are rate limited, and repeated bad tokens are throttled.
	 */
	public static function permission_display( WP_REST_Request $request ) {
		return self::check_display_access( (int) $request['id'], $request, false, true );
	}

	public static function permission_public_results( WP_REST_Request $request ) {
		return self::check_display_access( (int) $request['id'], $request, true );
	}

	/** Display permission for a route whose {id} is a round: resolve its competition first. */
	public static function permission_round_results( WP_REST_Request $request ) {
		$round = TQC_Round_Manager::get( (int) $request['id'] );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		return self::check_display_access( $round['competition_id'], $request, true );
	}

	public static function check_display_access( $competition_id, WP_REST_Request $request, $public_ok = false, $screen_ok = false ) {
		if ( self::can_host() || self::can_manage() ) {
			return true;
		}
		$token = self::request_token( $request );
		if ( ! self::rate_limit( 'bad_' . self::client_ip(), 30, 60, true ) ) {
			return new WP_Error( 'tqc_rate_limited', __( 'Too many requests.', 'tqc' ), array( 'status' => 429 ) );
		}
		if ( $token && self::verify_token( $competition_id, $token ) ) {
			if ( ! self::rate_limit( 'disp_' . md5( $token . self::client_ip() ), 240, 60 ) ) {
				return new WP_Error( 'tqc_rate_limited', __( 'Too many requests.', 'tqc' ), array( 'status' => 429 ) );
			}
			return true;
		}
		// The live screen itself, when the host enabled the public live link for this competition.
		if ( $screen_ok && self::public_screen_enabled( $competition_id ) ) {
			if ( ! self::rate_limit( 'pubscreen_' . md5( self::client_ip() ), 240, 60 ) ) {
				return new WP_Error( 'tqc_rate_limited', __( 'Too many requests.', 'tqc' ), array( 'status' => 429 ) );
			}
			return true;
		}
		// Public results (leaderboards) may be allowed per competition.
		if ( $public_ok && self::public_results_enabled( $competition_id ) ) {
			return true;
		}
		self::rate_limit( 'bad_' . self::client_ip(), 30, 60 ); // count the failure
		return new WP_Error( 'tqc_invalid_token', __( 'A valid display token is required.', 'tqc' ), array( 'status' => 401 ) );
	}

	public static function public_screen_enabled( $competition_id ) {
		$c = TQC_Competition_Manager::get( $competition_id );
		return $c && ! empty( $c['settings']['public_screen'] );
	}

	public static function public_results_enabled( $competition_id ) {
		$c = TQC_Competition_Manager::get( $competition_id );
		return $c && ! empty( $c['settings']['public_results'] );
	}

	/* ------------------------------------------------------------------ */
	/* Tokens                                                              */
	/* ------------------------------------------------------------------ */

	public static function request_token( WP_REST_Request $request ) {
		$token = $request->get_header( 'X-TQC-Token' );
		if ( ! $token ) {
			$token = $request->get_param( 'token' );
		}
		$token = is_string( $token ) ? preg_replace( '/[^A-Za-z0-9]/', '', $token ) : '';
		return substr( $token, 0, 80 );
	}

	private static function hash_token( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Create a display token. The plain token is returned once and never stored.
	 *
	 * @return array|WP_Error { id, token }
	 */
	public static function create_token( $competition_id, $label = '', $ttl_hours = 72 ) {
		global $wpdb;
		$token   = wp_generate_password( 40, false, false );
		$expires = $ttl_hours > 0 ? gmdate( 'Y-m-d H:i:s', time() + (int) $ttl_hours * HOUR_IN_SECONDS ) : null;
		$ok      = $wpdb->insert(
			TQC_Database::table( 'tokens' ),
			array(
				'competition_id' => (int) $competition_id,
				'type'           => 'display',
				'token_hash'     => self::hash_token( $token ),
				'label'          => sanitize_text_field( $label ),
				'expires_at'     => $expires,
				'created_by'     => get_current_user_id(),
				'created_at'     => TQC_Database::now(),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'tqc_db', __( 'Could not create the token.', 'tqc' ) );
		}
		$token_id = (int) $wpdb->insert_id; // read before the event-log insert overwrites it
		TQC_Event_Logger::log( $competition_id, 'token_created', array( 'label' => $label, 'expires_at' => $expires ) );
		return array( 'id' => $token_id, 'token' => $token, 'expires_at' => $expires );
	}

	public static function verify_token( $competition_id, $token ) {
		global $wpdb;
		if ( ! $token || strlen( $token ) < 20 ) {
			return false;
		}
		$t   = TQC_Database::table( 'tokens' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token_hash = %s", self::hash_token( $token ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row || (int) $row['competition_id'] !== (int) $competition_id || ! empty( $row['revoked_at'] ) ) {
			return false;
		}
		if ( ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] . ' UTC' ) < time() ) {
			return false;
		}
		if ( empty( $row['last_used_at'] ) || strtotime( $row['last_used_at'] . ' UTC' ) < time() - 300 ) {
			$wpdb->update( $t, array( 'last_used_at' => TQC_Database::now() ), array( 'id' => $row['id'] ) );
		}
		return true;
	}

	public static function revoke_token( $token_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'tokens' ) . ' WHERE id = %d', $token_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return false;
		}
		$wpdb->update( TQC_Database::table( 'tokens' ), array( 'revoked_at' => TQC_Database::now() ), array( 'id' => (int) $token_id ) );
		TQC_Event_Logger::log( (int) $row['competition_id'], 'token_revoked', array( 'token_id' => (int) $token_id ) );
		return true;
	}

	public static function list_tokens( $competition_id ) {
		global $wpdb;
		$t = TQC_Database::table( 'tokens' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id,label,expires_at,revoked_at,last_used_at,created_at FROM {$t} WHERE competition_id = %d ORDER BY id DESC", $competition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ------------------------------------------------------------------ */
	/* Rate limiting (transient counters; best effort)                     */
	/* ------------------------------------------------------------------ */

	public static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? preg_replace( '/[^0-9a-fA-F:\.]/', '', wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
	}

	/**
	 * @param string $key      bucket key
	 * @param int    $limit    allowed hits per window
	 * @param int    $window   seconds
	 * @param bool   $peek     if true, only check, do not count
	 * @return bool true if allowed
	 */
	public static function rate_limit( $key, $limit, $window, $peek = false ) {
		$name  = 'tqc_rl_' . md5( $key );
		$count = (int) get_transient( $name );
		if ( $count >= $limit ) {
			return false;
		}
		if ( ! $peek ) {
			set_transient( $name, $count + 1, $window );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Sanitizers                                                          */
	/* ------------------------------------------------------------------ */

	public static function clean_color( $color ) {
		$color = sanitize_hex_color( (string) $color );
		return $color ? $color : '';
	}
}
