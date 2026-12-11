<?php
/**
 * Runs only when the plugin is deleted from the Plugins screen.
 * Data is removed ONLY if the admin enabled "Delete all data on uninstall" in Team Quiz > Settings.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! get_option( 'tqc_delete_data_on_uninstall' ) ) {
	return;
}

global $wpdb;
$tables = array( 'competitions', 'teams', 'competition_teams', 'rounds', 'question_allocations', 'turns', 'answers', 'scores', 'game_state', 'events', 'tokens' );
foreach ( $tables as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'tqc_' . $t . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL
}

foreach ( array( 'tqc_db_version', 'tqc_version', 'tqc_delete_data_on_uninstall', 'tqc_host_page_id', 'tqc_demo_quiz_id', 'tqc_demo_competition_id', 'tqc_brand_logo_id', 'tqc_brand_logo_hide' ) as $opt ) {
	delete_option( $opt );
}

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_tqc\_%' OR option_name LIKE '\_transient\_timeout\_tqc\_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL

foreach ( array( 'administrator' ) as $role_name ) {
	$role = get_role( $role_name );
	if ( $role ) {
		$role->remove_cap( 'tqc_manage' );
		$role->remove_cap( 'tqc_host' );
	}
}
