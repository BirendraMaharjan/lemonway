<?php
/**
 * Lemonway Refund API Client
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Api;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Refund
 *
 * Handles Lemonway refund API methods.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Refund extends Api {

	/**
	 * Initialize the Refund API client.
	 *
	 * @since 1.0.0
	 */
	public function init() {
	}

	/**
	 * Refund a Money-In transaction.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 * @param array  $data           Refund data (amount, comment, etc.).
	 *
	 * @return array|WP_Error|bool|string
	 *
	 * @since 1.0.0
	 */
	public function refund( $transaction_id, $data ) {
		$url  = $this->make_url( 'refund/' . $transaction_id );
		$args = array(
			'url'    => $url,
			'method' => 'put',
			'data'   => $data,
		);

		return $this->make_request( $args );
	}

	/**
	 * Refund a transaction without PSP process.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 *
	 * @return array|WP_Error|bool|string
	 *
	 * @since 1.0.0
	 */
	public function refund_transaction( $transaction_id ) {
		$url  = $this->make_url( '/refundcreate/' . $transaction_id );
		$args = array(
			'url'    => $url,
			'method' => 'put',
		);

		return $this->make_request( $args );
	}
}
