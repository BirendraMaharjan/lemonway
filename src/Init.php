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
use Lemonway\Common\Abstracts\Base;
use Lemonway\Common\Traits\Requester;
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
final class Init extends Base {

	use Requester;

	/**
	 * Constructor.
	 *
	 * Calls the parent constructor to set up the plugin config object,
	 * then kicks off the bootstrap sequence.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	public function __construct() {
		parent::__construct();
		$this->setup();
	}

	/**
	 * Run the bootstrap sequence.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	public function setup(): void {
		$this->load_modules();
	}

	/**
	 * Conditionally load plugin modules based on the current request type.
	 *
	 * - Admin  : loaded only for wp-admin / AJAX requests.
	 * - Frontend: loaded only for front-end (non-admin) requests.
	 * - Gateway: loaded for every request type (REST, cron, webhook, etc.).
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	public function load_modules(): void {
		if ( $this->is_request( 'admin' ) ) {
			$admin = new Admin();
			$admin->init();
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			if ( $this->is_request( 'admin' ) ) {
				add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			}

			return;
		}

		if ( $this->is_request( 'frontend' ) ) {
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
