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
use WC_Order;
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
	 *
	 * @todo mannully check status)
	 */
	public function hooks() {
		add_action( 'lemonway_payment_p2p_transaction', array( $this, 'schedule_p2p_transaction' ) );
		add_action( 'lemonway_payment_status_checking', array( $this, 'payment_status_checking' ) );

		add_action( 'lemonway_account_status_checking', array( $this, 'account_status_checking' ), PHP_INT_MAX );
		/*add_action( 'wp_ajax_nopriv_lemonway_account_status_checking', array( $this, 'account_status_checking' ) );
		add_action( 'wp_ajax_lemonway_account_status_checking', array( $this, 'account_status_checking' ) );*/

		/*
		add_action( 'wp_ajax_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );
		add_action( 'wp_ajax_nopriv_test_order_cron_hook', array( $this, 'schedule_p2p_transaction' ) );*/
		// add_action( 'current_screen', array( $this, 'trigger_on_admin_edit_page' ), 10, 1 );
	}

	public function trigger_on_admin_edit_page( $screen ) {
		// Order edit screen.
		if ( in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			$order_id = 0;

			// Legacy orders (CPT).
			if ( $screen->id === 'shop_order' && isset( $_GET['post'] ) ) {
				$order_id = absint( $_GET['post'] );
			}

			// HPOS orders.
			if ( $screen->id === 'woocommerce_page_wc-orders' && isset( $_GET['id'] ) ) {
				$order_id = absint( $_GET['id'] );
			}

			if ( $order_id > 0 ) {
				do_action( 'lemonway_payment_p2p_transaction', $order_id );
				do_action( 'lemonway_payment_status_checking', $order_id );
			}
		}

		// User edit screen.
		/*
		if ( $screen->id === 'user-edit' && isset( $_GET['user_id'] ) ) {
			$user_id = absint( $_GET['user_id'] );

			if ( $user_id > 0 ) {
				do_action( 'lemonway_account_status_checking', $user_id );
			}
		}*/

		return $screen;
	}

	public function trigger_on_user_edit_page( $screen ) {
		$user_id = 0;

		// User edit screen.
		if ( $screen->id === 'user-edit' && isset( $_GET['user_id'] ) ) {
			$user_id = absint( $_GET['user_id'] );
		}

		if ( $user_id > 0 ) {
			do_action( 'lemonway_account_status_checking', $user_id );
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
		$account = new Account();
		$users   = array();
		// Use WP current timestamp.
		$now         = time();
		$referrer    = isset( $_SERVER['HTTP_REFERER'] ) ?
			sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) :
			'N/A';
		$log_message = array(
			'Schedule Account Status' => 'account-status-checking',
			'Message'                 => 'Started merchant account status synchronization',
			'Referrer URL'            => $referrer,
		);

		if ( ! empty( $user_id ) ) {

			$user_id = (int) $user_id;

			// Early guard: already connected.
			if ( ! empty( Helper::getMerchantId( $user_id ) ) ) {
				$log_message['Message'] = 'Skipped account sync: merchant wallet already connected';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );

				return true;
			}

			$users[] = (object) array( 'ID' => $user_id );

		} else {

			$user_query = new WP_User_Query(
				array(
					'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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
				$log_message['Message'] = 'No pending merchant accounts found for status synchronization';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );

				return true;
			}
		}

		foreach ( $users as $user ) {

			$user_id = (int) $user->ID;

			$log_message['User ID'] = $user_id;

			// Final guard (covers both modes).
			if ( Helper::getMerchantId( $user_id ) ) {
				$log_message['Message'] = 'Already Connected';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );

				continue;
			}

			$lw_account_id = Helper::getMerchantAccountId( $user_id );
			if ( empty( $lw_account_id ) ) {
				$log_message['Message'] = 'Skipped account sync: Lemonway account ID missing';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );
				continue;
			}
			$log_message['Message']    = 'Fetching Lemonway merchant account details';
			$log_message['Account ID'] = $lw_account_id;

			Helper::log(
				$log_message,
				'Account Status',
				'info',
				'account-status-checking'
			);
			$lw_account_details = $account->getLegalAccount( $lw_account_id );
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
				$log_message['Message'] = 'Merchant account sync postponed: account not ready';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );

				update_user_meta( $user_id, 'lemonway_account_blocked_until', strtotime( '+1 day', $now ) );
				continue;
			}

			// Final guard: don't overwrite existing merchant ID.
			if ( ! empty( Helper::getMerchantId( $user_id ) ) ) {
				$log_message['Message'] = 'Merchant wallet already exists';
				Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );
				continue;
			}

			$wallet_id = $lw_account_details['profiles'][0]['wallets'][0]['id'];

			$log_message['Message']   = 'Merchant wallet ID synchronized successfully';
			$log_message['Wallet ID'] = $wallet_id;
			Helper::log( $log_message, 'Account Status', 'info', 'account-status-checking' );

			Helper::updateMerchantId( $user_id, $wallet_id );
		}

		return true;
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
		}

		$orders = wc_get_orders( $args );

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

			$transaction         = new Transaction();
			$transaction_details = $transaction->retrieve( $lemonway_transaction_id );

			if ( is_wp_error( $transaction_details ) ) {

				$log_message = array(
					'Parent Order ID'        => $order_id,
					'Order ID'               => $order->get_id(),
					'Vendor ID'              => dokan_get_seller_id_by_order( $order->get_id() ),
					'Lemonway transition ID' => $lemonway_transaction_id,
					'Message'                => 'Failed to retrieve transaction details',
					'Status'                 => $status,
					'Data'                   => $args,
					'API Response'           => $transaction_details,
				);
				Helper::log( $log_message, 'Lemonway Transaction', 'debug', 'payment-status-checking' );

				continue;
			}

			$log_message = array(
				'Parent Order ID'              => $order_id,
				'Order ID'                     => $order->get_id(),
				'Vendor ID'                    => dokan_get_seller_id_by_order( $order->get_id() ),
				'Lemonway order transition ID' => $lemonway_transaction_id,
				'Message'                      => 'Lemonway transaction status retrieved successfully',
				'Status'                       => $status,
				'Data'                         => $args,
				'API Response'                 => $transaction_details,
			);
			Helper::log( $log_message, 'Lemonway Transaction', 'debug', 'payment-status-checking' );

			Helper::log(
				array(
					'Message'  => 'Handling Lemonway payment after transaction status check',
					'Order ID' => $order->get_id(),
				),
				'Payment Status',
				'info',
				'payment-status-checking'
			);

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

		$log_message = array(
			'Message'  => 'Started Lemonway settlement synchronization',
			'Order ID' => $order_id ?? 'Cron Batch',
		);
		if ( ! $order_id ) {
			Helper::log(
				$log_message,
				'Settlement Status',
				'info',
				'settlement-p2p-status-checking'
			);
		}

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

			$query = new WP_Query( $args );
			if ( ! empty( $query->posts ) ) {
				$orders = array_map( 'wc_get_order', $query->posts );
			}
		}

		if ( empty( $orders ) ) {
			$log_message['Message'] = 'No eligible orders found for Lemonway settlement';
			Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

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

				$log_message['Message'] = 'Skipped settlement: order already completed';
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

				continue;
			}

			$transition_id = Helper::getOrderTransactionID( $order_id );

			if ( ! $transition_id ) {

				$log_message['Message'] = 'Lemonway transaction ID missing';
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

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

				$log_message['Message']      = 'Failed to retrieve Lemonway transaction';
				$log_message['API Response'] = $response;
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );
				continue;

			}

			$transaction_status = $response['transactions']['value'][0]['status'] ?? null;
			if ( $transaction_status !== 0 ) {

				$log_message['Message']           = 'Skipped settlement: Lemonway transaction is not completed';
				$log_message['Transition Status'] = $transaction_status;
				Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

				continue;
			}

			$sub_orders          = Helper::getAllOrdersToProcessed( $order );
			$transaction_history = array();

			$all_success      = true;
			$data             = array();
			$vendor_id        = null;
			$payment_response = null;

			foreach ( $sub_orders as $sub_order ) {

				$sub_order_id       = $sub_order->get_id();
				$vendor_id          = dokan_get_seller_id_by_order( $sub_order_id );
				$vendor_earning     = dokan()->commission->get_earning_by_order( $sub_order, 'seller' );
				$vendor_merchant_id = Helper::getMerchantId( $vendor_id );
				$vendor_account_id  = Helper::getMerchantAccountId( $vendor_id );

				$log_message = array_merge(
					$log_message,
					array(
						'Sub Order ID'        => $sub_order_id,
						'Vendor ID'           => $vendor_id,
						'Lemonway Wallet ID'  => $vendor_merchant_id,
						'Lemonway account ID' => $vendor_account_id,
					)
				);

				if (
					$sub_order->get_meta( 'lemonway_p2p_transaction_id', true ) ||
					$sub_order->get_meta( 'completed', true )
				) {

					$log_message['Message']      = 'Skipped sub-order: settlement already processed';
					$log_message['Order Status'] = $sub_order->get_meta( 'completed', true );
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

					continue;
				}

				// Retry logic: if we set a "retry after" meta, skip until that time.
				$retry_after = (int) $sub_order->get_meta( 'lemonway_p2p_retry_after', true );
				if ( $retry_after && $retry_after > current_datetime()->getTimestamp() ) {

					$log_message['Message']     = 'Skipped sub-order: retry already scheduled';
					$log_message['Retry After'] = $retry_after;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

					continue; // skip for now.
				}

				$account            = new Account();
				$has_payment_accept = $account->hasPaymentAccept( $vendor_account_id, $vendor_merchant_id );

				if ( ! $has_payment_accept['status'] ) {

					$sub_order->update_meta_data( 'lemonway_p2p_retry_after', current_datetime()->getTimestamp() + DAY_IN_SECONDS );
					$sub_order->save();

					$log_message['Message'] = $has_payment_accept['message'] . ' Will retry in 24 hours.';
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );
					continue;
				}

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

				Helper::log(
					array(
						'Message'           => 'Sending Lemonway P2P settlement request',
						'Debit Account ID'  => $data['debitAccountId'],
						'Credit Account ID' => $data['creditAccountId'],
						'Amount'            => $data['amount'],
						'Order ID'          => $order_id,
						'Sub Order ID'      => $sub_order_id,
					),
					'Settlement Status',
					'debug',
					'settlement-p2p-status-checking'
				);

				$payment_response = $payment_api->p2p( $data );

				if ( is_wp_error( $payment_response ) || ( $payment_response['transaction']['status'] ?? null ) !== 3 ) {
					$all_success = false;
					$sub_order->update_meta_data( 'lemonway_p2p_retry_after', current_datetime()->getTimestamp() + DAY_IN_SECONDS );
					$sub_order->save();

					$log_message['Message']      = 'P2P settlement failed: retry scheduled after 24 hours';
					$log_message['Data']         = $data;
					$log_message['Vendor ID']    = $vendor_id;
					$log_message['API Response'] = $payment_response;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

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
				// Store transaction history.
				Helper::orderLog( $sub_order, 'lemonway_p2p_transaction_details', $payment_response, );
				$sub_order->save();

				Helper::log(
					array(
						'Message'        => 'Lemonway P2P settlement completed successfully',
						'Order ID'       => $order_id,
						'Sub Order ID'   => $sub_order_id,
						'Transaction ID' => $payment_response['transaction']['id'],
					),
					'Settlement Status',
					'info',
					'settlement-p2p-status-checking'
				);

				$transaction_history[] = $payment_response;
			}

			// Update parent order meta.
			if ( ! empty( $transaction_history ) ) {

				// Store transaction history.
				Helper::orderLog( $order, 'lemonway_payment_settlement_details', $transaction_history, );

				if ( $all_success ) {

					$log_message['Message']      = 'Lemonway settlement completed successfully';
					$log_message['Data']         = $data;
					$log_message['Vendor ID']    = $vendor_id;
					$log_message['API Response'] = $payment_response;
					Helper::log( $log_message, 'Settlement Status', 'info', 'settlement-p2p-status-checking' );

					$order->update_meta_data( 'lemonway_p2p_transaction_status', 'completed' );
				}

				$order->save();
			}
		}

		return true;
	}
}
