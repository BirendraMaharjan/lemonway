<?php
/**
 * Lemonway Payment API Client
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Api;

use Lemonway\Gateway\Helper;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Payment
 *
 * Handles Lemonway payment API methods: card, PayPal, Apple Pay, Pay by Bank.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Payment extends Api {


	/**
	 * Initiate a PayPal payment.
	 *
	 * @param array $data Payment data.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function paypal( array $data ) {
		$url  = $this->make_url( '/moneyins/paypal/init' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->make_request( $args );
	}

	/**
	 * Resume a PayPal payment.
	 *
	 * @param string $transaction_id Transaction ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function paypal_resume( $transaction_id ) {
		$url  = $this->make_url( '/moneyins/paypal/' . rawurlencode( (string) $transaction_id ) . '/resume' );
		$args = array(
			'url' => $url,
		);

		return $this->make_request( $args );
	}

	/**
	 * Initialize a card payment (webinit).
	 *
	 * @param array $data Payment data.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function web_init( array $data ) {
		$url  = $this->make_url( '/moneyins/card/webinit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->make_request( $args );
	}

	/**
	 * Initialize an Apple Pay payment.
	 *
	 * @param array $data Payment data.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function apple_pay_init( array $data ) {
		$web_init = $this->web_init( $data );

		if ( is_wp_error( $web_init ) ) {
			return $web_init;
		}

		if ( empty( $web_init['webKitToken'] ) ) {
			return new WP_Error( 'lemonway_missing_token', __( 'Lemonway did not return a payment token.', 'lemonway' ) );
		}

		$data = array(
			'webkitToken' => $web_init['webKitToken'],
			'displayName' => Helper::get_site_title( $this->mode ),
			'domainName'  => Helper::get_site_url( $this->mode ),
		);

		$url  = $this->make_url( 'direct-payment/xpay/apple/session', 'webkit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		$respond = $this->make_request( $args );
		if ( is_wp_error( $respond ) ) {
			return $respond;
		}

		return array_merge( $web_init, $data, $respond );
	}

	/**
	 * Resume an Apple Pay payment.
	 *
	 * @param array $data Payment response data.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function apple_pay_resume( array $data ) {

		$url  = $this->make_url( 'direct-payment/xpay/apple/', 'webkit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->make_request( $args );
	}

	/**
	 * Initialize a Pay by Bank payment.
	 *
	 * @param array $data Payment data.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function pay_by_bank_init( array $data ) {
		$url  = $this->make_url( '/moneyins/paybybank/transfer/init' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->make_request( $args );
	}
}
