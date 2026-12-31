<?php
/**
 * Plugin Name:       Lemonway Payment Gateway for WooCommerce
 * Plugin URI:        https://github.com/BirendraMaharjan/lemonway
 * Description:       A secure Lemonway payment gateway for WooCommerce with card, PayPal, Apple Pay, and bank transfer support, plus WooCommerce refunds.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Birendra Maharjan
 * Author URI:        https://maharjanbirendra.com.np
 * Text Domain:       lemonway
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

defined( 'ABSPATH' ) || exit;

/**
 * Absolute path to the main plugin file.
 *
 * @var string
 */
const LEMONWAY_FILE = __FILE__;

/**
 * Absolute path to the plugin directory.
 *
 * @var string
 */
define( 'LEMONWAY_PATH', plugin_dir_path( LEMONWAY_FILE ) );

require_once LEMONWAY_PATH . 'src/autoload.php';

// Activation / Deactivation.
register_activation_hook(
	LEMONWAY_FILE,
	array( 'Lemonway\Config\Setup', 'activation' )
);
register_deactivation_hook(
	LEMONWAY_FILE,
	array( 'Lemonway\Config\Setup', 'deactivation' )
);

add_action(
	'plugins_loaded',
	/**
	 * Bootstrap the plugin after all plugins are loaded.
	 *
	 * @return void
	 */
	static function () {
		new Lemonway\Init();
	}
);

add_action(
	'before_woocommerce_init',
	/**
	 * Declare compatibility with WooCommerce features.
	 *
	 * @return void
	 */
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LEMONWAY_FILE, true );
		}
	}
);

/**
 * Get the Lemonway plugin config instance.
 *
 * @return \Lemonway\Config\Plugin
 * @since 1.0.0
 */
function lemonway(): \Lemonway\Config\Plugin {
	return \Lemonway\Config\Plugin::get_instance();
}
