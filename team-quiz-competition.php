<?php
/**
 * Plugin Name:       Team Quiz Competition (TQC)
 * Description:       Live team quiz competition engine with host control panel, projector presentation screen, unique question allocation, scoring and qualification rounds. Uses the Quiz And Survey Master (QSM) question bank.
 * Version:           1.8.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TQC
 * License:           GPL-2.0-or-later
 * Text Domain:       tqc
 * Domain Path:       /languages
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

define( 'TQC_VERSION', '1.8.2' );
define( 'TQC_FILE', __FILE__ );
define( 'TQC_PATH', plugin_dir_path( __FILE__ ) );
define( 'TQC_URL', plugin_dir_url( __FILE__ ) );

require_once TQC_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'TQC_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TQC_Activator', 'deactivate' ) );

TQC_Plugin::instance()->boot();
