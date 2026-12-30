<?php
/**
 * Handles plugin activation and deactivation routines.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway\Config;

use Lemonway\Common\Traits\Singleton;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Setup
 *
 * Registered via register_activation_hook() and register_deactivation_hook()
 * in the main plugin file.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
final class Setup {

	use Singleton;

	/**
	 * Runs on plugin activation.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function activation(): void {
		flush_rewrite_rules();
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function deactivation(): void {
		wp_clear_scheduled_hook( 'lemonway_payment_status_checking' );
		wp_clear_scheduled_hook( 'lemonway_process_webhook' );
		flush_rewrite_rules();
	}
}
