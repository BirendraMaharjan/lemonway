<?php
/**
 * Lemonway gateway register
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RegisterGateway
 *
 * Registers the custom payment gateway for WooCommerce.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class RegisterGateway {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );

		( new Handler() )->init();
		( new Settings() )->init();
		( new Webhook() )->init();
		( new BackgroundProcess() )->init();
	}

	/**
	 * Register payment gateway.
	 *
	 * Adds the custom payment gateway class to the list of available WooCommerce payment gateways.
	 *
	 * @param array $gateways The available payment gateways.
	 *
	 * @return array The modified array with the addition of the custom payment gateway class.
	 *
	 * @since 1.0.0
	 */
	public function register_gateway( $gateways ) {
		$gateways[] = 'Lemonway\Gateway\Lemonway';
		return $gateways;
	}
}
