<?php
/**
 * Lemonway IBAN API Client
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
 * Class Iban
 *
 * Handles Lemonway IBAN management API methods.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Iban extends Api {

	/**
	 * API entity type for IBAN requests.
	 *
	 * @var string
	 */
	protected $type = 'moneyouts';

	/**
	 * Initialize the Iban API client.
	 *
	 * @since 1.0.0
	 */
	public function init() {
	}

	/**
	 * Retrieve IBAN information for a specific account.
	 *
	 * @param string $account_id The unique identifier for the account.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function retrieve( $account_id ) {
		$url  = $this->make_url( $this->type . '/' . $account_id . '/iban' );
		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		$response = $this->make_request( $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['ibans'] ) || empty( $response['ibans'][0]['id'] ) ) {
			return new WP_Error(
				'lemonway_iban_retrieve_error',
				esc_html__( 'IBAN not found for this account.', 'lemonway' ),
				$response
			);
		}

		return $response['ibans'];
	}

	/**
	 * Unregister an IBAN.
	 *
	 * @param string $iban_id     IBAN ID.
	 * @param string $account_id  Account ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function unregister( $iban_id, $account_id ) {
		$url = $this->make_url( $this->type . '/iban/' . $iban_id . '/unregister' );

		$args = array(
			'url'    => $url,
			'method' => 'put',
			'data'   => array(
				'wallet' => $account_id,
			),
		);

		return $this->make_request( $args );
	}

	/**
	 * Register a standard IBAN.
	 *
	 * @param array   $data       IBAN data.
	 * @param string  $account_id Account ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function iban( array $data, string $account_id ) {
		$url = $this->make_url( 'moneyouts/iban/' );

		$args = array(
			'url'    => $url,
			'method' => 'post',
			'data'   => array(
				'accountId'      => $account_id,
				'holder'         => $data['iban_holder_name'],
				'bic'            => $data['iban_bic_code'],
				'iban'           => $data['iban_number'],
				'domiciliation1' => $data['iban_bank_address_line_1'],
			),
		);

		if ( ! empty( $data['comment'] ) ) {
			$args['data']['comment'] = sanitize_text_field( $data['comment'] );
		}

		return $this->make_request( $args );
	}

	/**
	 * Register an extended bank account.
	 *
	 * @param array   $data       Bank account data.
	 * @param string  $account_id Account ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function bank( array $data, string $account_id ) {
		$url = $this->make_url( 'moneyouts/iban/extended/' );

		$args = array(
			'url'    => $url,
			'method' => 'post',
			'data'   => array(
				'wallet'                  => $account_id,
				'accountType'             => $data['bank_account_type'],
				'holderName'              => $data['bank_holder_name'],
				'accountNumber'           => $data['bank_account_number'],
				'holderCountry'           => $data['bank_holder_country'],
				'bicCode'                 => $data['bank_bic_code'],
				'bankName'                => $data['bank_name'],
				'bankCountry'             => $data['bank_country'],
				'bankBranchCode'          => $data['bank_branch_code'],
				'intermediaryBankCountry' => 'DE',
				'bankBranchAddress'       => array(
					'Street'  => $data['bank_branch_street'],
					'ZipCode' => $data['bank_branch_zip_code'],
					'City'    => $data['bank_branch_city'],
				),
			),
		);

		if ( ! empty( $data['comment'] ) ) {
			$args['data']['comment'] = sanitize_text_field( $data['comment'] );
		}

		return $this->make_request( $args );
	}

	/**
	 * Check if an IBAN is linked to a merchant account.
	 *
	 * @param string|null $merchant_id Merchant account ID.
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	public function is_linked_iban( $merchant_id = null ) {
		if ( empty( $merchant_id ) ) {
			return false;
		}

		$iban = $this->retrieve( $merchant_id );

		if ( is_wp_error( $iban ) ) {
			return false;
		}

		return ! empty( $iban[0]['id'] );
	}

	/**
	 * Initiate a withdrawal.
	 *
	 * @param array   $data       Withdrawal data.
	 * @param string  $account_id Account ID.
	 *
	 * @return array|WP_Error
	 *
	 * @since 1.0.0
	 */
	public function withdraw( array $data, string $account_id ) {
		$url = $this->make_url( $this->type );

		$args = array(
			'url'    => $url,
			'method' => 'post',
			'data'   => $data,
		);

		return $this->make_request( $args );
	}
}
