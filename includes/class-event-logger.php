<?php
/**
 * Append-only audit/event log. Event IDs are monotonically increasing and
 * also serve the sync layer (clients can compare last_event_id).
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Event_Logger {

	public static function log( $competition_id, $type, $payload = array(), $round_id = 0, $turn_id = 0 ) {
		global $wpdb;
		$wpdb->insert(
			TQC_Database::table( 'events' ),
			array(
				'competition_id' => (int) $competition_id,
				'round_id'       => (int) $round_id,
				'turn_id'        => (int) $turn_id,
				'type'           => substr( sanitize_key( $type ), 0, 40 ),
				'payload'        => TQC_Database::json_encode( $payload ),
				'user_id'        => get_current_user_id(),
				'created_at'     => TQC_Database::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function last_id( $competition_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . TQC_Database::table( 'events' ) . ' WHERE competition_id = %d', $competition_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function list_events( $competition_id, $limit = 100, $after_id = 0, $types = array() ) {
		global $wpdb;
		$t     = TQC_Database::table( 'events' );
		$where = 'competition_id = %d AND id > %d';
		$args  = array( $competition_id, $after_id );
		if ( $types ) {
			$where .= ' AND type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
			$args   = array_merge( $args, $types );
		}
		$args[] = (int) $limit;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $rows as &$r ) {
			$r['payload'] = TQC_Database::json_decode( $r['payload'] );
		}
		return (array) $rows;
	}
}
