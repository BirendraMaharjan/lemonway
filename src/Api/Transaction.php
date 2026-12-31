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
	 * Retrieve transaction history for an account.
	 *
	 * @param string $account_id Account ID.
	 * @param int    $start_date Optional. Start timestamp for the history.
	 * @param int    $limit      Optional. Maximum number of records to return.
	 *
	 * @return array|WP_Error The API response or an error.
	 *
	 * @since 1.0.0
	 */
	public function get_account_transactions( $account_id, $start_date = 0, $limit = 100 ) {
		$query = array(
			'limit' => max( 1, min( 100, (int) $limit ) ),
		);

		if ( (int) $start_date > 0 ) {
			$query['startDate'] = (int) $start_date;
		}

		$url  = add_query_arg(
			$query,
			$this->make_url( 'accounts/' . rawurlencode( (string) $account_id ) . '/transactions' )
		);
		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		return $this->make_request( $args );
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
