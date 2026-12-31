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
	 * Refund a Money-In transaction.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 * @param array  $data           Refund data (amount, comment, etc.).
	 *
	 * @return array|WP_Error The API response or an error.
	 *
	 * @since 1.0.0
	 */
	public function refund( $transaction_id, $data ) {
		$url  = $this->make_url( 'refund/' . rawurlencode( (string) $transaction_id ) );
		$args = array(
			'url'    => $url,
			'method' => 'put',
			'data'   => $data,
		);

		$response = $this->make_request( $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( ! is_array( $response ) ) {
			return new WP_Error( 'lemonway_refund_error', __( 'Invalid refund response from Lemonway.', 'lemonway' ) );
		}

		$transaction = isset( $response['transaction'] ) && is_array( $response['transaction'] ) ? $response['transaction'] : array();
		$status      = isset( $transaction['status'] ) ? (int) $transaction['status'] : null;

		// Status 6 indicates the refund was rejected by the payment provider.
		if ( 6 === $status || isset( $response['error'] ) ) {
			$message = '';

			if ( isset( $response['error']['message'] ) && is_scalar( $response['error']['message'] ) ) {
				$message = (string) $response['error']['message'];
			} elseif ( isset( $transaction['PSP']['message'] ) && is_scalar( $transaction['PSP']['message'] ) ) {
				$message = (string) $transaction['PSP']['message'];
			}

			$message = '' !== $message ? $this->error_message( $message ) : __( 'The refund was rejected by the payment provider.', 'lemonway' );

			return new WP_Error( 'lemonway_refund_error', $message );
		}

		return $response;
	}
}
