<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use Lemonway\Common\Utils\Errors;
use Lemonway\Integrations\Lemonway\Account;
use Lemonway\Integrations\Lemonway\Payment;
use Lemonway\Integrations\Lemonway\Transaction;
use WC_Background_Process;
use WP_Query;
use WP_User_Query;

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

		add_action( 'lemonway_account_status_checking', array( $this, 'account_status_checking' ) );

		/*
		add_action( 'wp_ajax_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );
		add_action( 'wp_ajax_nopriv_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );*/

		add_action( 'current_screen', array( $this, 'trigger_on_order_edit_page' ) );
	}

	function trigger_on_order_edit_page( $screen ) {
		$order_id = 0;

		// For legacy orders (CPT)
		if ( $screen->id === 'shop_order' && isset( $_GET['post'] ) ) {
			$order_id = intval( $_GET['post'] );
		}

		// For HPOS orders
		if ( $screen->id === 'woocommerce_page_wc-orders' && isset( $_GET['id'] ) ) {
			$order_id = intval( $_GET['id'] );
		}

		if ( $order_id > 0 ) {
			do_action( 'lemonway_payment_p2p_transaction', $order_id );
			do_action( 'lemonway_payment_status_checking', $order_id );
		}
	}

	/**
	 * Schedule event.
	 */
	protected function schedule_event() {
		if ( ! wp_next_scheduled( 'lemonway_payment_p2p_transaction' ) ) {
			wp_schedule_event( time(), 'daily', 'lemonway_payment_p2p_transaction' );
		}
		if ( ! wp_next_scheduled( 'lemonway_payment_status_checking' ) ) {
			wp_schedule_event( time(), 'daily', 'lemonway_payment_status_checking' );
		}
		if ( ! wp_next_scheduled( 'lemonway_account_status_checking' ) ) {
			wp_schedule_event( time(), 'daily', 'lemonway_account_status_checking' );
		}
	}

	public function account_status_checking( $user_id = null ) {

		$Account = new Account();
		$users   = array();
		// Use WP current timestamp
		$now = current_time( 'timestamp' );

		$log_message = array(
			'Schedule Account Status' => 'account_status_checking',
			'Message'                 => 'User Query',
		);

		if ( ! empty( $user_id ) ) {

			$user_id = (int) $user_id;

			// Early guard: already connected
			if ( ! empty( Helper::getMerchantId( $user_id ) ) ) {
				$log_message['Message'] = 'Already Connected';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );
				return true;
			}

			$users[] = (object) array( 'ID' => $user_id );

		} else {

			$user_query = new WP_User_Query(
				array(
					'meta_query'    => array(
						array(
							'key'     => Helper::getMerchantAccountIdKey(),
							'value'   => '',
							'compare' => '!=',
						),
						array(
							'relation' => 'OR',
							array(
								'key'     => Helper::getMerchantKey(),
								'value'   => '',
								'compare' => '=',
							),
							array(
								'key'     => Helper::getMerchantKey(),
								'value'   => '',
								'compare' => 'NOT EXISTS',
							),
						),
						// 3️⃣ Exclude currently blocked users
						array(
							'relation' => 'OR',
							array(
								'key'     => 'lemonway_account_blocked_until',
								'value'   => $now,
								'compare' => '<',
								'type'    => 'NUMERIC',
							),
							array(
								'key'     => 'lemonway_account_blocked_until',
								'compare' => 'NOT EXISTS',
							),
						),
					),
					'fields'        => array( 'ID' ),
					'cache_results' => false,
				)
			);

			$users = $user_query->get_results();

			if ( empty( $users ) ) {
				$log_message['Message'] = 'Not found users';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );
				return true;
			}
		}

		foreach ( $users as $user ) {

			$user_id = (int) $user->ID;

			$log_message = array_merge(
				$log_message,
				array(
					'User ID' => $user_id,
				)
			);

			// Final guard (covers both modes)
			if ( Helper::getMerchantId( $user_id ) ) {
				$log_message['Message'] = 'Already Connected';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );

				continue;
			}

			$lw_account_id = Helper::getMerchantAccountId( $user_id );
			if ( empty( $lw_account_id ) ) {
				$log_message['Message'] = 'Merchant Account not found';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );
				continue;
			}

			$lw_account_details = $Account->getLegalAccount( $lw_account_id );
			$log_message        = array_merge(
				$log_message,
				array(
					'Account ID'     => $lw_account_id,
					'Account Status' => $lw_account_details['status'],
				)
			);

			if (
				empty( $lw_account_details['status'] ) ||
				$lw_account_details['status'] !== 'ACCEPTED' ||
				empty( $lw_account_details['profiles'][0]['wallets'][0]['id'] )
			) {
				$log_message['Message'] = 'Merchant Account blocked for 1 day to sync';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );

				update_user_meta( $user_id, 'lemonway_account_blocked_until', strtotime( '+1 day', $now ) );
				continue;
			}

			// Final guard: don't overwrite existing merchant ID
			if ( ! empty( Helper::getMerchantId( $user_id ) ) ) {
				$log_message['Message'] = 'Merchant Account exists';
				Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );
				continue;
			}

			$wallet_id = $lw_account_details['profiles'][0]['wallets'][0]['id'];

			$log_message['Message']   = 'Merchant Account Wallet ID updated';
			$log_message['Wallet ID'] = $wallet_id;
			Helper::log( $log_message, 'account_status', 'info', 'account-status-checking' );

			Helper::updateMerchantId( $user_id, $wallet_id );

			return true;

		}
	}

	public function payment_status_checking( $order_id = null ) {
		$args = array(
			'limit'        => - 1,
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
	public function schedule_p2p_transaction( $order_id = null ) {
		$orders = array();

		$log_message = array(
			'Schedule P2P Transaction' => 'schedule_p2p_transaction',
		);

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
			$log_message['Message'] = 'No order to process';
			Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );
			return false;
		}

		$transaction_api = new Transaction();
		$payment_api     = new Payment();

		foreach ( $orders as $order ) {

			$order_id    = $order->get_id();
			$log_message = array_merge(
				$log_message,
				array(
					'Parent Order ID' => $order_id,
				)
			);

			if ( $order->get_meta( 'lemonway_p2p_transaction_status' ) === 'completed' ) {

				$log_message['Message'] = 'Order already processed';
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

				continue;
			}

			$transition_id = Helper::getOrderTransactionID( $order_id );

			if ( ! $transition_id ) {

				$log_message['Message'] = 'Order has no Lemonway transaction id';
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

				continue;
			}
			$log_message = array_merge(
				$log_message,
				array(
					'Transition ID' => $transition_id,
				)
			);

			$response = $transaction_api->retrieve( $transition_id );

			if ( is_wp_error( $response ) ) {

				$log_message['Message']      = 'Transition ID retrieve error';
				$log_message['API Response'] = $response;
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );
				continue;

			}

			$transaction_status = $response['transactions']['value'][0]['status'] ?? null;
			if ( $transaction_status !== 0 ) {

				$log_message['Message']           = 'Transition Status not equal to 0';
				$log_message['Transition Status'] = $transaction_status;
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

				continue;
			}

			$sub_orders          = Helper::getAllOrdersToProcessed( $order );
			$transaction_history = $order->get_meta( 'lemonway_payment_settlement_details', true );
			$transaction_history = ! empty( $transaction_history ) ? $transaction_history : array();
			$all_success         = true;
			$data                = $vendor_id = $payment_response = null;

			foreach ( $sub_orders as $sub_order ) {

				$sub_order_id = $sub_order->get_id();
				$vendor_id          = dokan_get_seller_id_by_order( $sub_order_id );
				$vendor_earning     = dokan()->commission->get_earning_by_order( $sub_order, 'seller' );
				$vendor_merchant_id = Helper::getMerchantId( $vendor_id );
				$vendor_account_id  = Helper::getMerchantAccountId( $vendor_id );

				$log_message = array_merge(
					$log_message,
					array(
						'Sub Order ID'        => $sub_order_id,
						'Vendor ID'           => $vendor_id,
						'Lemeonway Wallet ID' => $vendor_merchant_id,
						'Lemonway account ID' => $vendor_account_id,
					)
				);

				if (
					$sub_order->get_meta( 'lemonway_p2p_transaction_id', true ) ||
					$sub_order->get_meta( 'completed', true )
				) {

					$log_message['Message']      = 'Order already processed';
					$log_message['Order Status'] = $sub_order->get_meta( 'completed', true );
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

					continue;
				}

				// Retry logic: if we set a "retry after" meta, skip until that time.
				$retry_after = (int) $sub_order->get_meta( 'lemonway_p2p_retry_after', true );
				if ( $retry_after && $retry_after > current_datetime()->getTimestamp() ) {

					$log_message['Message']     = 'Order skip to processed';
					$log_message['Retry After'] = $retry_after;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

					continue; // skip for now.
				}

				$Account            = new Account();
				$has_payment_accept = $Account->hasPaymentAccept( $vendor_account_id, $vendor_merchant_id );

				if ( ! $has_payment_accept['status'] ) {

					$sub_order->update_meta_data( 'lemonway_p2p_retry_after', current_datetime()->getTimestamp() + DAY_IN_SECONDS );
					$sub_order->save();

					$log_message['Message'] = $has_payment_accept['message'] . ' Will retry in 24 hours.';
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );
					continue;
				}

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

					$log_message['Message']      = 'P2P transition failed & P2P skipped – vendor not found. Will retry after 24h.';
					$log_message['Data']         = $data;
					$log_message['Vendor ID']    = $vendor_id;
					$log_message['API Response'] = $payment_response;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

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

					$log_message['Message']      = 'Settlement transition successful';
					$log_message['Data']         = $data;
					$log_message['Vendor ID']    = $vendor_id;
					$log_message['API Response'] = $payment_response;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status' );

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
