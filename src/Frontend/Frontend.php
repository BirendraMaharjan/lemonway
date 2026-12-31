<?php
/**
 * Frontend module.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway\Frontend;

use Lemonway\Config\Plugin;
use Lemonway\Gateway\Handler;
use Lemonway\Gateway\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Frontend
 *
 * Handles frontend-side initialization: enqueues checkout scripts and styles.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
final class Frontend {

	/**
	 * Initialize the frontend module.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue frontend scripts and styles.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		// Enqueue CSS.
		wp_enqueue_style(
			'lemonway-frontend-css',
			plugins_url( '/assets/public/css/frontend.css', LEMONWAY_FILE ),
			array(),
			Plugin::get_instance()->version()
		);

		// Register JS scripts used on the checkout page.
		$scripts = array(
			array(
				'handle'    => 'lemonway-card-sdk',
				'source'    => Handler::get_card_hosted_fields_sdk_url(),
				'deps'      => array(),
				'in_footer' => true,
				'version'   => null,
			),
			array(
				'handle'    => 'lemonway-applepay-sdk',
				'source'    => 'https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js',
				'deps'      => array(),
				'in_footer' => true,
				'version'   => null,
			),
			array(
				'handle'    => 'lemonway-paypal-sdk',
				'source'    => Handler::get_paypal_sdk_url(),
				'deps'      => array(),
				'in_footer' => true,
				'version'   => null,
			),
			array(
				'handle'    => 'lemonway-checkout-payment',
				'source'    => plugins_url( '/assets/public/js/lemonway-checkout-payment.js', LEMONWAY_FILE ),
				'deps'      => array( 'jquery', 'wp-i18n' ),
				'in_footer' => true,
				'version'   => Plugin::get_instance()->version(),
			),
		);

		foreach ( $scripts as $script ) {
			wp_register_script(
				$script['handle'],
				$script['source'],
				$script['deps'],
				$script['version'],
				$script['in_footer']
			);
		}

		$this->payment_scripts();
	}

	/**
	 * Enqueue checkout-specific scripts when Lemonway is the active gateway.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	private function payment_scripts(): void {
		if ( ! is_cart() && ! is_checkout() && ! isset( $_GET['pay_for_order'] ) ) {
			return;
		}

		if ( ! class_exists( 'WC_Payment_Gateways' ) ) {
			return;
		}

		$gateways = WC()->payment_gateways->get_available_payment_gateways();

		if ( ! isset( $gateways['lemonway-gateway'] ) ) {
			return;
		}

		$is_pay_page = is_checkout_pay_page();

		if ( $is_pay_page || ( ! is_order_received_page() && is_checkout() ) ) {
			global $wp;
			$order_id  = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : null;
			$order_key = '';

			if ( $order_id ) {
				$order            = wc_get_order( $order_id );
				$request_key      = isset( $_GET['key'] ) && is_string( $_GET['key'] )
					? sanitize_text_field( wp_unslash( $_GET['key'] ) )
					: '';
				$is_allowed_order = $order instanceof \WC_Order && Helper::verify_order_access( $order, $request_key );

				if ( ! $is_allowed_order ) {
					return;
				}

				$order_key = $order->get_order_key();
			}

			$payments   = Helper::get_checkout_payment_methods();
			$sdk_script = array(
				'card'     => 'lemonway-card-sdk',
				'applepay' => 'lemonway-applepay-sdk',
				'paypal'   => 'lemonway-paypal-sdk',
			);

			foreach ( $sdk_script as $payment_method => $script_handle ) {
				if ( in_array( $payment_method, $payments, true ) ) {
					wp_enqueue_script( $script_handle );
				}
			}

			wp_enqueue_script( 'lemonway-checkout-payment' );

			$data = array(
				'is_checkout_page'     => is_checkout(),
				'lemonway_payment'     => true,
				'lemonway_payments'    => $payments,
				'nonce'                => wp_create_nonce( 'lemonway_checkout_nonce' ),
				'capture_nonce'        => wp_create_nonce( 'lemonway_capture_nonce' ),
				'applepay_nonce'       => wp_create_nonce( 'lemonway_applepay_nonce' ),
				'is_checkout_pay_page' => $is_pay_page,
				'order_id'             => $order_id,
				'order_key'            => $order_key,
				'ajaxurl'              => admin_url( 'admin-ajax.php' ),
			);

			wp_localize_script( 'lemonway-checkout-payment', 'lemonway_payment', $data );
		}
	}
}
