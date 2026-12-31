<?php
/**
 * Lemonway Background Process
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use Lemonway\Api\Transaction;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BackgroundProcess
 *
 * Handles background synchronization of Lemonway payment status for WooCommerce orders.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class BackgroundProcess {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		$this->hooks();
		$this->schedule_event();
	}

	/**
	 * Init all the hooks.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function hooks() {
		add_action( 'lemonway_payment_status_checking', array( $this, 'payment_status_checking' ) );
	}

	/**
	 * Schedule recurring event to check pending payments.
	 *
	 * @since 1.0.0
	 */
	protected function schedule_event() {
		if ( ! wp_next_scheduled( 'lemonway_payment_status_checking' ) ) {
			wp_schedule_event( time(), 'daily', 'lemonway_payment_status_checking' );
		}
	}

	/**
	 * Check pending Lemonway payments and update WooCommerce order status.
	 *
	 * @param int|null $order_id Optional. Specific order ID to check.
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	public function payment_status_checking( $order_id = null ) {
		if ( $order_id ) {
			$order  = wc_get_order( absint( $order_id ) );
			$orders = $order instanceof WC_Order ? array( $order ) : array();
		} else {
			Helper::log(
				array(
					'Message'  => 'Started Lemonway payment status synchronization',
					'Order ID' => $order_id ?? 'Cron Batch',
				),
				'Payment Status',
				'info',
				'payment-status-checking'
			);

			$orders = wc_get_orders(
				array(
					'limit'      => -1,
					'status'     => 'any',
					'meta_query' => array(
						array(
							'key'     => 'lemonway_transaction_payment_status',
							'value'   => 'pending',
							'compare' => '=',
						),
					),
				)
			);
		}

		if ( ! $orders ) {
			Helper::log(
				array(
					'Message' => 'Orders not found for pending payment status',
				),
				'Payment Status',
				'info',
				'payment-status-checking'
			);

			return false;
		}

		$handler = new Handler();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			if ( $order->is_paid() || $order->has_status( array( 'completed', 'processing' ) ) ) {
				continue;
			}

			$status = $order->get_meta( 'lemonway_transaction_payment_status' );

			if ( in_array( $status, array( Helper::STATUS_COMPLETED, Helper::STATUS_CANCELLED, Helper::STATUS_FAILED ), true ) ) {
				continue;
			}

			$lemonway_transaction_id = Helper::get_order_transaction_id_key_value( $order );

			if ( empty( $lemonway_transaction_id ) ) {
				continue;
			}

			$transaction         = new Transaction( Helper::get_order_payment_mode( $order ) );
			$transaction_details = $transaction->retrieve( $lemonway_transaction_id );

			if ( is_wp_error( $transaction_details ) ) {
				Helper::log(
					array(
						'Order ID'                => $order->get_id(),
						'Lemonway transaction ID' => $lemonway_transaction_id,
						'Message'                 => 'Failed to retrieve transaction details',
						'Status'                  => $status,
						'API Response'            => $transaction_details,
					),
					'Lemonway Transaction',
					'debug',
					'payment-status-checking'
				);

				continue;
			}

			Helper::log(
				array(
					'Order ID'                     => $order->get_id(),
					'Lemonway order transition ID' => $lemonway_transaction_id,
					'Message'                      => 'Lemonway transaction status retrieved successfully',
					'Status'                       => $status,
					'API Response'                 => $transaction_details,
				),
				'Lemonway Transaction',
				'debug',
				'payment-status-checking'
			);

			Helper::log(
				array(
					'Message'  => 'Handling Lemonway payment after transaction status check',
					'Order ID' => $order->get_id(),
				),
				'Payment Status',
				'info',
				'payment-status-checking'
			);

			$handler->lemonway_payment_handle( $order );
		}

		return true;
	}
}
