<?php
/**
 * Lemonway
 *
 * @package lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use WC_Order;

/**
 * Class Subscriptions
 *
 * Handles subscription renewal payments.
 */
class Subscriptions extends Lemonway {

	/**
	 * Init hooks.
	 */
	public function init() {

		add_filter(
			'wcs_view_subscription_actions',
			function ( $actions, $subscription ) {

				if ( $this->id === $subscription->get_payment_method() ) {
					unset( $actions['change_payment_method'] );
				}

				return $actions;
			},
			10,
			2
		);

		add_filter(
			'woocommerce_subscription_payment_method_changeable',
			function ( $is_changeable, $subscription ) {

				if ( 'lemonway-gateway' === $subscription->get_payment_method() ) {
					return false;
				}

				return $is_changeable;
			},
			10,
			2
		);
		add_action(
			'woocommerce_scheduled_subscription_payment_' . $this->id,
			array( $this, 'process_renewal' ),
			10,
			2
		);
	}

	/**
	 * Get handler instance.
	 */
	private function get_handler() {
		return new Handler();
	}

	/**
	 * Process subscription renewal payment.
	 *
	 * @param float    $renewal_total Renewal amount due.
	 * @param WC_Order $renewal_order Renewal order.
	 */
	public function process_renewal( float $renewal_total, WC_Order $renewal_order ): void {
		if ( ! $renewal_order instanceof WC_Order ) {
			Helper::log(
				array( 'Reason' => 'Invalid renewal order' ),
				'Subscription renewal failed',
				'error',
				'subscription-status'
			);
			return;
		}

		if ( $renewal_order->has_status( array( 'processing', 'completed' ) ) ) {
			return;
		}

		// Reject non-positive amounts before ever calling the payment API.
		if ( $renewal_total <= 0 ) {
			Helper::log(
				array(
					'Reason'   => 'Invalid renewal amount',
					'Order ID' => $renewal_order->get_id(),
					'Amount'   => $renewal_total,
				),
				'Subscription renewal failed',
				'error',
				'subscription-status'
			);
			$renewal_order->update_status(
				'failed',
				__( 'Lemonway subscription renewal payment failed.', 'lemonway' )
			);
			return;
		}

		$order_id      = $renewal_order->get_id();
		$subscriptions = wcs_get_subscriptions_for_order(
			$renewal_order,
			array( 'order_type' => 'renewal' )
		);

		if ( empty( $subscriptions ) ) {
			Helper::log(
				array(
					'Reason'   => 'No subscription found',
					'Order ID' => $order_id,
				),
				'No subscription found.',
				'error',
				'subscription-status'
			);
			return;
		}

		$subscription = reset( $subscriptions );
		$card_id      = $subscription->get_meta( 'lemonway_card_registration_id' );

		// Validate the card ID shape before sending it to the API.
		if ( empty( $card_id ) || ! is_string( $card_id ) || ! ctype_alnum( str_replace( array( '-', '_' ), '', $card_id ) ) ) {
			Helper::log(
				array(
					'Reason'   => 'Missing or malformed Lemonway card ID',
					'Order ID' => $order_id,
				),
				'Subscription payment failed',
				'error',
				'subscription-status'
			);

			$renewal_order->update_status(
				'failed',
				__( 'Lemonway subscription renewal payment failed.', 'lemonway' )
			);

			return;
		}

		$payment_response = $this->payment->rebill(
			array(
				'accountId'   => Helper::getTechnicalAccountId(),
				'totalAmount' => Helper::toCents( $renewal_total ),
				'reference'   => $order_id . '-' . time(),
			),
			$card_id
		);

		if ( is_wp_error( $payment_response ) || empty( $payment_response['transaction']['id'] ) ) {
			Helper::log(
				array(
					'Reason'       => 'Subscription renewal failed',
					'Order ID'     => $order_id,
					'Card ID'      => $card_id,
					'Error'        => is_wp_error( $payment_response ) ?
						$payment_response->get_error_message() :
						'Missing transaction ID in response',
					'API Response' => $payment_response,
				),
				'Subscription renewal failed',
				'error',
				'subscription-status'
			);

			$renewal_order->update_status(
				'failed',
				__( 'Lemonway subscription renewal payment failed.', 'lemonway' )
			);

			return;
		}

		$transaction_id = sanitize_text_field( $payment_response['transaction']['id'] );
		$renewal_order->update_meta_data( Helper::getOrderTransactionIdKey(), $transaction_id );
		$this->add_lemonway_transaction_note( $renewal_order, $transaction_id );
		$renewal_order->save();

		$result = $this->get_handler()->lemonwayPaymentHandle( $renewal_order, $transaction_id );

		Helper::log(
			array(
				'Message'        => 'Subscription renewal completed.',
				'Order ID'       => $order_id,
				'Transaction ID' => $transaction_id,
				'Amount'         => $renewal_total,
				'Order result'   => $result,
				'API Response'   => $payment_response,
			),
			'Subscription renewal completed',
			'info',
			'subscription-status'
		);
	}
}
