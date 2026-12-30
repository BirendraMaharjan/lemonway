<?php
/**
 * Lemonway Transaction API Client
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
 * Class Transaction
 *
 * Handles Lemonway transaction retrieval API methods.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Transaction extends Api {

	/**
	 * API entity type for transaction requests.
	 *
	 * @var string
	 */
	protected $type = 'moneyins';

	/**
	 * Initialize the Transaction API client.
	 *
	 * @since 1.0.0
	 */
	public function init() {
	}

	/**
	 * Retrieve a transaction by ID.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function retrieve( $transaction_id ) {
		$url  = $this->make_url( $this->type . '?transactionId=' . rawurlencode( (string) $transaction_id ) );
		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		return $this->make_request( $args );
	}
}
