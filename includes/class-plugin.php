<?php
/**
 * Plugin bootstrap: autoloader and module wiring.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Plugin {

	/** @var TQC_Plugin */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		spl_autoload_register( array( $this, 'autoload' ) );
	}

	/**
	 * TQC_Foo_Bar => class-foo-bar.php, searched in includes/, admin/, frontend/.
	 */
	public function autoload( $class ) {
		if ( 0 !== strpos( $class, 'TQC_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', substr( $class, 4 ) ) ) . '.php';
		foreach ( array( 'includes', 'admin', 'frontend' ) as $dir ) {
			$path = TQC_PATH . $dir . '/' . $file;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}

	public function boot() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
	}

	public function init() {
		load_plugin_textdomain( 'tqc', false, dirname( plugin_basename( TQC_FILE ) ) . '/languages' );

		// Schema upgrades run on every load (cheap option compare) so updates need no re-activation.
		TQC_Migrations::maybe_upgrade();

		TQC_REST_API::init();
		TQC_Shortcodes::init();
		TQC_Presentation::init_screen_route();

		if ( is_admin() ) {
			TQC_Admin::init();
		}
	}
}
