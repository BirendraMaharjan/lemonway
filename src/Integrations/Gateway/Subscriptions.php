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
	 * @param float    $amount        Renewal amount.
	 * @param WC_Order $renewal_order Renewal order.
	 */
	public function process_renewal( $amount, $renewal_order ) {
		if ( ! $renewal_order instanceof WC_Order ) {
			Helper::log(
				array(
					'Reason' => 'Invalid renewal order',
				),
				'Subscription renewal failed',
				'error',
				'subscription-status'
			);

			return;
		}

		$order_id = $renewal_order->get_id();
		$subscriptions = wcs_get_subscriptions_for_order(
			$renewal_order,
			array(
				'order_type' => 'renewal',
			)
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

		$card_id = $subscription->get_meta(
			'lemonway_card_registration_id'
		);

		if ( empty( $card_id ) ) {
			Helper::log(
				array(
					'Reason'   => 'Missing Lemonway card ID',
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
			$renewal_order->save();

			return;
		}

		/**
		 * Process Lemonway rebill.
		 */
		$payment_response = $this->payment->rebill(
			array(
				'accountId'   => Helper::getTechnicalAccountId(),
				'totalAmount' => Helper::toCents( $amount ),
				'reference'   => $order_id,
			),
			$card_id
		);
		//$payment_response = map_deep( $payment_response, 'sanitize_text_field' );
		if ( is_wp_error( $payment_response ) || empty( $payment_response['transaction']['id'] ) ) {
			Helper::log(
				array(
					'Reason'       => 'Subscription renewal failed',
					'Order ID'     => $order_id,
					'Card ID'      => $card_id,
					'Error'        => $payment_response->get_error_message(),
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
			$renewal_order->save();

			return;
		}

		$transaction_id = sanitize_text_field( $payment_response['transaction']['id'] );
		$renewal_order->update_meta_data( Helper::getOrderTransactionIdKey(),  $transaction_id );
		$this->add_lemonway_transaction_note(
			$renewal_order,
			$transaction_id
		);
		$renewal_order->save();
		$result = $this->get_handler()->lemonwayPaymentHandle( $renewal_order, $transaction_id );

		Helper::log(
			array(
				'Message'        => 'Subscription renewal completed.',
				'Order ID'       => $order_id,
				'Transaction ID' => $transaction_id,
				'Amount'         => $amount,
				'API Response'   => $payment_response,
				'Order result'   => $result,
			),
			'Subscription renewal completed',
			'info',
			'subscription-status'
		);
	}
}