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
use Lemonway\Config\I18n;
use Lemonway\Frontend\Frontend;
use Lemonway\Gateway\RegisterGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Init
 *
 * Main plugin bootstrap. Loads translations and initialises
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
		$this->load_i18n();
		$this->load_modules();
	}

	/**
	 * Load the plugin text domain.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function load_i18n(): void {
		$i18n = new I18n();
		$i18n->load();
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

		if ( $this->is_request( 'frontend' ) ) {
			$frontend = new Frontend();
			$frontend->init();
		}

		$gateway = new RegisterGateway();
		$gateway->init();
	}
}
