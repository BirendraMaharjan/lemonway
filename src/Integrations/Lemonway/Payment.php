<?php
/**
 * Lemonway Account Integration Class
 *
 * @package Lemonway
 */

declare(strict_types=1);

namespace Lemonway\Integrations\Lemonway;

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
			'displayName' => 'Santerris Marketplace',
			'domainName'  => 'santerris.world',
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

		return array_merge( $data, $respond );
	}

	public function applePayResume( array $data ) {
		echo "<pre>";
		print_r( $data );
		echo "</pre>";

		$new_data = array(
			'webkitToken' => $data['webKitToken'],
			'merchantCheckoutUrl' => 'https://santerris.world/market-stg/checkout/',
			'payerName' => 'Santerris Marketplace',
			'rawPaymentResponse' => $data['session'],
		);

		$url  = $this->makeUrl( 'direct-payment/xpay/apple/', 'webkit' );
		$args = array(
			'url'  => $url,
			'data' => $new_data,
		);
		echo "<pre>";
		print_r( $args );
		echo "</pre>";
		$result = $this->makeRequest( $args );
		echo "<pre>";
		echo 'here';
		print_r( $result );
		echo "</pre>";
		exit;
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
}
