<?php
/**
 * Lemonway webhook receiver.
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Webhook
 *
 * Receives Lemonway webhook notifications, acknowledges them quickly and then
 * re-fetches the authoritative state from the Lemonway API. Webhook payloads
 * are only used as a trigger; they never change an order directly.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Webhook {

	/**
	 * Notification categories handled by the payment/order pipeline.
	 *
	 * @var array
	 */
	private const PAYMENT_CATEGORIES = array( '10', '11', '12', '14', '15', '17', '19', '20', '21', '22', '37', '42', '45', '47' );

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'lemonway_process_webhook', array( $this, 'process' ), 10, 2 );
	}

	/**
	 * Register the public REST endpoints used by Lemonway for each mode.
	 *
	 * @since 1.0.0
	 */
	public function register_routes() {
		register_rest_route(
			'lemonway/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'lemonway/v1',
			'/webhook/sandbox',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'receive_sandbox' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Receive a live webhook, validate it and queue the real work.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 *
	 * @return WP_REST_Response
	 *
	 * @since 1.0.0
	 */
	public function receive( WP_REST_Request $request ) {
		return $this->receive_for_mode( $request, Helper::MODE_LIVE );
	}

	/**
	 * Receive a sandbox webhook, validate it and queue the real work.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 *
	 * @return WP_REST_Response
	 *
	 * @since 1.0.0
	 */
	public function receive_sandbox( WP_REST_Request $request ) {
		return $this->receive_for_mode( $request, Helper::MODE_SANDBOX );
	}

	/**
	 * Receive a webhook for a specific mode, validate it and queue the real work.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $mode    Payment mode for the endpoint.
	 *
	 * @return WP_REST_Response
	 *
	 * @since 1.0.0
	 */
	private function receive_for_mode( WP_REST_Request $request, $mode ) {
		$secret = Helper::ensure_webhook_secret( $mode );

		if ( '' === $secret ) {
			Helper::log(
				array(
					'Message' => 'Webhook secret is not configured; request rejected.',
					'Mode'    => $mode,
				),
				'Webhook',
				'warning',
				'webhook'
			);

			return new WP_REST_Response( array( 'success' => false ), 503 );
		}

		if ( ! $this->is_authorized( $request, $secret ) ) {
			Helper::log(
				array(
					'Message' => 'Rejected webhook with an invalid token.',
					'Mode'    => $mode,
				),
				'Webhook',
				'warning',
				'webhook'
			);

			return new WP_REST_Response( array( 'success' => false ), 401 );
		}

		if ( $this->is_rate_limited() ) {
			Helper::log(
				array(
					'Message' => 'Webhook rejected: rate limit exceeded.',
					'Mode'    => $mode,
				),
				'Webhook',
				'warning',
				'webhook'
			);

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
			Helper::log(
				array(
					'Message' => 'Webhook rejected: empty or invalid payload.',
					'Mode'    => $mode,
				),
				'Webhook',
				'warning',
				'webhook'
			);

			return new WP_REST_Response( array( 'success' => false ), 400 );
		}

		Helper::log(
			array(
				'Payload' => $payload,
				'IP'      => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'Mode'    => $mode,
			),
			'Webhook',
			'info',
			'webhook'
		);

		$key = 'lemonway_webhook_' . md5( $mode . '|' . (string) wp_json_encode( $payload ) );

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

		wp_schedule_single_event( time() + 1, 'lemonway_process_webhook', array( $payload, $mode ) );

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * Process a queued webhook payload.
	 *
	 * @param array  $payload Decoded webhook payload.
	 * @param string $mode    Payment mode for the webhook.
	 *
	 * @since 1.0.0
	 */
	public function process( $payload, $mode = Helper::MODE_LIVE ) {
		if ( ! is_array( $payload ) ) {
			return;
		}

		$mode     = Helper::normalize_mode( $mode );
		$category = isset( $payload['NotifCategory'] )
			? sanitize_text_field( (string) $payload['NotifCategory'] )
			: '';

		if ( in_array( $category, self::PAYMENT_CATEGORIES, true ) ) {
			$this->refresh_payment( $payload, $mode );

			return;
		}

		Helper::log(
			array(
				'Message'  => 'Ignoring unknown webhook category.',
				'Category' => $category,
				'Mode'     => $mode,
			),
			'Webhook',
			'info',
			'webhook'
		);
	}

	/**
	 * Refresh an order's payment state from the API.
	 *
	 * @param array  $payload Webhook payload.
	 * @param string $mode    Payment mode for the webhook.
	 *
	 * @since 1.0.0
	 */
	private function refresh_payment( $payload, $mode ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		$candidates = $this->transaction_candidates( $payload );
		$order_ids  = array();

		foreach ( $candidates as $transaction_id ) {
			foreach ( $this->find_orders_by_transaction_id( $transaction_id, $mode ) as $order_id ) {
				$order_ids[ (int) $order_id ] = (int) $order_id;
			}
		}

		if ( empty( $order_ids ) ) {
			$order_id = $this->find_order_from_reference( $payload, $mode );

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
					'Mode'       => $mode,
				),
				'Webhook',
				'info',
				'webhook'
			);

			return;
		}

		foreach ( $order_ids as $order_id ) {
			do_action( 'lemonway_payment_status_checking', $order_id );
		}
	}

	/**
	 * Find orders linked to a Lemonway transaction ID for a mode.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 * @param string $mode           Payment mode.
	 *
	 * @return array Order IDs.
	 *
	 * @since 1.0.0
	 */
	private function find_orders_by_transaction_id( $transaction_id, $mode ) {
		if ( '' === $transaction_id || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$meta_query = array(
			array(
				'key'     => Helper::get_order_transaction_id_key( $mode ),
				'value'   => $transaction_id,
				'compare' => '=',
			),
		);

		$orders = wc_get_orders(
			array(
				'limit'      => 5,
				'return'     => 'ids',
				'meta_query' => $meta_query,
			)
		);

		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Try to resolve an order from a payment reference / external ID for a mode.
	 *
	 * @param array  $payload Webhook payload.
	 * @param string $mode    Payment mode.
	 *
	 * @return int Order ID, or 0 when not found.
	 *
	 * @since 1.0.0
	 */
	private function find_order_from_reference( $payload, $mode ) {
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

				if ( $order && Helper::get_order_payment_mode( $order ) === $mode ) {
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
	 *
	 * @since 1.0.0
	 */
	private function transaction_candidates( $payload ) {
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
	 * Simple per-IP rate limit to protect the public endpoint.
	 *
	 * @return bool True when the caller has exceeded the limit.
	 *
	 * @since 1.0.0
	 */
	private function is_rate_limited() {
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
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $secret  Configured secret.
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	private function is_authorized( WP_REST_Request $request, $secret ) {
		$provided = $request->get_header( 'x-lemonway-token' );
		$provided = is_string( $provided ) ? trim( $provided ) : '';

		if ( '' === $provided ) {
			$token_param = $request->get_param( 'token' );
			$provided    = is_string( $token_param ) ? trim( $token_param ) : '';
		}

		if ( '' === $provided ) {
			$authorization = $request->get_header( 'authorization' );
			$authorization = is_string( $authorization ) ? $authorization : '';

			if ( 0 === stripos( $authorization, 'bearer ' ) ) {
				$provided = trim( substr( $authorization, 7 ) );
			}
		}

		return '' !== $provided && hash_equals( (string) $secret, $provided );
	}
}
