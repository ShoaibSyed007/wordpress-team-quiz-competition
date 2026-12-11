<?php
/**
 * Activation / deactivation. Deactivation never touches data.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Activator {

	public static function activate() {
		TQC_Migrations::maybe_upgrade( true );
		TQC_Security::register_caps();
		update_option( 'tqc_version', TQC_VERSION );
	}

	public static function deactivate() {
		// Intentionally empty: competition data and capabilities are preserved.
	}
}
