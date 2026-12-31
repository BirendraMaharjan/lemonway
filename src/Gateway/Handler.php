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
	 * Register Lemonway handler hooks.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function init() {

		add_action( 'woocommerce_pay_order_after_submit', array( $this, 'display_checkout_buttons' ), 20 );
		add_action( 'woocommerce_review_order_after_submit', array( $this, 'display_checkout_buttons' ) );

		add_action( 'wp_ajax_lemonway_create_order', array( $this, 'create_order' ) );
		add_action( 'wp_ajax_nopriv_lemonway_create_order', array( $this, 'create_order' ) );
		add_action( 'wp_ajax_lemonway_capture_payment', array( $this, 'capture_payment' ) );
		add_action( 'wp_ajax_nopriv_lemonway_capture_payment', array( $this, 'capture_payment' ) );
		add_action( 'wp_ajax_get_order_payment_request_data', array( $this, 'get_order_payment_request_data' ) );
		add_action( 'wp_ajax_nopriv_get_order_payment_request_data', array( $this, 'get_order_payment_request_data' ) );
		add_action( 'wp_ajax_lemonway_applepay_process', array( $this, 'handle_lemonway_applepay' ) );
		add_action( 'wp_ajax_nopriv_lemonway_applepay_process', array( $this, 'handle_lemonway_applepay' ) );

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

	/**
	 * Display the pending payment status on the order received page.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function add_pending_status( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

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

	/**
	 * Append a pending payment notice to the order received text.
	 *
	 * @param string   $thankyou_text Order received text.
	 * @param WC_Order $order         Order object.
	 *
	 * @return string Modified order received text.
	 *
	 * @since 1.0.0
	 */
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

		if ( $payment_psp_message ) {
			$payment        = new Payment( Helper::get_order_payment_mode( $order ) );
			$thankyou_text .= '<br>' . esc_html__( 'Reason:', 'lemonway' ) . ' ' . esc_html( $payment->error_message( $payment_psp_message ) );
		}

		return $thankyou_text;
	}

	/**
	 * Display a pending payment note in order emails.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return string|int|false Note output, or an empty string when not applicable.
	 *
	 * @since 1.0.0
	 */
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
		if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_checkout_nonce' ) ) {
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

		$lemonway_payment          = isset( $_GET['lemonway-payment'] ) && is_string( $_GET['lemonway-payment'] ) ? sanitize_text_field( wp_unslash( $_GET['lemonway-payment'] ) ) : '';
		$payment_status            = isset( $_GET['payment'] ) && is_string( $_GET['payment'] ) ? sanitize_text_field( wp_unslash( $_GET['payment'] ) ) : '';
		$payment_response_wk_token = isset( $_GET['response_wkToken'] ) && is_scalar( $_GET['response_wkToken'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['response_wkToken'] ) ) : 0;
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
		if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_capture_nonce' ) ) {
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

		if ( '' === (string) $lemonway_transaction_id ) {
			return array(
				'type'    => 'lemonway_payment_missing_transaction',
				'status'  => 'failed',
				'message' => esc_html__( 'Lemonway transaction id not found.', 'lemonway' ),
				'data'    => null,
			);
		}

		$lemonway_payment_type = $order->get_meta( 'lemonway_payment_type', true );
		$payment_mode          = Helper::get_order_payment_mode( $order );
		$payment               = new Payment( $payment_mode );
		$transaction_api       = new Transaction( $payment_mode );

		$status  = Helper::STATUS_CANCELLED;
		$message = esc_html__( 'Payment has been unsuccessful!', 'lemonway' );

		if ( 'paypal' === $lemonway_payment_type ) :
			$processor = $payment->paypal_resume( $lemonway_transaction_id );
			if ( is_wp_error( $processor ) ) {

				$message = $payment->error_message( $processor->get_error_message() );

				$log_message = array(
					'Order ID'              => $order->get_id(),
					'Status'                => $status,
					'Transaction ID'        => $lemonway_transaction_id,
					'Lemonway Payment Type' => $lemonway_payment_type,
					'Message'               => $message,
					'API Response'          => $processor,
				);
				$this->log( $log_message, 'Payment Transaction Paypal Resume', 'warning' );

				return array(
					'type'    => 'lemonwy_payment_paypal_resume',
					'status'  => 'failed',
					'message' => esc_html__( 'Payment has been failed.', 'lemonway' ),
					'data'    => $processor,
				);
			}
		endif;

		$transaction_details = $transaction_api->retrieve( $lemonway_transaction_id );

		if ( is_wp_error( $transaction_details ) ) {
			$message = $payment->error_message( $transaction_details->get_error_message() );

			$log_message = array(
				'Order ID'              => $order->get_id(),
				'Status'                => $status,
				'Transaction ID'        => $lemonway_transaction_id,
				'Lemonway Payment Type' => $lemonway_payment_type,
				'Message'               => $message,
				'API Response'          => $transaction_details,
			);
			$this->log( $log_message, 'Payment Transaction Retrieve', 'warning' );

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
				'Payment Transaction Retrieve',
				'warning'
			);

			return array(
				'type'    => 'lemonwy_payment_transaction_retrieve',
				'status'  => 'failed',
				'message' => esc_html__( 'Payment has been failed.', 'lemonway' ),
				'data'    => $transaction_details,
			);
		}

		$expected_amount    = Helper::to_cents( $order->get_total() );
		$paid_amount        = (int) $transaction['creditAmount'];
		$transaction_amount = $paid_amount === $expected_amount;
		$transaction_status = (int) $transaction['status'];
		$transaction_id     = (string) $transaction['id'];
		$psp_message        = '';

		if ( isset( $transaction['PSP']['message'] ) && is_scalar( $transaction['PSP']['message'] ) ) {
			$psp_message = stripslashes( (string) $transaction['PSP']['message'] );
		}

		$status_info = Helper::get_transaction_status( $transaction_status );
		$status      = $status_info['status'];
		$message     = $psp_message
			? esc_html( $payment->error_message( $psp_message ) )
			: esc_html( $status_info['message'] );

		$order_is_paid           = $order->is_paid() || $order->has_status( array( 'processing', 'completed' ) );
		$previous_payment_status = (string) $order->get_meta( 'lemonway_transaction_payment_status', true );

		if ( ! $transaction_amount ) {
			$status  = Helper::STATUS_FAILED;
			$message = esc_html__( 'Payment amount does not match the order total.', 'lemonway' );
		}

		if ( $transaction_amount && Helper::STATUS_COMPLETED === $status ) {
			if ( ! $order_is_paid ) {
				$order->payment_complete( $transaction_id );
			}
			do_action( 'lemonway_payment_completed', $order, $transaction_id );
		} elseif ( $order_is_paid ) {
			// Never downgrade an order that is already paid from a stale status refresh.
			$status  = Helper::STATUS_COMPLETED;
			$message = esc_html__( 'Payment has been successful!', 'lemonway' );
		} elseif ( ! $transaction_amount ) {
			$order->update_status( 'failed' );
		} elseif ( ! empty( $status_info['order_status'] ) ) {
			$order->update_status( $status_info['order_status'] );
		}

		if ( ! $order->get_meta( 'lemonway_payment_mode', true ) ) {
			$order->update_meta_data( 'lemonway_payment_mode', $payment_mode );
		}

		$order->update_meta_data( 'lemonway_transaction_payment_status', $status );
		$order->update_meta_data( 'lemonway_transaction_payment_psp_message', $message );
		$order->update_meta_data( 'lemonway_transaction_lemonway_payment_status', trim( $order->get_meta( 'lemonway_transaction_lemonway_payment_status', true ) . ', ' . sanitize_text_field( (string) $transaction_status ), ', ' ) );
		$order->save();

		if ( $previous_payment_status !== $status && ! ( '' === $previous_payment_status && Helper::STATUS_PENDING === $status ) ) {
			$this->add_payment_status_note( $order, $transaction_id, $payment_mode, $transaction_status, $status, $message );
		}

		do_action( 'lemonway_payment_status_updated', $order, $status, $transaction_id );

		$log_message = array(
			'Order ID'              => $order->get_id(),
			'Status'                => $status,
			'Transaction ID'        => $transaction_id,
			'Transaction Status'    => $transaction_status,
			'Transaction Amount'    => $transaction_amount,
			'Payment Mode'          => $payment_mode,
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
	 * Add a Lemonway payment status note with transaction ID and dashboard link.
	 *
	 * @param WC_Order $order              Order object.
	 * @param string   $transaction_id     Lemonway transaction ID.
	 * @param string   $mode               Lemonway mode.
	 * @param int      $transaction_status Lemonway transaction status code.
	 * @param string   $status             Normalized payment status.
	 * @param string   $message            Payment status message.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	protected function add_payment_status_note( $order, $transaction_id, $mode, $transaction_status, $status, $message ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$labels = array(
			Helper::STATUS_COMPLETED => __( 'Successful', 'lemonway' ),
			Helper::STATUS_PENDING   => __( 'Pending', 'lemonway' ),
			Helper::STATUS_FAILED    => __( 'Failed', 'lemonway' ),
			Helper::STATUS_CANCELLED => __( 'Cancelled', 'lemonway' ),
		);

		$status_label = isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( (string) $status );
		$mode_label   = Helper::MODE_SANDBOX === Helper::normalize_mode( $mode ) ? __( 'Sandbox', 'lemonway' ) : __( 'Live', 'lemonway' );
		$link         = Helper::get_transaction_link( $transaction_id, $mode, $order );

		$note = sprintf(
			/* translators: 1: payment status label, 2: status code, 3: mode label, 4: transaction ID link, 5: status message */
			__( 'Lemonway payment status: %1$s (%2$d, %3$s). Transaction ID: %4$s. %5$s', 'lemonway' ),
			esc_html( (string) $status_label ),
			(int) $transaction_status,
			esc_html( $mode_label ),
			$link,
			$message
		);

		$order->add_order_note( $note, false );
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
	private function do_validation( $require_transaction = true ) {
		$order_id = isset( $_POST['order_id'] ) && is_scalar( $_POST['order_id'] ) ? absint( wp_unslash( (string) $_POST['order_id'] ) ) : 0;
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
			$transaction_id = Helper::get_order_transaction_id_key_value( $order );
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
			'card'             => __( 'Card', 'lemonway' ),
			'paypal'           => __( 'PayPal', 'lemonway' ),
			'paybybank'        => __( 'Pay By Bank', 'lemonway' ),
			'applepay'         => __( 'Apple Pay', 'lemonway' ),
			'applepay_session' => __( 'Apple Pay', 'lemonway' ),
		);

		return $payment_type && isset( $payment_types[ $payment_type ] ) ? $title . ' ' . $payment_types[ $payment_type ] : $title;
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
	private function log( $log_message, $category = 'Payment Handler', $level = 'debug' ) {
		Helper::log( $log_message, $category, $level, 'payment' );
	}

	/**
	 * Get the hosted fields SDK URL for the active payment mode.
	 *
	 * @return string Hosted fields SDK URL.
	 *
	 * @since 1.0.0
	 */
	public static function get_card_hosted_fields_sdk_url() {
		$config = Helper::get_mode_config();

		return esc_url_raw( trailingslashit( $config['webkit_url'] ) . 'hosted-fields/sdk/@lw/hosted-fields-sdk-2.0.0.iife.js' );
	}

	/**
	 * Get the PayPal SDK URL for the active payment mode.
	 *
	 * @return string PayPal SDK URL.
	 *
	 * @since 1.0.0
	 */
	public static function get_paypal_sdk_url() {
		$config      = Helper::get_mode_config();
		$args        = array(
			'client-id' => Helper::get_paypal_client_id(),
			'currency'  => get_woocommerce_currency(),
			'intent'    => 'capture',
		);
		$merchant_id = Helper::get_paypal_merchant_id();

		if ( '' !== $merchant_id ) {
			$args['merchant-id'] = $merchant_id;
		}

		$paypal_js_sdk_url = add_query_arg( $args, $config['paypal_sdk_url'] );

		return esc_url_raw( $paypal_js_sdk_url );
	}

	/**
	 * Get order payment request data for Apple Pay.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function get_order_payment_request_data() {
		if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_checkout_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'lemonway' ),
				),
				403
			);
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;

		if ( $order_id ) {
			$order     = wc_get_order( $order_id );
			$order_key = isset( $_POST['order_key'] ) && is_string( $_POST['order_key'] )
				? sanitize_text_field( wp_unslash( $_POST['order_key'] ) )
				: '';

			if (
				! $order instanceof WC_Order ||
				! Helper::verify_order_access( $order, $order_key ) ||
				( '' !== $order->get_payment_method() && Helper::get_gateway_id() !== $order->get_payment_method() )
			) {
				wp_send_json_error(
					array(
						'message' => __( 'You are not allowed to access this order.', 'lemonway' ),
					),
					403
				);
			}

			$amount = wc_format_decimal( $order->get_total(), 2 );
		} else {
			if ( ! WC()->cart ) {
				wp_send_json_error(
					array(
						'message' => __( 'Cart not available.', 'lemonway' ),
					)
				);
			}

			$amount = wc_format_decimal( WC()->cart->get_total( 'edit' ), 2 );
		}

		$payment_request = array(
			'countryCode'          => WC()->countries->get_base_country(),
			'currencyCode'         => get_woocommerce_currency(),
			'supportedNetworks'    => array(
				'visa',
				'masterCard',
			),
			'merchantCapabilities' => array(
				'supports3DS',
			),
			'total'                => array(
				'label'  => get_bloginfo( 'name' ),
				'amount' => $amount,
			),
		);

		wp_send_json_success( $payment_request );
	}

	/**
	 * Handle Lemonway Apple Pay processing.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
	public function handle_lemonway_applepay() {
		if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'lemonway_applepay_nonce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'lemonway' ),
				),
				403
			);
		}

		$post     = wp_unslash( $_POST );
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;

		if ( ! $order_id ) {
			wp_send_json_error(
				array(
					'message' => __( 'Order ID missing.', 'lemonway' ),
				)
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid order ID.', 'lemonway' ),
				)
			);
		}

		$order_key = isset( $post['order_key'] ) && is_string( $post['order_key'] )
			? sanitize_text_field( $post['order_key'] )
			: '';

		if (
			! Helper::verify_order_access( $order, $order_key ) ||
			( '' !== $order->get_payment_method() && Helper::get_gateway_id() !== $order->get_payment_method() ) ||
			$order->is_paid()
		) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to access this order.', 'lemonway' ),
				),
				403
			);
		}

		$payment_type = $order->get_meta( 'lemonway_payment_type' );
		$webkit_token = isset( $post['webkitToken'] ) && is_string( $post['webkitToken'] )
			? sanitize_text_field( $post['webkitToken'] )
			: '';

		if ( ! in_array( $payment_type, array( 'applepay', 'applepay_session' ), true ) || '' === $webkit_token ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid Apple Pay request.', 'lemonway' ),
				)
			);
		}

		$stored_payment = $order->get_meta( 'lemonway_payment_return_data' );
		if (
			is_array( $stored_payment ) &&
			! empty( $stored_payment['webkitToken'] ) &&
			! hash_equals( (string) $stored_payment['webkitToken'], $webkit_token )
		) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid Apple Pay token.', 'lemonway' ),
				),
				403
			);
		}

		$payer_first_name = $order->get_billing_first_name();
		$payer_last_name  = $order->get_billing_last_name();
		$payer_name       = trim( $payer_first_name . ' ' . $payer_last_name );

		$payment_data = isset( $post['rawPaymentResponsePaymentData'] ) && ( is_array( $post['rawPaymentResponsePaymentData'] ) || is_string( $post['rawPaymentResponsePaymentData'] ) )
			? $post['rawPaymentResponsePaymentData']
			: '';
		$new_data     = array(
			'webkitToken'         => $webkit_token,
			'merchantCheckoutUrl' => wc_get_checkout_url(),
			'payerName'           => $payer_name,
			'rawPaymentResponse'  => array(
				'details' => $payment_data,
			),
		);

		$payment = new Payment( Helper::get_order_payment_mode( $order ) );
		$result  = $payment->apple_pay_resume( $new_data );

		if ( is_wp_error( $result ) ) {
			$error_message = sanitize_text_field( $result->get_error_message() );
			wc_add_notice( $error_message, 'error' );

			wp_send_json_error(
				array(
					'redirect' => false,
					'message'  => $error_message,
					'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html( $error_message ) . '</li></ul>',
				)
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * Render the PayPal and Apple Pay checkout containers.
	 *
	 * @return void
	 *
	 * @since 1.0.0
	 */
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
