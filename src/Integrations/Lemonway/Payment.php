<?php
/**
 * Lemonway Account Integration Class
 *
 * @package Lemonway
 */

declare(strict_types=1);

namespace Lemonway\Integrations\Lemonway;

use Lemonway\Integrations\Gateway\Helper;
use WP_Error;

/**
 * Class Account
 *
 * Handles integration with Lemonway API for account management.
 *
 * @package Lemonway\Integrations\Lemonway
 * @since 1.0.0
 */
class Payment extends Api {

	public function paypal( array $data ) {
		$url  = $this->makeUrl( '/moneyins/paypal/init' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->makeRequest( $args );
	}

	public function paypalResume( $transaction_id ) {
		$url  = $this->makeUrl( '/moneyins/paypal/' . $transaction_id . '/resume' );
		$args = array(
			'url' => $url,
		);

		return $this->makeRequest( $args );
	}

	public function webinit( array $data ) {
		$url  = $this->makeUrl( '/moneyins/card/webinit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->makeRequest( $args );
	}

	public function applePayInit( array $data ) {
		$webinit = $this->webinit( $data );

		if ( is_wp_error( $webinit ) ) {
			return $webinit;
		}

		$data = array(
			'webkitToken' => $webinit['webKitToken'],
			'displayName' => Helper::getSiteTitle(),
			'domainName'  => Helper::getSiteUrl(),
		);

		$url  = $this->makeUrl( 'direct-payment/xpay/apple/session', 'webkit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		$respond = $this->makeRequest( $args );
		if ( is_wp_error( $respond ) ) {
			return $respond;
		}

		return array_merge( $webinit, $data, $respond );
	}

	public function applePayResume( array $data ) {

		$url  = $this->makeUrl( 'direct-payment/xpay/apple/', 'webkit' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);
		return $this->makeRequest( $args );
	}
	public function paybybankinit( array $data ) {
		$url  = $this->makeUrl( '/moneyins/paybybank/transfer/init' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->makeRequest( $args );
	}

	public function p2p( array $data ) {
		$url  = $this->makeUrl( '/p2p' );
		$args = array(
			'url'  => $url,
			'data' => $data,
		);

		return $this->makeRequest( $args );
	}

	public function rebill( array $data, string $card_id ) {
		$url = $this->makeUrl( '/moneyins/card/' . $card_id . '/rebill' );

		$args = array(
			'url'    => $url,
			'method' => 'post',
			'data'   => $data,
		);

		return $this->makeRequest( $args );
	}
}
