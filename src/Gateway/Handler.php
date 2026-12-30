<?php
/**
 * Lemonway Gateway Handler
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use Lemonway\Api\Payment;
use Lemonway\Api\Transaction;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Handler
 *
 * Provides Handler methods for interacting with Lemonway payment gateway.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Handler {

	/**
	 * The payment object for handling payment operations.
	 *
	 * @var Payment
	 */
	protected $payment;

	/**
	 * The transaction object for handling transaction operations.
	 *
	 * @var Transaction
	 */
	protected $transaction;

	public function __construct() {
		$this->payment     = new Payment();
		$this->transaction = new Transaction();
	}

	public function init() {

		add_action( 'woocommerce_pay_order_after_submit', array( $this, 'display_checkout_buttons' ), 20 );
		add_action( 'woocommerce_review_order_after_submit', array( $this, 'display_checkout_buttons' ) );

		add_action( 'wp_ajax_lemonway_create_order', array( $this, 'create_order' ) );
		add_action( 'wp_ajax_nopriv_lemonway_create_order', array( $this, 'create_order' ) );
		add_action( 'wp_ajax_lemonway_capture_payment', array( $this, 'capture_payment' ) );
		add_action( 'wp_ajax_nopriv_lemonway_capture_payment', array( $this, 'capture_payment' ) );

		add_action( 'template_redirect', array( $this, 'lemonway_payment_response' ) );

		add_filter( 'woocommerce_thankyou_order_received_text', array( $this, 'thankyou_page' ), 10, 2 );
		add_action( 'woocommerce_thankyou_lemonway-gateway', array( $this, 'add_pending_status' ), 10, 1 );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_pending_status_note' ), 10, 1 );

		add_filter(
			'woocommerce_order_get_payment_method_title',
			array(
				$this,
				'lemonway_payment_method_title',
			),
			10,
			2
		);
	}

	public function add_pending_status( $order_id ) {
		$order          = wc_get_order( $order_id );
		$payment_status = $order->get_meta( 'lemonway_transaction_payment_status' );

		if ( $payment_status !== 'pending' ) {
			return;
		}
		?>
		<style>
			.woocommerce-order-overview.woocommerce-thankyou-order-details.order_details {
				display: inline-block;

			}

			.woocommerce ul.order_details.lemonway-thankyou-order-payment-status li:last-of-type {
				border-left: 1px dashed #cfc8d8;
				padding-left: 2em;
			}
		</style>
		<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details lemonway-thankyou-order-payment-status">
			<li class="woocommerce-order-overview__payment-method method-status">
				<?php esc_html_e( 'Payment Status:', 'lemonway' ); ?>
				<strong><?php esc_html_e( 'Pending', 'lemonway' ); ?></strong>
			</li>
		</ul>
		<?php
	}

	public function thankyou_page( $thankyou_text, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $thankyou_text;
		}
		$payment_status      = $order->get_meta( 'lemonway_transaction_payment_status' );
		$payment_psp_message = $order->get_meta( 'lemonway_transaction_payment_psp_message' );

		if ( $payment_status !== 'pending' ) {
			return $thankyou_text;
		}
		$thankyou_text .= ' ';
		$thankyou_text .= esc_html__( 'Please be aware of that the payment is still in the status "pending".', 'lemonway' );
		$thankyou_text .= $payment_psp_message
			? '<br>' . esc_html__( 'Reason:', 'lemonway' ) . ' ' . esc_html( $this->payment->error_message( $payment_psp_message ) )
			: '';

		return $thankyou_text;
	}

	public function email_pending_status_note( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return '';
		}
		$payment_status = $order->get_meta( 'lemonway_transaction_payment_status' );
		if ( $payment_status !== 'pending' ) {
			return '';
		}

		return printf(
			'<p><strong>%s</strong> %s</p>',
			esc_html__( 'Payment status note: ', 'lemonway' ),
			esc_html__( 'Please be aware that the payment is still in the status "pending".', 'lemonway' )
		);
	}

	/**
	 * Create order via AJAX (called from checkout).
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function create_order() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_checkout_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'lemonway' ),
				)
			);
		}

		$order = $this->do_validation( false );

		if ( ! $order instanceof WC_Order ) {
			wp_send_json_error(
				array(
					'message' => __( 'Order not found.', 'lemonway' ),
				)
			);
		}

		if ( $order->is_paid() ) {
			wp_send_json_error(
				array(
					'message' => __( 'This order has already been paid.', 'lemonway' ),
				)
			);
		}

		$lemonway        = new \Lemonway\Gateway\Lemonway();
		$process_payment = $lemonway->process_payment( $order->get_id() );

		if ( isset( $process_payment['result'] ) && $process_payment['result'] === 'failure' ) {
			WC()->session->set( 'wc_notices', array() );
			wp_send_json_error(
				array(
					'data' => $process_payment,
				)
			);
		}

		wp_send_json_success(
			array(
				'data' => $process_payment,
			)
		);
	}

	/**
	 * Verify payment response from Lemonway return URL.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function lemonway_payment_response() {

		if ( ! is_checkout() || empty( $_SERVER['REQUEST_URI'] ) || ! isset( $_GET['key'] ) || ! is_string( $_GET['key'] ) ) {
			return;
		}

		global $wp;
		$order_key = sanitize_text_field( wp_unslash( $_GET['key'] ) );
		$order_id  = wc_get_order_id_by_order_key( $order_key );
		$order     = wc_get_order( $order_id );

		if (
			empty( $wp->query_vars['order-received'] ) ||
			! $order instanceof WC_Order ||
			$order_id === 0 ||
			! hash_equals( (string) $order->get_order_key(), $order_key ) ||
			$order->has_status( array( 'completed', 'processing' ) ) ||
			Helper::get_gateway_id() !== $order->get_payment_method() ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
			: '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'lemonway_payment_' . $order->get_id() ) ) {
			return;
		}

		if ( ! empty( $order->get_meta( 'lemonway_transaction_payment_status' ) ) ) {
			return;
		}

		$lemonway_payment          = isset( $_GET['lemonway-payment'] ) ? sanitize_text_field( wp_unslash( $_GET['lemonway-payment'] ) ) : '';
		$payment_status            = isset( $_GET['payment'] ) ? sanitize_text_field( wp_unslash( $_GET['payment'] ) ) : '';
		$payment_response_wk_token = isset( $_GET['response_wkToken'] ) ? sanitize_text_field( wp_unslash( $_GET['response_wkToken'] ) ) : 0;
		$message                   = esc_html__( 'Payment has been unsuccessful!', 'lemonway' );

		if (
			empty( $lemonway_payment ) ||
			empty( $payment_status ) ||
			intval( $payment_response_wk_token ) !== intval( $order_id )
		) {
			wc_add_notice( $message, 'error' );

			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		$result = $this->lemonway_payment_handle( $order );

		if (
			'1' === $lemonway_payment &&
			'success' === strtolower( $payment_status ) &&
			(
				$result['status'] === 'completed' ||
				$result['status'] === 'pending'
			)
		) {
			return;
		}

		wc_add_notice( $message . ' ' . $result['message'], 'error' );

		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/**
	 * Capture payment via AJAX.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function capture_payment() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_capture_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'lemonway' ),
				)
			);
		}

		try {
			$order = $this->do_validation();

			if ( ! $order instanceof WC_Order ) {
				wp_send_json_error(
					array(
						'message' => __( 'Order not found.', 'lemonway' ),
					)
				);
			}

			$result = $this->lemonway_payment_handle( $order );
		} catch ( \Exception $e ) {
			$result = array(
				'type'    => 'lemonway_capture_payment',
				'status'  => 'failed',
				'message' => $e->getMessage(),
			);
		}

		if ( isset( $result['status'] ) && $result['status'] === 'completed' ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result );
	}

	/**
	 * Handle Lemonway payment verification and update order status.
	 *
	 * @param WC_Order $order         Order object.
	 * @param string   $transaction_id Optional transaction ID.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	public function lemonway_payment_handle( $order, $transaction_id = null ) {
		if ( ! $order instanceof WC_Order ) {
			return array(
				'type'    => 'lemonway_payment_invalid_order',
				'status'  => 'failed',
				'message' => esc_html__( 'Invalid order.', 'lemonway' ),
				'data'    => null,
			);
		}

		if ( $transaction_id ) {
			$lemonway_transaction_id = $transaction_id;
		} else {
			$lemonway_transaction_id = Helper::get_order_transaction_id_key_value( $order );
		}

		$lemonway_payment_type = $order->get_meta( 'lemonway_payment_type', true );

		$status  = 'cancelled';
		$message = esc_html__( 'Payment has been unsuccessful!', 'lemonway' );

		if ( $lemonway_payment_type === 'paypal' ) :
			$processor = $this->payment->paypal_resume( $lemonway_transaction_id );
			if ( is_wp_error( $processor ) ) {

				$message = $this->payment->error_message( $processor->get_error_message() );

				$log_message = array(
					'Order ID'              => $order->get_id(),
					'Status'                => $status,
					'Transaction ID'        => $lemonway_transaction_id,
					'Lemonway Payment Type' => $lemonway_payment_type,
					'Message'               => $message,
					'API Response'          => $processor,
				);
				$this->log( $log_message, 'Payment Transaction Paypal Resume' );

				return array(
					'type'    => 'lemonwy_payment_paypal_resume',
					'status'  => 'failed',
					'message' => esc_html__( 'Payment has been failed.', 'lemonway' ),
					'data'    => $processor,
				);
			}
		endif;

		$transaction_details = $this->transaction->retrieve( $lemonway_transaction_id );

		if ( is_wp_error( $transaction_details ) ) {
			$message = $this->payment->error_message( $transaction_details->get_error_message() );

			$log_message = array(
				'Order ID'              => $order->get_id(),
				'Status'                => $status,
				'Transaction ID'        => $lemonway_transaction_id,
				'Lemonway Payment Type' => $lemonway_payment_type,
				'Message'               => $message,
				'API Response'          => $transaction_details,
			);
			$this->log( $log_message, 'Payment Transaction Retrieve' );

			return array(
				'type'    => 'lemonwy_payment_transaction_retrieve',
				'status'  => 'failed',
				'message' => esc_html__( 'Payment has been failed.', 'lemonway' ),
				'data'    => $transaction_details,
			);
		}

		Helper::order_log( $order, 'lemonway_payment_transactions_details', $transaction_details );

		$transaction = isset( $transaction_details['transactions']['value'][0] ) && is_array( $transaction_details['transactions']['value'][0] )
			? $transaction_details['transactions']['value'][0]
			: null;

		if ( null === $transaction || ! isset( $transaction['status'], $transaction['creditAmount'], $transaction['id'] ) ) {
			$this->log(
				array(
					'Order ID'       => $order->get_id(),
					'Status'         => $status,
					'Transaction ID' => $lemonway_transaction_id,
					'Message'        => 'Unexpected transaction response structure.',
					'API Response'   => $transaction_details,
				),
				'Payment Transaction Retrieve'
			);

			return array(
				'type'    => 'lemonwy_payment_transaction_retrieve',
				'status'  => 'failed',
				'message' => esc_html__( 'Payment has been failed.', 'lemonway' ),
				'data'    => $transaction_details,
			);
		}

		$transaction_amount = intval( $transaction['creditAmount'] ) === Helper::to_cents( $order->get_total() );
		$transaction_status = $transaction['status'];
		$transaction_id     = $transaction['id'];
		$psp_message        = stripslashes( $transaction['PSP']['message'] ?? '' );

		if ( $transaction_amount ) {
			switch ( $transaction_status ) {
				case 0:
					$status  = 'completed';
					$message = esc_html__( 'Payment has been successful!', 'lemonway' );
					$order->payment_complete();
					do_action( 'lemonway_payment_completed', $order, $transaction_id );
					break;
				case 3:
					$status  = 'failed';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Payment failed due to a Lemonway error.', 'lemonway' );
					$order->update_status( 'failed' );
					break;
				case 4:
					$status  = 'pending';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Your payment is pending. Please wait for confirmation.', 'lemonway' );
					$order->update_status( 'on-hold' );
					break;

				case 6:
					$status  = 'failed';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Payment has failed due to PSP error.', 'lemonway' );
					$order->update_status( 'failed' );
					break;

				case 7:
					$status  = 'cancelled';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Payment was cancelled by customer.', 'lemonway' );
					$order->update_status( 'cancelled' );
					break;
				case 16:
					$status  = 'pending';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Payment validation is pending. Please wait for confirmation.', 'lemonway' );
					$order->update_status( 'on-hold' );
					break;
				default:
					$status  = 'failed';
					$message = $psp_message
						? esc_html( $this->payment->error_message( $psp_message ) )
						: esc_html__( 'Payment failed due to unknown status.', 'lemonway' );
					$order->update_status( 'failed' );
					break;
			}
		}

		$order->update_meta_data( 'lemonway_transaction_payment_status', $status );
		$order->update_meta_data( 'lemonway_transaction_payment_psp_message', $message );
		$order->update_meta_data( 'lemonway_transaction_lemonway_payment_status', trim( $order->get_meta( 'lemonway_transaction_lemonway_payment_status', true ) . ', ' . sanitize_text_field( $transaction_status ), ', ' ) );
		$order->save();

		do_action( 'lemonway_payment_status_updated', $order, $status, $transaction_id );

		$log_message = array(
			'Order ID'              => $order->get_id(),
			'Status'                => $status,
			'Transaction ID'        => $transaction_id,
			'Transaction Status'    => $transaction_status,
			'Transaction Amount'    => $transaction_amount,
			'Lemonway Payment Type' => $lemonway_payment_type,
			'Message'               => $message,
			'API Response'          => $transaction_details,
		);
		$this->log( $log_message, 'Payment Transaction Retrieve' );

		return array(
			'type'    => 'lemonway_payment_verification',
			'status'  => $status,
			'message' => $message,
			'data'    => $transaction_details,
		);
	}

	/**
	 * Do the necessary validation for AJAX requests.
	 *
	 * @param bool $require_transaction Whether a Lemonway transaction ID is required.
	 *
	 * @return WC_Order|null
	 *
	 * @since 1.0.0
	 */
	public function do_validation( $require_transaction = true ) {
		$order_id = ( isset( $_POST['order_id'] ) ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error(
				array(
					'type'    => 'no_order_id',
					'status'  => 'failed',
					'message' => esc_html__( 'Order id not found.', 'lemonway' ),
				)
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_send_json_error(
				array(
					'type'    => 'no_order',
					'status'  => 'failed',
					'message' => esc_html__( 'Order not found.', 'lemonway' ),
				)
			);
		}

		$order_key = isset( $_POST['order_key'] ) && is_string( $_POST['order_key'] )
			? sanitize_text_field( wp_unslash( $_POST['order_key'] ) )
			: '';

		if ( ! Helper::verify_order_access( $order, $order_key ) ) {
			wp_send_json_error(
				array(
					'type'    => 'invalid_order_access',
					'status'  => 'failed',
					'message' => esc_html__( 'You are not allowed to access this order.', 'lemonway' ),
				),
				403
			);
		}

		if ( '' !== $order->get_payment_method() && Helper::get_gateway_id() !== $order->get_payment_method() ) {
			wp_send_json_error(
				array(
					'type'    => 'invalid_payment_method',
					'status'  => 'failed',
					'message' => esc_html__( 'Invalid payment method.', 'lemonway' ),
				),
				403
			);
		}

		if ( $require_transaction ) {
			$transaction_id = $order->get_meta( Helper::get_order_transaction_id_key() );
			if ( ! $transaction_id ) {
				wp_send_json_error(
					array(
						'type'    => 'no_lemonway_transaction_id',
						'status'  => 'failed',
						'message' => esc_html__( 'Lemonway transaction id not found.', 'lemonway' ),
					)
				);
			}
		}

		return $order;
	}

	/**
	 * Modify Lemonway payment method title.
	 *
	 * @param string   $title Payment method title.
	 * @param WC_Order $order Order object.
	 *
	 * @return string
	 *
	 * @since 1.0.0
	 */
	public function lemonway_payment_method_title( $title, $order ) {

		if ( ! $order instanceof WC_Order ) {
			return $title;
		}

		if ( 'lemonway-gateway' !== $order->get_payment_method() ) {
			return $title;
		}

		$payment_type  = $order->get_meta( 'lemonway_payment_type' );
		$payment_types = array(
			'card'      => __( 'Card', 'lemonway' ),
			'paypal'    => __( 'PayPal', 'lemonway' ),
			'paybybank' => __( 'Pay By Bank', 'lemonway' ),
			'applepay'  => __( 'Apple Pay', 'lemonway' ),
		);

		return $payment_type ? $title . ' ' . $payment_types[ $payment_type ] : $title;
	}

	/**
	 * Log messages for Lemonway integration.
	 *
	 * @param mixed  $log_message The message or data to log.
	 * @param string $category    Optional category label for the log entry.
	 * @param string $level       Log level.
	 *
	 * @since 1.0.0
	 */
	public function log( $log_message, $category = 'Payment Handler', $level = 'debug' ) {
		Helper::log( $log_message, $category, $level, 'payment-handler' );
	}

	public static function get_card_hosted_fields_sdk_url() {
		return esc_url_raw( Helper::is_test_mode() ? 'https://sandbox-webkit.lemonway.fr/hosted-fields/sdk/@lw/hosted-fields-sdk-2.0.0.iife.js' : 'https://webkit.lemonway.fr/hosted-fields/sdk/@lw/hosted-fields-sdk-2.0.0.iife.js' );
	}

	public static function get_paypal_sdk_url() {
		$client_id         = Helper::get_paypal_client_id();
		$merchant_id       = Helper::is_test_mode() ? 'LR8FJ9ETQ5YC6' : 'KCTDS29WU63AG';
		$paypal_js_sdk_url = Helper::is_test_mode() ? 'https://www.sandbox.paypal.com/sdk/js' : 'https://www.paypal.com/sdk/js';

		$paypal_js_sdk_url = add_query_arg(
			array(
				'client-id'   => $client_id,
				'merchant-id' => $merchant_id,
				'currency'    => get_woocommerce_currency(),
				'intent'      => 'capture',
			),
			$paypal_js_sdk_url
		);

		return esc_url_raw( $paypal_js_sdk_url );
	}

	public function display_checkout_buttons() {
		?>
		<div id="lemonway-paypal-button-container">
		</div>
		<div id="lemonway-applepay-button-container">
			<apple-pay-button id="lemonway-applepay-button" buttonstyle="black" type="order" locale="en-US">
			</apple-pay-button>
		</div>

		<?php
	}
}
