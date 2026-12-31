<?php
/**
 * Plugin bootstrap.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway;

use Lemonway\Admin\Admin;
use Lemonway\Frontend\Frontend;
use Lemonway\Gateway\RegisterGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Init
 *
 * Main plugin bootstrap. Initialises
 * Admin, Frontend, and Gateway modules based on the request context.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
final class Init {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 * Run the bootstrap sequence.
	 *
	 * @return void
	 */
	public function setup(): void {
		$this->load_modules();
	}

	/**
	 * Conditionally load plugin modules based on the current request type.
	 *
	 * @return void
	 */
	public function load_modules(): void {
		$is_admin = is_admin();

		if ( $is_admin ) {
			$admin = new Admin();
			$admin->init();
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			if ( $is_admin ) {
				add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			}

			return;
		}

		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! $is_admin && ! $is_cli && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$frontend = new Frontend();
			$frontend->init();
		}

		$gateway = new RegisterGateway();
		$gateway->init();
	}

	/**
	 * Show an admin notice when WooCommerce is not active.
	 *
	 * @return void
	 */
	public function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>' . esc_html__( 'Lemonway Payment Gateway requires WooCommerce to be installed and activated.', 'lemonway' ) . '</p></div>';
	}
}
