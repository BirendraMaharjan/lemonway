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

use Lemonway\Common\Abstracts\Base;
use Lemonway\Gateway\Handler;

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
final class Frontend extends Base {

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
			$this->plugin->version()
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
				'version'   => $this->plugin->version(),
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

		if ( is_checkout_pay_page() || ( ! is_order_received_page() && is_checkout() ) ) {
			global $wp;
			$order_id  = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : null;
			$order_key = '';

			if ( $order_id ) {
				$order = wc_get_order( $order_id );

				if ( $order instanceof \WC_Order ) {
					$order_key = $order->get_order_key();
				}
			}

			$payments = \Lemonway\Gateway\Helper::get_settings( 'payments' );
			$payments = is_array( $payments ) ? $payments : array();

			if ( in_array( 'card', $payments, true ) ) {
				wp_enqueue_script( 'lemonway-card-sdk' );
			}
			if ( in_array( 'applepay', $payments, true ) ) {
				wp_enqueue_script( 'lemonway-applepay-sdk' );
			}
			if ( in_array( 'paypal', $payments, true ) ) {
				wp_enqueue_script( 'lemonway-paypal-sdk' );
			}
			wp_enqueue_script( 'lemonway-checkout-payment' );

			$data = array(
				'is_checkout_page'     => is_checkout(),
				'lemonway_payment'     => true,
				'lemonway_payments'    => $payments,
				'nonce'                => wp_create_nonce( 'lemonway_checkout_nonce' ),
				'capture_nonce'        => wp_create_nonce( 'lemonway_capture_nonce' ),
				'applepay_nonce'       => wp_create_nonce( 'lemonway_applepay_nonce' ),
				'is_checkout_pay_page' => is_checkout_pay_page(),
				'order_id'             => $order_id,
				'order_key'            => $order_key,
				'ajaxurl'              => admin_url( 'admin-ajax.php' ),
			);

			wp_localize_script( 'lemonway-checkout-payment', 'lemonway_payment', $data );
		}
	}
}
