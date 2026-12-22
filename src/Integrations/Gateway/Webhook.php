<?php
/**
 * Lemonway webhook receiver.
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use Lemonway\Integrations\Lemonway\Account;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class Webhook
 *
 * Receives Lemonway webhook notifications, acknowledges them quickly and then
 * re-fetches the authoritative state from the Lemonway API. Webhook payloads
 * are only used as a trigger; they never change an order or vendor directly.
 */
class Webhook {

	/**
	 * Notification categories handled by the onboarding/vendor pipeline.
	 *
	 * Includes the wallet categories: 8 (wallet status changed), 13 (blocked
	 * wallet) and 52 (wallet creation state changed).
	 *
	 * @var array
	 */
	private const ONBOARDING_CATEGORIES = array( '8', '9', '13', '49', '50', '52', '53', '54' );

	/**
	 * Notification categories that report a wallet status change.
	 *
	 * @var array
	 */
	private const WALLET_CATEGORIES = array( '8', '13', '52' );

	/**
	 * Notification categories handled by the payment/order pipeline.
	 *
	 * @var array
	 */
	private const PAYMENT_CATEGORIES = array( '10', '11', '12', '14', '15', '17', '19', '20', '21', '22', '37', '42', '45', '47' );

	/**
	 * Initialize the class.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'registerRoute' ) );
		add_action( 'lemonway_process_webhook', array( $this, 'process' ) );
	}

	/**
	 * Register the public REST endpoint used by Lemonway.
	 */
	public function registerRoute() {
		register_rest_route(
			'lemonway/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'receive' ),
				// Public endpoint: authentication is handled by the shared token below.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Receive a webhook, validate it and queue the real work.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 *
	 * @return WP_REST_Response
	 */
	public function receive( WP_REST_Request $request ) {
		$secret = Helper::ensureWebhookSecret();

		if ( '' === $secret ) {
			Helper::log(
				array( 'Message' => 'Webhook secret is not configured; request rejected.' ),
				'Webhook',
				'warning',
				'webhook'
			);

			return new WP_REST_Response( array( 'success' => false ), 503 );
		}

		if ( ! $this->isAuthorized( $request, $secret ) ) {
			Helper::log(
				array( 'Message' => 'Rejected webhook with an invalid token.' ),
				'Webhook',
				'warning',
				'webhook'
			);

			return new WP_REST_Response( array( 'success' => false ), 401 );
		}

		if ( $this->isRateLimited() ) {
			return new WP_REST_Response( array( 'success' => false ), 429 );
		}

		$payload = $request->get_json_params();

		if ( empty( $payload ) ) {
			$payload = $request->get_body_params();
		}

		if ( empty( $payload ) ) {
			$payload = json_decode( (string) $request->get_body(), true );
		}

		if ( ! is_array( $payload ) || empty( $payload ) ) {
			return new WP_REST_Response( array( 'success' => false ), 400 );
		}

		// Audit log (bounded by WooCommerce's log rotation).
		Helper::log(
			array(
				'Payload' => $payload,
				'IP'      => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			),
			'Webhook',
			'info',
			'webhook'
		);

		// Collapse duplicate deliveries of the exact same payload.
		$key = 'lemonway_webhook_' . md5( (string) wp_json_encode( $payload ) );

		if ( get_transient( $key ) ) {
			return new WP_REST_Response(
				array(
					'success'   => true,
					'duplicate' => true,
				),
				200
			);
		}

		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );

		// Acknowledge fast; process out of band.
		wp_schedule_single_event( time() + 1, 'lemonway_process_webhook', array( $payload ) );

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * Process a queued webhook payload.
	 *
	 * @param array $payload Decoded webhook payload.
	 */
	public function process( $payload ) {
		if ( ! is_array( $payload ) ) {
			return;
		}

		$category = isset( $payload['NotifCategory'] )
			? sanitize_text_field( (string) $payload['NotifCategory'] )
			: '';

		if ( in_array( $category, self::ONBOARDING_CATEGORIES, true ) ) {
			$this->refreshVendorOnboarding( $payload );

			return;
		}

		if ( in_array( $category, self::PAYMENT_CATEGORIES, true ) ) {
			$this->refreshPayment( $payload );

			return;
		}

		Helper::log(
			array(
				'Message'  => 'Ignoring unknown webhook category.',
				'Category' => $category,
			),
			'Webhook',
			'info',
			'webhook'
		);
	}

	/**
	 * Refresh a vendor's onboarding status from the API.
	 *
	 * @param array $payload Webhook payload.
	 */
	private function refreshVendorOnboarding( $payload ) {
		$category = isset( $payload['NotifCategory'] )
			? sanitize_text_field( (string) $payload['NotifCategory'] )
			: '';

		$account_id = $this->firstValue( $payload, array( 'AccountID', 'AccountId', 'accountID' ) );
		$vendor_ids = '' !== $account_id ? $this->findVendorsByAccountId( $account_id ) : array();

		// Wallet notifications (8/13) may identify the wallet instead of the
		// legal account, so fall back to a wallet ID lookup.
		if ( empty( $vendor_ids ) ) {
			$wallet_candidates = array( 'WalletID', 'WalletId', 'AccountID', 'AccountId', 'IntId', 'ExtId' );

			foreach ( $wallet_candidates as $key ) {
				if ( ! isset( $payload[ $key ] ) || ! is_scalar( $payload[ $key ] ) ) {
					continue;
				}

				$vendor_ids = $this->findVendorsByWalletId( sanitize_text_field( (string) $payload[ $key ] ) );

				if ( ! empty( $vendor_ids ) ) {
					break;
				}
			}
		}

		if ( empty( $vendor_ids ) ) {
			Helper::log(
				array(
					'Message'    => 'No vendor found for webhook account.',
					'Category'   => $category,
					'Account ID' => $account_id,
				),
				'Webhook',
				'info',
				'webhook'
			);

			return;
		}

		$account = new Account();

		foreach ( $vendor_ids as $vendor_id ) {
			// Resolve the legal account ID (payload value or stored meta).
			$legal_account_id = Helper::getMerchantAccountId( $vendor_id );

			if ( '' === (string) $legal_account_id ) {
				$legal_account_id = Helper::getMerchantAccountId( $vendor_id, ! Helper::isTestMode() );
			}

			if ( '' === (string) $legal_account_id ) {
				$legal_account_id = $account_id;
			}

			$wallet_id = Helper::getMerchantId( $vendor_id );

			// Force a fresh read so the cached status and vendor UI update.
			$status = $account->getOnboardingStatus( $legal_account_id, $wallet_id, true );

			// Persist a newly created wallet ID immediately; the account
			// status sync only stores it once the account is ACCEPTED.
			if ( ! empty( $status['wallet_id'] ) && empty( $wallet_id ) ) {
				Helper::updateMerchantId( $vendor_id, $status['wallet_id'] );

				Helper::log(
					array(
						'Message'   => 'Persisted Lemonway wallet ID discovered via webhook refresh.',
						'Vendor ID' => $vendor_id,
						'Wallet ID' => $status['wallet_id'],
					),
					'Webhook',
					'info',
					'webhook'
				);
			}

			if ( in_array( $category, self::WALLET_CATEGORIES, true ) ) {
				Helper::log(
					array(
						'Message'          => 'Wallet status refreshed from Lemonway API.',
						'Category'         => $category,
						'Payload Status'   => isset( $payload['Status'] ) && is_scalar( $payload['Status'] )
							? sanitize_text_field( (string) $payload['Status'] )
							: '',
						'Vendor ID'        => $vendor_id,
						'Wallet ID'        => $status['wallet_id'] ?? '',
						'Wallet Status'    => $status['wallet_status'] ?? '',
						'Onboarding State' => $status['state'] ?? '',
					),
					'Webhook',
					'info',
					'webhook'
				);
			}

			$this->syncVendorOnboardingState( $vendor_id, $status, $category );

			/**
			 * Persist a newly created wallet ID when the account was accepted.
			 *
			 * Fires the existing account status sync, which is a no-op when the
			 * wallet ID is already stored.
			 *
			 * @since 1.0.0
			 */
			do_action( 'lemonway_account_status_checking', $vendor_id );
		}
	}

	/**
	 * Persist the refreshed onboarding status for a vendor.
	 *
	 * @param int    $vendor_id Vendor ID.
	 * @param array  $status    Normalized status from Account::getOnboardingStatus().
	 * @param string $category Webhook category.
	 */
	private function syncVendorOnboardingState( $vendor_id, $status, $category = '' ) {
		if ( ! is_array( $status ) || empty( $status['state'] ) ) {
			return;
		}

		$mode           = Helper::getPaymentMode();
		$state_key      = 'lemonway_onboarding_last_state_' . $mode;
		$history_key    = 'lemonway_onboarding_history_' . $mode;
		$previous_state = (string) get_user_meta( $vendor_id, $state_key, true );

		// Never disconnect a vendor because of a transient API error.
		if ( 'error' !== $status['state'] ) {
			$settings = get_user_meta( $vendor_id, 'dokan_profile_settings', true );

			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			if ( ! isset( $settings['payment']['lemonway'][ $mode ] ) || ! is_array( $settings['payment']['lemonway'][ $mode ] ) ) {
				$settings['payment']['lemonway'][ $mode ] = array();
			}

			$settings['payment']['lemonway'][ $mode ]['connected'] = ! empty( $status['can_accept_payments'] );
			update_user_meta( $vendor_id, 'dokan_profile_settings', $settings );
		}

		$history = get_user_meta( $vendor_id, $history_key, true );

		if ( ! is_array( $history ) ) {
			$history = array();
		}

		$history[] = array(
			'state'          => $status['state'],
			'account_status' => $status['account_status'] ?? '',
			'profile_status' => $status['profile_status'] ?? '',
			'wallet_status'  => $status['wallet_status'] ?? '',
			'category'       => $category,
			'time'           => time(),
			'source'         => 'webhook',
		);

		update_user_meta( $vendor_id, $history_key, array_slice( $history, -20 ) );
		update_user_meta( $vendor_id, $state_key, $status['state'] );

		if ( $previous_state !== $status['state'] ) {
			$this->notifyVendor( $vendor_id, $status );
		}
	}

	/**
	 * Email the vendor when their onboarding state needs attention.
	 *
	 * @param int   $vendor_id Vendor ID.
	 * @param array $status    Normalized onboarding status.
	 */
	private function notifyVendor( $vendor_id, $status ) {
		$notify_states = array( 'action_required', 'rejected', 'blocked', 'approved' );

		if ( empty( $status['state'] ) || ! in_array( $status['state'], $notify_states, true ) ) {
			return;
		}

		$user = get_userdata( $vendor_id );

		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$settings_url = function_exists( 'dokan_get_navigation_url' )
			? dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' )
			: home_url();

		$subject = sprintf(
			/* translators: %s: site name. */
			__( '[%s] Lemonway onboarding update', 'lemonway' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);

		$message = sprintf(
			"%1\$s\n\n%2\$s\n\n%3\$s",
			$status['label'] ?? '',
			$status['description'] ?? '',
			$settings_url
		);

		wp_mail( $user->user_email, $subject, $message );
	}

	/**
	 * Refresh an order's payment state from the API.
	 *
	 * @param array $payload Webhook payload.
	 */
	private function refreshPayment( $payload ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		$candidates = $this->transactionCandidates( $payload );
		$order_ids  = array();

		foreach ( $candidates as $transaction_id ) {
			foreach ( $this->findOrdersByTransactionId( $transaction_id ) as $order_id ) {
				$order_ids[ (int) $order_id ] = (int) $order_id;
			}
		}

		if ( empty( $order_ids ) ) {
			$order_id = $this->findOrderFromReference( $payload );

			if ( $order_id ) {
				$order_ids[ $order_id ] = $order_id;
			}
		}

		if ( empty( $order_ids ) ) {
			Helper::log(
				array(
					'Message'    => 'No order found for payment webhook.',
					'Category'   => isset( $payload['NotifCategory'] ) ? sanitize_text_field( (string) $payload['NotifCategory'] ) : '',
					'Candidates' => $candidates,
				),
				'Webhook',
				'info',
				'webhook'
			);

			return;
		}

		foreach ( $order_ids as $order_id ) {
			/**
			 * Reuse the existing pipelines: verify the transaction, then settle.
			 *
			 * Both hooks are idempotent: the status check re-reads the
			 * transaction and settlement skips already-completed orders.
			 *
			 * @since 1.0.0
			 */
			do_action( 'lemonway_payment_status_checking', $order_id );
			do_action( 'lemonway_payment_p2p_transaction', $order_id );
		}
	}

	/**
	 * Find vendors linked to a Lemonway account ID (test and live modes).
	 *
	 * @param string $account_id Lemonway legal account ID.
	 *
	 * @return array Vendor/user IDs.
	 */
	private function findVendorsByAccountId( $account_id ) {
		$vendor_ids = array();

		foreach ( array( true, false ) as $test_mode ) {
			$users = get_users(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_key'   => Helper::getMerchantAccountIdKey( $test_mode ),
					'meta_value' => $account_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'number'     => 20,
					'fields'     => 'ID',
				)
			);

			foreach ( $users as $user_id ) {
				$vendor_ids[ (int) $user_id ] = (int) $user_id;
			}
		}

		return array_values( $vendor_ids );
	}

	/**
	 * Find vendors linked to a Lemonway wallet ID (test and live modes).
	 *
	 * Used by wallet notifications (categories 8/13), which may carry the
	 * wallet ID rather than the legal account ID.
	 *
	 * @param string $wallet_id Lemonway wallet ID.
	 *
	 * @return array Vendor/user IDs.
	 */
	private function findVendorsByWalletId( $wallet_id ) {
		$vendor_ids = array();

		if ( '' === (string) $wallet_id ) {
			return $vendor_ids;
		}

		foreach ( array( true, false ) as $test_mode ) {
			$users = get_users(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_key'   => Helper::getMerchantKey( $test_mode ),
					'meta_value' => $wallet_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'number'     => 20,
					'fields'     => 'ID',
				)
			);

			foreach ( $users as $user_id ) {
				$vendor_ids[ (int) $user_id ] = (int) $user_id;
			}
		}

		return array_values( $vendor_ids );
	}

	/**
	 * Find orders linked to a Lemonway transaction ID (test and live modes).
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 *
	 * @return array Order IDs.
	 */
	private function findOrdersByTransactionId( $transaction_id ) {
		if ( '' === $transaction_id || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$meta_query = array( 'relation' => 'OR' );

		foreach ( array( true, false ) as $test_mode ) {
			$meta_query[] = array(
				'key'     => Helper::getOrderTransactionIdKey( $test_mode ),
				'value'   => $transaction_id,
				'compare' => '=',
			);
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 5,
				'return'     => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => $meta_query,
			)
		);

		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Try to resolve an order from a payment reference / external ID.
	 *
	 * Payment references are set to the order ID or "orderId-timestamp".
	 *
	 * @param array $payload Webhook payload.
	 *
	 * @return int Order ID, or 0 when not found.
	 */
	private function findOrderFromReference( $payload ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}

		foreach ( array( 'Reference', 'reference', 'ExtId' ) as $key ) {
			if ( empty( $payload[ $key ] ) || ! is_scalar( $payload[ $key ] ) ) {
				continue;
			}

			$reference = (string) $payload[ $key ];

			if ( preg_match( '/^(\d+)(?:-|$)/', $reference, $matches ) ) {
				$order = wc_get_order( (int) $matches[1] );

				if ( $order ) {
					return (int) $order->get_id();
				}
			}
		}

		return 0;
	}

	/**
	 * Collect possible transaction IDs from a webhook payload.
	 *
	 * @param array $payload Webhook payload.
	 *
	 * @return array Candidate IDs.
	 */
	private function transactionCandidates( $payload ) {
		$keys = array( 'TransactionId', 'TransactionID', 'Transaction', 'IntId', 'Id', 'PaymentId', 'ExtId' );
		$out  = array();

		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$value = sanitize_text_field( (string) $payload[ $key ] );

				if ( '' !== $value ) {
					$out[] = $value;
				}
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Return the first non-empty scalar value for a list of keys.
	 *
	 * @param array $payload Webhook payload.
	 * @param array $keys    Candidate keys.
	 *
	 * @return string
	 */
	private function firstValue( $payload, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$value = sanitize_text_field( (string) $payload[ $key ] );

				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		return '';
	}

	/**
	 * Simple per-IP rate limit to protect the public endpoint.
	 *
	 * Allows 120 requests per 5 minutes per IP, which is far above Lemonway's
	 * normal delivery volume but stops trivial flooding.
	 *
	 * @return bool True when the caller has exceeded the limit.
	 */
	private function isRateLimited() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';

		$key   = 'lemonway_webhook_rate_' . md5( $ip );
		$count = (int) get_transient( $key );

		if ( $count >= 120 ) {
			return true;
		}

		set_transient( $key, $count + 1, 5 * MINUTE_IN_SECONDS );

		return false;
	}

	/**
	 * Check the webhook token against the configured secret.
	 *
	 * Accepts the x-lemonway-token header, a ?token= query arg, or a bearer token.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $secret  Configured secret.
	 *
	 * @return bool
	 */
	private function isAuthorized( WP_REST_Request $request, $secret ) {
		$provided = (string) $request->get_header( 'x-lemonway-token' );

		if ( '' === $provided ) {
			$provided = (string) $request->get_param( 'token' );
		}

		if ( '' === $provided ) {
			$authorization = (string) $request->get_header( 'authorization' );

			if ( 0 === stripos( $authorization, 'bearer ' ) ) {
				$provided = trim( substr( $authorization, 7 ) );
			}
		}

		return '' !== $provided && hash_equals( (string) $secret, $provided );
	}
}
