<?php
/**
 * Database layer: table names, schema, locking, JSON helpers.
 *
 * No foreign keys are used (not guaranteed on every host); integrity is enforced
 * with unique keys + application logic inside a per-competition lock.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Database {

	const SCHEMA_VERSION = 3;

	private static $held_locks = array();

	/** Prefixed table name, e.g. table('rounds') => wp_tqc_rounds. */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'tqc_' . $name;
	}

	public static function table_names() {
		return array( 'competitions', 'teams', 'competition_teams', 'rounds', 'question_allocations', 'turns', 'answers', 'scores', 'game_state', 'events', 'tokens' );
	}

	/** UTC datetime string for DB records. */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Epoch milliseconds (UTC). Source of truth for timers. */
	public static function now_ms() {
		return (int) round( microtime( true ) * 1000 );
	}

	public static function json_encode( $value ) {
		return wp_json_encode( $value );
	}

	public static function json_decode( $value, $default = array() ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $default;
		}
		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : $default;
	}

	/**
	 * CREATE TABLE statements for dbDelta (schema version 2).
	 *
	 * v2 (multi-round / reserve system) adds to rounds: kind, parent_round_id, qsm_quiz_id,
	 * team_ids, decisions, published_at. Existing rows default to kind = 'regular'.
	 */
	public static function schema() {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'tqc_';

		$sql   = array();
		$sql[] = "CREATE TABLE {$p}competitions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL DEFAULT '',
  description longtext NULL,
  logo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start_date datetime NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  settings longtext NULL,
  pool longtext NULL,
  archived_at datetime NULL DEFAULT NULL,
  completed_at datetime NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY archived_at (archived_at)
) $c;";

		$sql[] = "CREATE TABLE {$p}teams (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uid char(12) NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  logo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  color varchar(9) NOT NULL DEFAULT '',
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uid (uid),
  KEY sort_order (sort_order)
) $c;";

		$sql[] = "CREATE TABLE {$p}competition_teams (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  team_id bigint(20) unsigned NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'active',
  eliminated_round_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY comp_team (competition_id,team_id),
  KEY team_id (team_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}rounds (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  round_number int(11) NOT NULL DEFAULT 1,
  title varchar(255) NOT NULL DEFAULT '',
  questions_per_team int(11) NOT NULL DEFAULT 3,
  time_limit int(11) NOT NULL DEFAULT 30,
  scoring longtext NULL,
  pool longtext NULL,
  qual_mode varchar(20) NOT NULL DEFAULT 'top_n',
  qual_n int(11) NOT NULL DEFAULT 0,
  qual_min_score int(11) NOT NULL DEFAULT 0,
  tiebreak longtext NULL,
  rank_basis varchar(12) NOT NULL DEFAULT 'round',
  kind varchar(12) NOT NULL DEFAULT 'regular',
  parent_round_id bigint(20) unsigned NOT NULL DEFAULT 0,
  qsm_quiz_id bigint(20) unsigned NOT NULL DEFAULT 0,
  team_ids longtext NULL,
  decisions longtext NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  seed varchar(32) NOT NULL DEFAULT '',
  results longtext NULL,
  started_at datetime NULL DEFAULT NULL,
  review_at datetime NULL DEFAULT NULL,
  completed_at datetime NULL DEFAULT NULL,
  published_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY comp_round (competition_id,round_number),
  KEY status (status),
  KEY parent_round_id (parent_round_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}question_allocations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  round_id bigint(20) unsigned NOT NULL,
  team_id bigint(20) unsigned NOT NULL,
  seq int(11) NOT NULL DEFAULT 1,
  qsm_question_id bigint(20) unsigned NOT NULL,
  original_question_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL DEFAULT 'allocated',
  snapshot longtext NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY round_team_seq (round_id,team_id,seq),
  UNIQUE KEY round_question (round_id,qsm_question_id),
  KEY competition_question (competition_id,qsm_question_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}turns (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  round_id bigint(20) unsigned NOT NULL,
  team_id bigint(20) unsigned NOT NULL,
  allocation_id bigint(20) unsigned NOT NULL,
  seq int(11) NOT NULL DEFAULT 1,
  turn_order int(11) NOT NULL DEFAULT 1,
  status varchar(16) NOT NULL DEFAULT 'pending',
  resolution varchar(16) NOT NULL DEFAULT '',
  duration_ms int(11) NOT NULL DEFAULT 0,
  started_ms bigint(20) NOT NULL DEFAULT 0,
  deadline_ms bigint(20) NOT NULL DEFAULT 0,
  paused_remaining_ms bigint(20) NULL DEFAULT NULL,
  resolved_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY round_order (round_id,turn_order),
  UNIQUE KEY round_team_seq (round_id,team_id,seq),
  KEY competition_status (competition_id,status)
) $c;";

		$sql[] = "CREATE TABLE {$p}answers (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  turn_id bigint(20) unsigned NOT NULL,
  competition_id bigint(20) unsigned NOT NULL,
  round_id bigint(20) unsigned NOT NULL,
  team_id bigint(20) unsigned NOT NULL,
  qsm_question_id bigint(20) unsigned NOT NULL,
  decision varchar(12) NOT NULL,
  points int(11) NOT NULL DEFAULT 0,
  elapsed_ms int(11) NOT NULL DEFAULT 0,
  request_id varchar(64) NOT NULL DEFAULT '',
  decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY turn_id (turn_id),
  KEY comp_round_team (competition_id,round_id,team_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}scores (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  round_id bigint(20) unsigned NOT NULL DEFAULT 0,
  team_id bigint(20) unsigned NOT NULL,
  turn_id bigint(20) unsigned NULL DEFAULT NULL,
  kind varchar(16) NOT NULL,
  points int(11) NOT NULL DEFAULT 0,
  reason varchar(255) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY turn_kind (turn_id,kind),
  KEY comp_team (competition_id,team_id),
  KEY comp_round (competition_id,round_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}game_state (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  version bigint(20) unsigned NOT NULL DEFAULT 1,
  phase varchar(24) NOT NULL DEFAULT 'idle',
  view varchar(16) NOT NULL DEFAULT 'auto',
  current_round_id bigint(20) unsigned NOT NULL DEFAULT 0,
  current_turn_id bigint(20) unsigned NOT NULL DEFAULT 0,
  feedback longtext NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY competition_id (competition_id)
) $c;";

		$sql[] = "CREATE TABLE {$p}events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL DEFAULT 0,
  round_id bigint(20) unsigned NOT NULL DEFAULT 0,
  turn_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(40) NOT NULL,
  payload longtext NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY competition_event (competition_id,id),
  KEY type (type)
) $c;";

		$sql[] = "CREATE TABLE {$p}tokens (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  type varchar(16) NOT NULL DEFAULT 'display',
  token_hash char(64) NOT NULL,
  label varchar(120) NOT NULL DEFAULT '',
  expires_at datetime NULL DEFAULT NULL,
  revoked_at datetime NULL DEFAULT NULL,
  last_used_at datetime NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY competition_id (competition_id)
) $c;";

		return $sql;
	}

	public static function install_schema() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema() );
	}

	/* ------------------------------------------------------------------ */
	/* Locking & transactions                                             */
	/* ------------------------------------------------------------------ */

	private static function lock_name( $competition_id ) {
		global $wpdb;
		return 'tqc_' . substr( md5( $wpdb->prefix ), 0, 10 ) . '_' . (int) $competition_id;
	}

	/**
	 * Run $fn while holding an exclusive per-competition mutex inside a DB transaction.
	 * $fn returns a value or WP_Error; WP_Error / exceptions roll back.
	 *
	 * @return mixed|WP_Error
	 */
	public static function with_lock( $competition_id, $fn, $timeout = 8 ) {
		global $wpdb;
		$name = self::lock_name( $competition_id );
		$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $timeout ) );
		if ( 1 !== $got ) {
			return new WP_Error( 'tqc_busy', __( 'The competition is busy processing another request. Please retry.', 'tqc' ), array( 'status' => 503 ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		try {
			$result = call_user_func( $fn );
			if ( is_wp_error( $result ) ) {
				$wpdb->query( 'ROLLBACK' );
			} else {
				$wpdb->query( 'COMMIT' );
			}
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			error_log( 'TQC error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			$result = new WP_Error( 'tqc_exception', __( 'An internal error occurred. The action was not applied.', 'tqc' ), array( 'status' => 500 ) );
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		return $result;
	}

	/** True if a DB write failed (call right after an insert/update). */
	public static function failed() {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}
}
