<?php
/**
 * Versioned schema migrations. Each step N upgrades the schema from N-1 to N and is idempotent.
 * To add a migration: bump TQC_Database::SCHEMA_VERSION and add a migrate_to_N() method.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Migrations {

	const OPTION = 'tqc_db_version';

	public static function installed_version() {
		return (int) get_option( self::OPTION, 0 );
	}

	public static function maybe_upgrade( $force = false ) {
		$current = self::installed_version();
		$target  = TQC_Database::SCHEMA_VERSION;
		if ( ! $force && $current >= $target ) {
			return;
		}
		// Prevent two requests migrating at once.
		if ( get_transient( 'tqc_migrating' ) && ! $force ) {
			return;
		}
		set_transient( 'tqc_migrating', 1, 60 );
		for ( $v = $current + 1; $v <= $target; $v++ ) {
			$method = 'migrate_to_' . $v;
			if ( method_exists( __CLASS__, $method ) ) {
				call_user_func( array( __CLASS__, $method ) );
			}
			update_option( self::OPTION, $v, false );
		}
		if ( $force && $current >= $target ) {
			// Re-run schema on activation to repair missing tables without changing the version.
			TQC_Database::install_schema();
		}
		delete_transient( 'tqc_migrating' );
	}

	/** v1: initial schema. */
	private static function migrate_to_1() {
		TQC_Database::install_schema();
		add_option( 'tqc_delete_data_on_uninstall', 0, '', false );
	}

	/**
	 * v3: question-category restrictions. No table change. Rounds that already started get the category
	 * setting they were drawn with frozen on the round, so editing the competition later cannot
	 * change a round that has been played.
	 */
	private static function migrate_to_3() {
		$offset = 0;
		do {
			$batch = TQC_Competition_Manager::query( array( 'limit' => 200, 'offset' => $offset, 'archived' => 'all' ) );
			foreach ( $batch as $c ) {
				foreach ( TQC_Round_Manager::all( $c['id'] ) as $r ) {
					if ( ! TQC_Round_Manager::is_editable( $r ) && empty( $r['pool']['locked'] ) ) {
						TQC_Round_Manager::lock_categories( $r['id'] );
					}
				}
			}
			$offset += 200;
		} while ( count( $batch ) === 200 );
	}

	/**
	 * v2: multi-round / reserve-quiz system. dbDelta adds the new round columns
	 * (kind, parent_round_id, qsm_quiz_id, team_ids, decisions, published_at) without touching data.
	 * Rounds that were already confirmed under v1 are marked as published so their results stay public.
	 */
	private static function migrate_to_2() {
		global $wpdb;
		TQC_Database::install_schema();
		$t = TQC_Database::table( 'rounds' );
		$wpdb->query( "UPDATE {$t} SET published_at = completed_at WHERE status = 'completed' AND published_at IS NULL AND results LIKE '%\"confirmed\":true%' AND results NOT LIKE '%\"forced\":true%'" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}
