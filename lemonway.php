<?php
/**
 * Lemonway
 *
 * @package   lemonway
 *
 * Plugin Name:     Lemonway
 * Plugin URI:
 * Description:     A secure Lemonway payment gateway for WooCommerce
 * Version:         1.0.0
 * Author:           Birendra maharjan
 * Author URI:
 * Text Domain:     lemonway
 * Requires Plugins: woocommerce
 * Domain Path:     /languages
 * Requires PHP:    7.4
 * Requires WP:     5.5.0
 * Namespace:       Lemonway
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/**
 * Stop execution if WooCommerce is not active.
 */
if ( ! class_exists( 'WooCommerce' ) && ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtilInterface' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="error notice is-dismissible"><p>' .
				esc_html__( 'Lemonway requires WooCommerce to be installed and activated.', 'lemonway' ) .
				'</p></div>';
		}
	);
	return;
}

/**
 * Define the default root file of the plugin
 *
 * @since 1.0.0
 */
const LEMONWAY_PLUGIN_FILE = __FILE__;

/**
 * Load PSR4 autoloader
 *
 * @since 1.0.0
 */
$lemonway_autoloader = require plugin_dir_path( LEMONWAY_PLUGIN_FILE ) . 'vendor/autoload.php';

/**
 * Setup hooks (activation, deactivation, uninstall)
 *
 * @since 1.0.0
 */
register_activation_hook( __FILE__, array( 'Lemonway\Config\Setup', 'activation' ) );
register_deactivation_hook( __FILE__, array( 'Lemonway\Config\Setup', 'deactivation' ) );
register_uninstall_hook( __FILE__, array( 'Lemonway\Config\Setup', 'uninstall' ) );

/**
 * Bootstrap the plugin
 *
 * @since 1.0.0
 */
if ( ! class_exists( '\Lemonway\Bootstrap' ) ) {
	wp_die( esc_html__( 'Lemonway is unable to find the Bootstrap class.', 'lemonway' ) );
}
add_action(
	'init',
	static function () use ( $lemonway_autoloader ) {
		/**
		 * Callback function
		 *
		 * @see \Lemonway\Bootstrap
		 */
		try {
			new \Lemonway\Bootstrap( $lemonway_autoloader );
		} catch ( Exception $e ) {
			wp_die( esc_html__( 'Lemonway is unable to run the Bootstrap class.', 'lemonway' ) );
		}
	}
);

/**
 * Create a main function for external uses
 *
 * @return \Lemonway\Common\Functions
 * @since 1.0.0
 */
function lemonway(): \Lemonway\Common\Functions {
	return new \Lemonway\Common\Functions();
}
