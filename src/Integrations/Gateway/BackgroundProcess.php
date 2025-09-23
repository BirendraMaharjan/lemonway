<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use Lemonway\Common\Utils\Errors;
use Lemonway\Integrations\Lemonway\Payment;
use Lemonway\Integrations\Lemonway\Transaction;
use WC_Background_Process;
use WP_Query;

/**
 * Class BackgroundProcess
 *
 * @package OnlinePaymentPlatformGateway\Integrations\Widget
 */
class BackgroundProcess {
	/**
	 * Initialize the class.
	 */
	public function init() {
		/**
		 * Integration classes instantiates before anything else
		 *
		 * @see Bootstrap::__construct
		 *
		 * Widget is registered via the app/general/widgets class, but it is also
		 * possible to register from this class
		 * @see Widgets
		 */

		$this->hooks();
		$this->schedule_event();
	}


	/**
	 * Init all the hooks
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'lemonway_payment_p2p_transaction', array( $this, 'schedule_p2p_transaction' ) );
		add_action( 'lemonway_payment_status_checking', array( $this, 'payment_status_checking' ) );

		/*add_action( 'wp_ajax_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );
		add_action( 'wp_ajax_nopriv_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );*/
	}


	/**
	 * Schedule event.
	 */
	protected function schedule_event() {
		if ( ! wp_next_scheduled( 'lemonway_payment_p2p_transaction' ) ) {
			wp_schedule_event( time(), 'hourly', 'lemonway_payment_p2p_transaction' );
		}
		if ( ! wp_next_scheduled( 'lemonway_payment_status_checking' ) ) {
			wp_schedule_event( time(), 'hourly', 'lemonway_payment_status_checking' );
		}
	}

	public function payment_status_checking( $order_id = null ) {
		$args = array(
			'limit'        => -1,
			'post_status'  => 'any',
			'meta_key'     => 'lemonway_transaction_payment_status', // phpcs:ignore
			'meta_value'   => 'pending', // phpcs:ignore
			'meta_compare' => '=', // phpcs:ignore
		);

		if ( $order_id ) {
			$args['post__in'] = array( $order_id );
		}

		$orders = wc_get_orders( $args );

		if ( ! $orders ) {
			return false;
		}

		foreach ( $orders as $order ) {
			if ( $order->has_status( 'completed' ) || $order->has_status( 'processing' ) ) {
				continue;
			}

			$status = $order->get_meta( 'lemonway_transaction_payment_status' );

			if ( $status === 'completed' || $status === 'canceled' ) {
				continue;
			}

			$lemonway_transaction_id = Helper::getOrderTransactionID( $order );

			if ( empty( $lemonway_transaction_id ) ) {
				continue;
			}

			$transaction         = new transaction();
			$transaction_details = $transaction->retrieve( $lemonway_transaction_id );

			if ( is_wp_error( $transaction_details ) ) {

				$log_message = array(
					'Parent Order ID'               => $order_id,
					'Order ID'                      => $order->get_id(),
					'Vendor ID'                     => dokan_get_seller_id_by_order( $order->get_id() ),
					'Lemeonway order transition ID' => $lemonway_transaction_id,
					'Message'                       => __( 'Transaction retrieve fail.', 'lemonway' ),
					'Status'                        => $status,
					'Data'                          => $args,
					'API Response'                  => $transaction_details,
				);
				Helper::log( $log_message, '$transaction->retrieve', 'debug', 'payment_status' );

				continue;
			}

			$log_message = array(
				'Parent Order ID'               => $order_id,
				'Order ID'                      => $order->get_id(),
				'Vendor ID'                     => dokan_get_seller_id_by_order( $order->get_id() ),
				'Lemeonway order transition ID' => $lemonway_transaction_id,
				'Message'                       => __( 'Transaction retrieve success.', 'lemonway' ),
				'Status'                        => $status,
				'Data'                          => $args,
				'API Response'                  => $transaction_details,
			);
			Helper::log( $log_message, '$transaction->retrieve', 'debug', 'payment_status' );

			( new Handler() )->lemonwayPaymentHandle( $order );
		}
	}

	/**
	 * Schedule P2P transactions for Lemonway.
	 *
	 * Processes either a specific order or all eligible orders with completed payments
	 * but not yet completed P2P transactions.
	 *
	 * @param int|null $order_id Optional. Specific order ID to process. Default null.
	 *
	 * @return bool True if processed at least one order, false otherwise.
	 */
	public function schedule_p2p_transaction( $order_id = 9332 ) {
		$orders = array();

		// Load specific order if ID provided.
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				$orders[] = $order;
			}
		} else {
			// Fetch all eligible orders.
			$args = array(
				'post_type'      => 'shop_order',
				'post_status'    => array( 'wc-processing', 'wc-on-hold', 'wc-completed' ),
				'posts_per_page' => - 1,
				'post_parent'    => 0,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => 'lemonway_transaction_payment_status',
						'value'   => 'completed',
						'compare' => '=',
					),
					array(
						'key'     => 'lemonway_payment_type',
						'compare' => 'EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'lemonway_p2p_transaction_status',
							'value'   => 'completed',
							'compare' => '!=',
						),
						array(
							'key'     => 'lemonway_p2p_transaction_status',
							'compare' => 'NOT EXISTS',
						),
					),
				),
			);

			$query = new WP_Query( $args );
			if ( ! empty( $query->posts ) ) {
				$orders = array_map( 'wc_get_order', $query->posts );
			}
		}

		if ( empty( $orders ) ) {
			return false;
		}

		$transaction_api = new Transaction();
		$payment_api     = new Payment();

		foreach ( $orders as $order ) {

			if ( $order->get_meta( 'lemonway_p2p_transaction_status' ) === 'completed' ) {
				continue;
			}

			$order_id      = $order->get_id();
			$transition_id = Helper::getOrderTransactionID( $order_id );

			if ( ! $transition_id ) {
				continue;
			}

			$response = $transaction_api->retrieve( $transition_id );

			if ( is_wp_error( $response ) ) {
				$this->log(
					array(
						'Order ID'      => $order_id,
						'Transition ID' => $transition_id,
						'Message'       => __( 'Transition ID retrieve error', 'lemonway' ),
						'API Response'  => $response,
					),
					'$transaction_api->retrieve'
				);
				continue;
			}

			$transaction_status = $response['transactions']['value'][0]['status'] ?? null;
			if ( $transaction_status !== 0 ) {
				continue;
			}

			$sub_orders          = Helper::getAllOrdersToProcessed( $order );
			$transaction_history = $order->get_meta( 'lemonway_payment_settlement_details', true );
			$transaction_history = ! empty( $transaction_history ) ? $transaction_history : array();
			$all_success         = true;

			foreach ( $sub_orders as $sub_order ) {

				$sub_order_id = $sub_order->get_id();

				if (
					$sub_order->get_meta( 'lemonway_p2p_transaction_id', true ) ||
					$sub_order->get_meta( 'completed', true )
				) {
					continue;
				}

				// Retry logic: if we set a "retry after" meta, skip until that time.
				$retry_after = (int) $sub_order->get_meta( 'lemonway_p2p_retry_after', true );
				if ( $retry_after && $retry_after > current_datetime()->getTimestamp() ) {
					continue; // skip for now.
				}

				$vendor_id          = dokan_get_seller_id_by_order( $sub_order_id );
				$vendor_earning     = dokan()->commission->get_earning_by_order( $sub_order, 'seller' );
				$vendor_merchant_id = Helper::getMerchantId( $vendor_id );

				// $iban = $payment_api->ibanStatus($vendor_merchant_id);

				$data = array(
					'debitAccountId'  => Helper::getTechnicalAccountId(),
					'creditAccountId' => $vendor_merchant_id,
					'amount'          => Helper::toCents( $vendor_earning ),
					'comment'         => sprintf(
						'Settlement order_id %d and sub_order_id %d',
						$order_id,
						$sub_order_id
					),
				);

				$payment_response = $payment_api->p2p( $data );

				if ( is_wp_error( $payment_response ) || ( $payment_response['transaction']['status'] ?? null ) !== 3 ) {
					$all_success = false;
					$sub_order->update_meta_data( 'lemonway_p2p_retry_after', current_datetime()->getTimestamp() + DAY_IN_SECONDS );
					$sub_order->save();

					$this->log(
						array(
							'Parent Order ID' => $order_id,
							'Order ID'        => $sub_order_id,
							'Vendor ID'       => $vendor_id,
							'Transition ID'   => $transition_id,
							'Message'         => __( 'P2P transition failed & P2P skipped – vendor not found. Will retry after 24h.', 'lemonway' ),
							'Data'            => $data,
							'API Response'    => $payment_response,
						),
						'$payment_api->p2p'
					);
					continue;
				}

				// Success: update sub-order.
				$sub_order->add_order_note(
					sprintf(
						'Lemonway settlement transition ID: %s',
						esc_html( $payment_response['transaction']['id'] )
					)
				);

				$sub_order->update_meta_data( 'lemonway_p2p_transaction_id', $payment_response['transaction']['id'] );
				$sub_order->update_meta_data( 'lemonway_p2p_transaction_status', 'completed' );
				$sub_order->update_meta_data( 'lemonway_p2p_transaction_details', $payment_response );
				$sub_order->save();

				$transaction_history[] = $payment_response;
			}

			// Update parent order meta.
			if ( ! empty( $transaction_history ) ) {
				$order->update_meta_data( 'lemonway_payment_settlement_details', $transaction_history );

				if ( $all_success ) {
					$order->update_meta_data( 'lemonway_p2p_transaction_status', 'completed' );
				}

				$order->save();
			}
		}

		return true;
	}


	/**
	 * Regenerate all lookup table data.
	 */
	public function schedule_p2p_transaction1( $order_id = null ) {
		$i    = 0;
		$args = array(
			'post_type'      => 'shop_order',
			'post_status'    => array( 'wc-processing', 'wc-on-hold', 'wc-completed' ),
			'posts_per_page' => - 1,
			'post_parent'    => 0,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'key'     => 'lemonway_transaction_payment_status',
					'value'   => 'completed',
					'compare' => '=',
				),
				array(
					'key'     => 'lemonway_payment_type',
					'compare' => 'EXISTS',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'lemonway_p2p_transaction_status',
						'value'   => 'completed',
						'compare' => '!=',
					),
					array(
						'key'     => 'lemonway_p2p_transaction_status',
						'compare' => 'NOT EXISTS',
					),
				),
			),
		);

		if ( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( $order && $order instanceof \WC_Order ) {
				$orders[] = $order;
			}
		} else {
			// Existing logic for fetching all matching orders.
			$query  = new WP_Query( $args );
			$orders = array_map( 'wc_get_order', $query->posts );
		}

		if ( empty( $orders ) ) {
			return false;
		}

		$transaction = new Transaction();
		$payment     = new Payment();

		foreach ( $orders as $order ) {

			$order = wc_get_order( $order->ID );

			if ( $order->get_meta( 'lemonway_p2p_transaction_status' ) === 'completed' ) {
				continue;
			}

			if ( ! $order->has_status( 'processing' ) && ! $order->has_status( 'on-hold' ) && ! $order->has_status( 'wc-completed' ) ) {
				continue;
			}

			$order_id                     = $order->get_id();
			$lemonway_order_transition_id = Helper::getOrderTransactionID( $order_id );

			if ( ! $lemonway_order_transition_id ) {
				continue;
			}

			$response = $transaction->retrieve( $lemonway_order_transition_id );

			if ( is_wp_error( $response ) ) {

				$message = __( 'Transition ID retrieve error', 'lemonway' );

				$log_message = array(
					'Order ID'                      => $order_id,
					'Lemeonway order transition ID' => $lemonway_order_transition_id,
					'Message'                       => $message,
					'API Response'                  => $response,
				);
				$this->log( $log_message, '$transaction->retrieve' );

				Errors::writeLogCron( $response );
				continue;
			}

			$transaction_status = $response['transactions']['value'][0]['status'];
			if ( $transaction_status !== 0 ) {
				continue;
			}

			$all_orders = Helper::getAllOrdersToProcessed( $order );

			$transaction_details = array();
			foreach ( $all_orders as $tmp_order ) {

				if ( ! empty( $tmp_order->get_meta( 'lemonway_p2p_transaction_id', true ) ) ) {
					continue;
				}

				$tmp_order_id       = $tmp_order->get_id();
				$vendor_id          = dokan_get_seller_id_by_order( $tmp_order_id );
				$vendor             = dokan()->vendor->get( $vendor_id );
				$vendor_raw_earning = dokan()->commission->get_earning_by_order( $tmp_order, 'seller' );
				$total_cost         = Helper::toCents( $tmp_order->get_total() );

				/**
				 * $store_info = dokan_get_store_info( $vendor_id );
				 *
				 * // 19% extra commission for Germany vendor
				 * $store_country = $store_info['address']['country'] ?? '';
				 * if ( $store_country === 'DE' ) {
				 * $vendor_raw_earning = $vendor_raw_earning + ( $vendor_raw_earning * 19 / 100 );
				 * }
				 */

				$data = array(
					'debitAccountId'  => Helper::getTechnicalAccountId(),
					'creditAccountId' => Helper::getMerchantId( $vendor_id ),
					'amount'          => Helper::toCents( $vendor_raw_earning ),
					'comment'         => "Settlement order_id {$order_id} and sub_order_id {$tmp_order_id} ",
				);

				$payment_response = $payment->p2p( $data );

				if ( is_wp_error( $payment_response ) ) {

					Errors::writeLogCron( $payment_response );

					$message = esc_html__( 'P2P transition has been unsuccessful.', 'lemonway' );

					$log_message = array(
						'Parent Order ID'               => $order_id,
						'Order ID'                      => $tmp_order_id,
						'Vendor ID'                     => $vendor_id,
						'Lemeonway order transition ID' => $lemonway_order_transition_id,
						'Message'                       => $message,
						'Data'                          => $data,
						'API Response'                  => $payment_response,
					);
					$this->log( $log_message, '$payment->p2p' );

					break;
				}

				if ( $payment_response['transaction']['status'] !== 3 ) {

					Errors::writeLogCron( $payment_response );

					$message = esc_html__( 'P2P transition failed: status is not 3.', 'lemonway' );

					$log_message = array(
						'Parent Order ID'               => $order_id,
						'Order ID'                      => $tmp_order_id,
						'Vendor ID'                     => $vendor_id,
						'Lemeonway order transition ID' => $lemonway_order_transition_id,
						'Message'                       => $message,
						'Data'                          => $data,
						'API Response'                  => $payment_response,
					);
					$this->log( $log_message, '$payment->p2p' );

					continue;
				}

				$tmp_order->add_order_note(
					wp_kses_post(
						sprintf(
							'Lemonway settlement transition ID: %s',
							esc_html( $payment_response['transaction']['id'] )
						)
					)
				);

				$message = esc_html__( 'P2P transition has been successful.', 'lemonway' );

				$log_message = array(
					'Parent Order ID'               => $order_id,
					'Order ID'                      => $tmp_order_id,
					'Vendor ID'                     => $vendor_id,
					'Lemeonway order transition ID' => $lemonway_order_transition_id,
					'Message'                       => $message,
					'Data'                          => $data,
					'API Response'                  => $payment_response,
				);
				$this->log( $log_message, '$payment->p2p', 'info' );

				// Get existing transaction history from order meta.
				$existing_history = $order->get_meta( 'lemonway_payment_settlement_details' );

				// Initialize history array if empty.
				if ( empty( $existing_history ) ) {
					$existing_history = array();
				}
				// Add new transaction to the history.
				$existing_history[] = $payment_response;

				$transaction_details[] = $existing_history;

				$tmp_order->update_meta_data( 'lemonway_p2p_transaction_id', $payment_response['transaction']['id'] );

				$tmp_order->update_meta_data( 'lemonway_p2p_transaction_details', $payment_response );

				$tmp_order->save();

				$order->update_meta_data( 'lemonway_p2p_transaction_details', $transaction_details );
				$order->save();
			}

			if ( isset( $payment_response['transaction']['id'] ) ) :
				$order->update_meta_data( 'lemonway_p2p_transaction_status', 'completed' );

				$order->save();
			endif;

		}
	}

	public function log( $log_message, $category = 'Settlement', $level = 'debug' ) {
		Helper::log( $log_message, $category, $level, 'settlement' );
	}
}
