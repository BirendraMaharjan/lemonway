<?php
/**
 * Lemonway Gateway
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use Lemonway\Api\Payment;
use Lemonway\Api\Refund;
use Lemonway\Api\Transaction;
use Lemonway\Config\Plugin;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lemonway
 *
 * WooCommerce's payment gateway integration for Lemonway.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Lemonway extends WC_Payment_Gateway {

	/**
	 * Whether logging is enabled.
	 *
	 * @var bool
	 */
	public static $log_enabled = true;

	/**
	 * Logger instance.
	 *
	 * @var WC_Logger|false
	 */
	public static $log = false;

	/**
	 * Settings helper instance.
	 *
	 * @var Settings
	 */
	protected $setting_lemonway;

	/**
	 * Gateway method title (shown in the WooCommerce admin).
	 *
	 * @var string
	 */
	public $method_title = '';

	/**
	 * Gateway method description (shown in the WooCommerce admin).
	 *
	 * @var string
	 */
	public $method_description = '';

	/**
	 * Constructor for the payment gateway.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$plugin                 = Plugin::get_instance();
		$this->setting_lemonway = new Settings();

		$this->id                 = 'lemonway-gateway';
		$this->icon               = '';
		$this->has_fields         = true;
		$this->method_title       = __( 'Lemonway', 'lemonway' );
		$this->method_description = $plugin->description();

		$this->supports = array(
			'products',
			'refunds',
		);

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'wp_ajax_get_order_payment_request_data', array( $this, 'get_order_payment_request_data' ) );
		add_action( 'wp_ajax_nopriv_get_order_payment_request_data', array( $this, 'get_order_payment_request_data' ) );

		add_action( 'wp_ajax_lemonway_applepay_process', array( $this, 'handle_lemonway_applepay' ) );
		add_action( 'wp_ajax_nopriv_lemonway_applepay_process', array( $this, 'handle_lemonway_applepay' ) );

		$this->init();
	}

	/**
	 * Check if this gateway is available for use.
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	public function is_valid_for_use() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		return parent::is_valid_for_use();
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

		if ( ! WC()->cart ) {
			wp_send_json_error(
				array(
					'message' => __( 'Cart not available.', 'lemonway' ),
				)
			);
		}

		$cart = WC()->cart;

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
				'amount' => wc_format_decimal( $cart->get_total( 'edit' ), 2 ),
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
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			array(
				$this,
				'process_admin_options',
			)
		);
	}

	/**
	 * Initialize gateway settings form fields.
	 *
	 * @since 1.0.0
	 */
	public function init_form_fields() {
		$this->form_fields = $this->setting_lemonway->fields( $this->get_payments() );
	}

	/**
	 * Get available payment methods.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	private function get_payments() {
		$payment_options = Helper::get_payment_method_options();
		$ordered         = array();

		foreach ( Helper::get_ordered_payment_methods( true ) as $method ) {
			$ordered[ $method ] = $payment_options[ $method ];
		}

		return $ordered;
	}

	/**
	 * Logging method.
	 *
	 * @param string $message The log message.
	 *
	 * @since 1.0.0
	 */
	public static function log( $message ) {
		Helper::log( $message, 'Payment', 'debug', 'payment' );
	}

	/**
	 * Generate sortable payment-method checkboxes.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 *
	 * @return string
	 */
	public function generate_lemonway_sortable_checkboxes_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$defaults  = array(
			'title'             => '',
			'disabled'          => false,
			'class'             => '',
			'css'               => '',
			'type'              => 'lemonway_sortable_checkboxes',
			'desc_tip'          => false,
			'description'       => '',
			'custom_attributes' => array(),
			'options'           => array(),
			'default'           => array(),
		);

		$data  = wp_parse_args( $data, $defaults );
		$value = array_map( 'strval', (array) $this->get_option( $key, $data['default'] ) );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?> <?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_tooltip_html() returns sanitized help-tip markup. ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo wp_kses_post( $data['title'] ); ?></span></legend>
					<ul class="lemonway-sortable-payments" id="<?php echo esc_attr( $field_key ); ?>">
						<?php foreach ( (array) $data['options'] as $option_key => $option_value ) : ?>
							<li class="lemonway-sortable-payment-item">
								<span class="lemonway-sortable-handle dashicons dashicons-menu" aria-hidden="true"></span>
								<label for="<?php echo esc_attr( $field_key . '_' . $option_key ); ?>">
									<input
										type="checkbox"
										name="<?php echo esc_attr( $field_key ); ?>[]"
										id="<?php echo esc_attr( $field_key . '_' . $option_key ); ?>"
										value="<?php echo esc_attr( $option_key ); ?>"
										<?php checked( in_array( (string) $option_key, $value, true ), true ); ?>
									/>
									<?php echo esc_html( $option_value ); ?>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_description_html() sanitizes the description. ?>
				</fieldset>
			</td>
		</tr>
		<?php

		return ob_get_clean();
	}

	/**
	 * Validate sortable payment-method checkboxes while preserving their order.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 *
	 * @return string[]
	 */
	public function validate_lemonway_sortable_checkboxes_field( $key, $value ) {
		$options = Helper::get_payment_method_options();
		$clean   = array();

		if ( ! is_array( $value ) ) {
			return $clean;
		}

		foreach ( $value as $method ) {
			$method = sanitize_key( (string) $method );

			if ( isset( $options[ $method ] ) && ! in_array( $method, $clean, true ) ) {
				$clean[] = $method;
			}
		}

		return $clean;
	}

	/**
	 * Output the payment fields on the checkout page.
	 *
	 * @since 1.0.0
	 */
	public function payment_fields() {
		if ( $this->description ) {
			echo wp_kses_post( wpautop( $this->description ) );
		}

		$template = Plugin::get_instance()->template_path() . '/payment-form.php';
		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int $order_id The ID of the order being processed.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			Helper::log(
				array(
					'Order ID' => absint( $order_id ),
					'Message'  => 'Payment failed: invalid order.',
				),
				'Payment',
				'warning',
				'payment'
			);
			wc_add_notice( __( 'Payment error: No valid order found.', 'lemonway' ), 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
			);
		}

		if ( ! $order->needs_payment() || $order->is_paid() || ( '' !== $order->get_payment_method() && Helper::get_gateway_id() !== $order->get_payment_method() ) ) {
			Helper::log(
				array(
					'Order ID' => $order->get_id(),
					'Message'  => 'Payment failed: order cannot be paid.',
				),
				'Payment',
				'warning',
				'payment'
			);
			wc_add_notice( __( 'Payment error: This order cannot be paid.', 'lemonway' ), 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
			);
		}

		// Check if Lemonway is properly configured
		$mode                 = Helper::get_order_payment_mode( $order );
		$technical_account_id = Helper::get_technical_account_id( $order );
		$mode_setting         = Helper::get_mode_setting( 'technical_account_id', $mode );

		if ( '' === $mode_setting ) {
			// Check if user can manage WooCommerce settings
			$can_manage = current_user_can( 'manage_woocommerce' );

			if ( $can_manage ) {
				$notice_msg = __( 'Lemonway is not properly configured. Please complete the setup in WooCommerce → Settings → Lemonway Payment gateway.', 'lemonway' );
			} else {
				$notice_msg = __( 'Please contact the site administrator. Lemonway payment is not fully configured.', 'lemonway' );
			}

			wc_add_notice( $notice_msg, 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
			);
		}

		$process_result = false;
		$payment_type   = isset( $_POST['lemonway_payment_type'] ) && is_string( $_POST['lemonway_payment_type'] )
			? sanitize_text_field( wp_unslash( $_POST['lemonway_payment_type'] ) )
			: '';

		if ( 'applepay_session' === $payment_type ) {
			$payment_type = 'applepay';
		}

		if ( ! in_array( $payment_type, Helper::get_checkout_payment_methods(), true ) ) {
			Helper::log(
				array(
					'Order ID'     => $order->get_id(),
					'Payment Type' => $payment_type,
					'Message'      => 'Payment failed: invalid payment method.',
				),
				'Payment',
				'warning',
				'payment'
			);
			wc_add_notice( __( 'Payment error: Please select a valid payment method.', 'lemonway' ), 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
			);
		}

		if ( $payment_type === 'paypal' ) {
			$process_result = $this->paypal_process( $order_id );
		} elseif ( $payment_type === 'card' ) {
			$process_result = $this->card_process( $order_id );
		} elseif ( $payment_type === 'applepay' ) {
			$process_result = $this->apple_pay_process( $order_id );
		} elseif ( $payment_type === 'paybybank' ) {
			$process_result = $this->paybybank_process( $order_id );
		}

		if ( is_wp_error( $process_result ) || ! is_array( $process_result ) || empty( $process_result['id'] ) ) {
			$error_message = $process_result instanceof \WP_Error ? $process_result->get_error_message() : __( 'An unexpected error occurred.', 'lemonway' );

			Helper::log(
				array(
					'Order ID'     => $order->get_id(),
					'Payment Type' => $payment_type,
					'Mode'         => Helper::get_order_payment_mode( $order ),
					'Message'      => 'Payment failed while initializing the Lemonway payment.',
					'Error'        => $error_message,
					'API Error'    => $process_result instanceof \WP_Error ? $process_result : null,
				),
				'Payment',
				'warning',
				'payment'
			);

			wc_add_notice( $error_message, 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
				'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html( $error_message ) . '</li></ul>',
			);
		}

		$required_response_fields = array(
			'paypal'    => array( 'payPalOrderId', 'redirectionUrl' ),
			'card'      => array( 'webKitToken' ),
			'paybybank' => array( 'redirectUrl' ),
			'applepay'  => array( 'session', 'webkitToken' ),
		);

		foreach ( isset( $required_response_fields[ $payment_type ] ) ? $required_response_fields[ $payment_type ] : array() as $response_field ) {
			if ( empty( $process_result[ $response_field ] ) && '0' !== (string) ( $process_result[ $response_field ] ?? '' ) ) {
				$error_message = __( 'An unexpected error occurred.', 'lemonway' );

				Helper::log(
					array(
						'Order ID'      => $order->get_id(),
						'Payment Type'  => $payment_type,
						'Mode'          => Helper::get_order_payment_mode( $order ),
						'Missing Field' => $response_field,
						'Message'       => 'Payment failed: Lemonway response is missing a required field.',
					),
					'Payment',
					'warning',
					'payment'
				);

				wc_add_notice( $error_message, 'error' );

				return array(
					'result'   => 'failure',
					'redirect' => false,
					'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html( $error_message ) . '</li></ul>',
				);
			}
		}

		$transaction_id = sanitize_text_field( $process_result['id'] );
		$payment_mode   = Helper::get_order_payment_mode( $order );

		$order->update_status( 'pending', false );
		$order->update_meta_data( 'lemonway_payment_return_data', $process_result );
		$order->update_meta_data( Helper::get_order_transaction_id_key( $payment_mode ), $transaction_id );
		$this->add_lemonway_transaction_note( $order, $transaction_id, $payment_type );
		$order->update_meta_data( 'lemonway_payment_type', $payment_type );
		$order->update_meta_data( 'lemonway_payment_mode', $payment_mode );

		if ( $payment_type === 'card' && ! empty( $process_result['cardId'] ) ) {
			$order->update_meta_data(
				'lemonway_card_registration_id',
				sanitize_text_field( $process_result['cardId'] )
			);
		}

		$order->save();

		Helper::log(
			array(
				'Order ID'       => $order_id,
				'Transaction ID' => $transaction_id,
				'Payment Type'   => $payment_type,
				'Mode'           => $payment_mode,
				'Message'        => 'Lemonway payment initiated.',
			),
			'Payment',
			'info',
			'payment'
		);

		do_action( 'lemonway_before_payment_return', $order, $payment_type, $transaction_id );

		$return = array(
			'result'                  => 'success',
			'order_id'                => $order_id,
			'order_key'               => $order->get_order_key(),
			'payment_type'            => $payment_type,
			'success_redirect'        => $this->get_payment_return_url( $order_id, 'success' ),
			'cancel_redirect'         => $this->get_payment_return_url( $order_id, 'cancel' ),
			'lemonway_transaction_id' => $process_result['id'],
		);

		if ( $payment_type === 'paypal' ) {
			$return['paypal_order_id'] = $process_result['payPalOrderId'];
			$return['redirect']        = $process_result['redirectionUrl'];
		}
		if ( $payment_type === 'card' ) {
			$return['token'] = $process_result['webKitToken'];
		}
		if ( $payment_type === 'paybybank' ) {
			$return['redirect'] = $process_result['redirectUrl'];
		}
		if ( $payment_type === 'applepay' ) {
			$return['apple_session'] = $process_result['session'];
			$return['webkitToken']   = $process_result['webkitToken'];
		}

		do_action( 'lemonway_after_payment_process', $order, $process_result, $return );

		return $return;
	}

	/**
	 * Process PayPal payment.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return array|\WP_Error
	 *
	 * @since 1.0.0
	 */
	protected function paypal_process( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new \WP_Error( 'invalid_order', __( 'Invalid order.', 'lemonway' ) );
		}

		$data = array(
			'redirections'    => array(
				'returnUrl' => $this->get_payment_return_url( $order_id, 'success' ),
				'errorUrl'  => $this->get_payment_return_url( $order_id, 'error' ),
				'cancelUrl' => $this->get_payment_return_url( $order_id, 'cancel' ),
			),
			'transaction'     => array(
				'reference'      => $order_id,
				'accountId'      => Helper::get_technical_account_id(),
				'totalAmount'    => Helper::to_cents( $order->get_total() ),
				'comment'        => sprintf(
					/* translators: %s: Order ID */
					esc_html__( 'Order number %s', 'lemonway' ),
					$order_id
				),
				'autoCommission' => false,
			),
			'amountBreakdown' => array(
				'totalItems'       => Helper::to_cents( $order->get_subtotal() ),
				'shipping'         => Helper::to_cents( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ),
				'totalItemTaxes'   => Helper::to_cents( $order->get_total_tax() ),
				'handling'         => 0,
				'shippingDiscount' => 0,
				'discount'         => Helper::to_cents( $order->get_total_discount() ),
			),
			'items'           => self::get_product_items_for_paypal( $order ),
			'delivery'        => array(
				'address'  => array(
					'country'  => $order->get_billing_country(),
					'city'     => $order->get_billing_city(),
					'street'   => $order->get_billing_address_1() . ' ' . $order->get_billing_address_2(),
					'postCode' => $order->get_billing_postcode(),
					'state'    => $order->get_billing_state(),
				),
				'receiver' => array(
					'fullName' => $order->get_formatted_billing_full_name(),
				),
			),
		);

		return ( new Payment( Helper::get_order_payment_mode( $order ) ) )->paypal( $data );
	}

	/**
	 * Get payment return URL.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $status   Payment status (cancel, success, error).
	 *
	 * @return string|false
	 *
	 * @since 1.0.0
	 */
	protected function get_payment_return_url( $order_id, $status = 'cancel' ) {
		$order_id     = absint( $order_id );
		$order        = wc_get_order( $order_id );
		$allow_status = array( 'cancel', 'success', 'error' );
		if ( ! in_array( $status, $allow_status, true ) ) {
			return false;
		}

		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		return add_query_arg(
			array(
				'lemonway-payment' => true,
				'payment'          => $status,
				'_wpnonce'         => wp_create_nonce( 'lemonway_payment_' . $order->get_id() ),
			),
			$this->get_return_url( $order )
		);
	}

	/**
	 * Get product items for PayPal.
	 *
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	protected static function get_product_items_for_paypal( \WC_Order $order ) {
		$items = array();

		foreach ( $order->get_items( 'line_item' ) as $key => $line_item ) {
			$product = wc_get_product( $line_item->get_product_id() );
			if ( ! $product ) {
				continue;
			}

			$type = $product->is_downloadable() || $product->is_virtual() ? 2 : 1; // 1 = Physical. 2 = Digital.

			if ( $line_item->get_subtotal() <= 0 ) {
				continue;
			}

			$items[] = array(
				'merchantAccountId' => Helper::get_technical_account_id(),
				'description'       => $line_item->get_name(),
				'type'              => $type,
				'unitAmount'        => Helper::to_cents( $line_item->get_subtotal() ),
				'quantity'          => 1,
			);
		}

		return $items;
	}

	/**
	 * Process card payment.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return array|\WP_Error
	 *
	 * @since 1.0.0
	 */
	protected function card_process( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new \WP_Error( 'invalid_order', __( 'Invalid order.', 'lemonway' ) );
		}

		$data = array(
			'returnUrl'      => $this->get_payment_return_url( $order_id, 'success' ),
			'errorUrl'       => $this->get_payment_return_url( $order_id, 'error' ),
			'cancelUrl'      => $this->get_payment_return_url( $order_id, 'cancel' ),
			'registerCard'   => false,
			'reference'      => $order_id,
			'accountId'      => Helper::get_technical_account_id(),
			'totalAmount'    => Helper::to_cents( $order->get_total() ),
			'comment'        => sprintf(
				/* translators: %s: Order ID */
				esc_html__( 'Order number %s', 'lemonway' ),
				$order_id
			),
			'autoCommission' => false,
		);

		return ( new Payment( Helper::get_order_payment_mode( $order ) ) )->web_init( $data );
	}

	/**
	 * Process Apple Pay payment.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return array|\WP_Error
	 *
	 * @since 1.0.0
	 */
	protected function apple_pay_process( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new \WP_Error( 'invalid_order', __( 'Invalid order.', 'lemonway' ) );
		}

		$data = array(
			'returnUrl'      => $this->get_payment_return_url( $order_id, 'success' ),
			'errorUrl'       => $this->get_payment_return_url( $order_id, 'error' ),
			'cancelUrl'      => $this->get_payment_return_url( $order_id, 'cancel' ),
			'registerCard'   => false,
			'reference'      => $order_id,
			'accountId'      => Helper::get_technical_account_id(),
			'totalAmount'    => Helper::to_cents( $order->get_total() ),
			'threeDS'        => array(
				'challengeMode' => 'Force_threeDS',
			),
			'comment'        => sprintf(
				/* translators: %s: Order ID */
				esc_html__( 'Order number %s', 'lemonway' ),
				$order_id
			),
			'autoCommission' => false,
		);

		return ( new Payment( Helper::get_order_payment_mode( $order ) ) )->apple_pay_init( $data );
	}

	/**
	 * Process Pay by Bank payment.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return array|\WP_Error
	 *
	 * @since 1.0.0
	 */
	protected function paybybank_process( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return new \WP_Error( 'invalid_order', __( 'Invalid order.', 'lemonway' ) );
		}

		$available_countries = array(
			'FR' => 'France',
			'ES' => 'Spain',
			'IT' => 'Italy',
			'DE' => 'Germany',
			'PT' => 'Portugal',
		);

		$billing_country = isset( $_POST['billing_country'] ) && is_string( $_POST['billing_country'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) )
			: 'DE';

		if ( ! array_key_exists( $billing_country, $available_countries ) ) {
			$billing_country = 'DE';
		}

		$data = array(
			'returnUrl'      => $this->get_payment_return_url( $order_id, 'success' ),
			'errorUrl'       => $this->get_payment_return_url( $order_id, 'error' ),
			'cancelUrl'      => $this->get_payment_return_url( $order_id, 'cancel' ),
			'countryCode'    => $billing_country,
			'reference'      => $order_id,
			'accountId'      => Helper::get_technical_account_id(),
			'totalAmount'    => Helper::to_cents( $order->get_total() ),
			'comment'        => sprintf(
				/* translators: %s: Order ID */
				esc_html__( 'Order number %s', 'lemonway' ),
				$order_id
			),
			'autoCommission' => false,
		);

		return ( new Payment( Helper::get_order_payment_mode( $order ) ) )->pay_by_bank_init( $data );
	}

	/**
	 * Process a refund for a WooCommerce order.
	 *
	 * @param int    $order_id Order ID.
	 * @param float  $amount   Refund amount.
	 * @param string $reason   Refund reason.
	 *
	 * @return bool|\WP_Error
	 *
	 * @since 1.0.0
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			Helper::log(
				array(
					'Order ID' => absint( $order_id ),
					'Message'  => 'Refund failed: invalid order.',
				),
				'Refund',
				'warning',
				'refund'
			);

			return new \WP_Error( 'invalid_order', __( 'Invalid order.', 'lemonway' ) );
		}

		if ( ! $this->can_refund_order( $order ) ) {
			Helper::log(
				array(
					'Order ID' => $order->get_id(),
					'Message'  => 'Refund failed: order is not eligible for a Lemonway refund.',
				),
				'Refund',
				'warning',
				'refund'
			);

			return new \WP_Error( 'error', __( 'Refund failed.', 'lemonway' ) );
		}

		$transaction_id = Helper::get_order_transaction_id_key_value( $order );

		if ( empty( $transaction_id ) ) {
			Helper::log(
				array(
					'Order ID' => $order->get_id(),
					'Message'  => 'Refund failed: no Lemonway transaction found for this order.',
				),
				'Refund',
				'warning',
				'refund'
			);

			return new \WP_Error( 'error', __( 'No Lemonway transaction found for this order.', 'lemonway' ) );
		}

		$refund_amount = null !== $amount ? Helper::to_cents( $amount ) : Helper::to_cents( $order->get_total() );

		if ( $refund_amount <= 0 ) {
			Helper::log(
				array(
					'Order ID'       => $order->get_id(),
					'Transaction ID' => (string) $transaction_id,
					'Amount'         => $amount,
					'Message'        => 'Refund failed: refund amount must be greater than zero.',
				),
				'Refund',
				'warning',
				'refund'
			);

			return new \WP_Error( 'error', __( 'Refund amount must be greater than zero.', 'lemonway' ) );
		}

		$comment = sprintf(
			/* translators: %s: Order ID */
			__( 'Refund for order #%s', 'lemonway' ),
			$order_id
		);

		if ( ! empty( $reason ) ) {
			$comment .= ' - ' . sanitize_text_field( $reason );
		}

		$comment = mb_substr( $comment, 0, 140 );
		$mode    = Helper::get_order_payment_mode( $order );
		$totals  = $this->get_lemonway_refund_totals( $transaction_id, $mode );

		Helper::log(
			array(
				'Order ID'                  => $order_id,
				'Transaction ID'            => (string) $transaction_id,
				'Amount'                    => null !== $amount ? $amount : $order->get_total(),
				'Amount (cents)'            => $refund_amount,
				'Reason'                    => sanitize_text_field( (string) $reason ),
				'Mode'                      => $mode,
				'Lemonway Paid (cents)'     => $totals['paid'],
				'Lemonway Refunded (cents)' => $totals['refunded'],
				'Message'                   => 'Starting Lemonway refund.',
			),
			'Refund',
			'info',
			'refund'
		);

		$remaining_cents = null;
		if ( $totals['paid'] > 0 ) {
			$remaining_cents = max( 0, $totals['paid'] - $totals['refunded'] );
		}

		$wc_total_cents = abs( Helper::to_cents( $order->get_total_refunded() ) );
		$wc_prior_cents = max( 0, $wc_total_cents - $refund_amount );

		// Lemonway may have already processed a refund that WooCommerce did not record after an earlier failed request.
		$already_refunded = false;
		if ( null !== $remaining_cents && $refund_amount > $remaining_cents ) {
			if ( $totals['refunded'] > 0 && ( $wc_prior_cents + $refund_amount ) <= $totals['refunded'] ) {
				$already_refunded = true;
			} elseif ( $remaining_cents <= 0 ) {
				Helper::log(
					array(
						'Order ID'       => $order_id,
						'Transaction ID' => (string) $transaction_id,
						'Mode'           => $mode,
						'Message'        => 'Refund rejected: transaction already fully refunded in Lemonway.',
					),
					'Refund',
					'warning',
					'refund'
				);

				return new \WP_Error( 'error', __( 'This transaction has already been fully refunded in Lemonway.', 'lemonway' ) );
			} else {
				Helper::log(
					array(
						'Order ID'                 => $order_id,
						'Transaction ID'           => (string) $transaction_id,
						'Requested Amount (cents)' => $refund_amount,
						'Remaining (cents)'        => $remaining_cents,
						'Mode'                     => $mode,
						'Message'                  => 'Refund rejected: requested amount exceeds remaining Lemonway refundable amount.',
					),
					'Refund',
					'warning',
					'refund'
				);

				return new \WP_Error(
					'error',
					sprintf(
						/* translators: 1: remaining amount, 2: currency code */
						__( 'The refund amount exceeds the remaining refundable amount (%1$s %2$s remaining).', 'lemonway' ),
						wc_format_decimal( $remaining_cents / 100, 2 ),
						$order->get_currency()
					)
				);
			}
		}

		$refund_result   = null;
		$async_confirmed = false;

		if ( ! $already_refunded ) {
			$refund_data = array(
				'amountToRefund' => $refund_amount,
				'comment'        => $comment,
			);

			$refund        = new Refund( $mode );
			$refund_result = $refund->refund( $transaction_id, $refund_data );

			if ( is_wp_error( $refund_result ) ) {
				Helper::log(
					array(
						'Order ID'       => $order_id,
						'Transaction ID' => (string) $transaction_id,
						'Amount (cents)' => $refund_amount,
						'Mode'           => $mode,
						'Message'        => 'Lemonway refund API returned an error; checking whether the refund was processed asynchronously.',
						'Error'          => $refund_result,
					),
					'Refund',
					'warning',
					'refund'
				);

				// Some Lemonway environments process the refund asynchronously even when the API initially returns an error.
				$refunded_after = $totals['refunded'];
				foreach ( array( 1000000, 700000 ) as $delay ) {
					usleep( $delay );
					$after_totals   = $this->get_lemonway_refund_totals( $transaction_id, $mode );
					$refunded_after = $after_totals['refunded'];

					if ( $refunded_after >= ( $totals['refunded'] + $refund_amount ) ) {
						break;
					}
				}

				if ( $refunded_after < ( $totals['refunded'] + $refund_amount ) ) {
					Helper::log(
						array(
							'Order ID'                 => $order_id,
							'Transaction ID'           => (string) $transaction_id,
							'Amount (cents)'           => $refund_amount,
							'Lemonway Refunded Before' => $totals['refunded'],
							'Lemonway Refunded After'  => $refunded_after,
							'Mode'                     => $mode,
							'Message'                  => 'Lemonway refund failed.',
							'Error'                    => $refund_result,
						),
						'Refund',
						'error',
						'refund'
					);

					return new \WP_Error( 'error', $refund_result->get_error_message() );
				}

				$async_confirmed = true;
			}
		}

		$refund_id      = $this->get_lemonway_refund_id_from_response( $refund_result );
		$refund_details = $this->get_lemonway_refund_details_from_response( $refund_result );

		if ( '' === $refund_id || empty( $refund_details ) ) {
			$refund_transaction = $this->find_lemonway_refund_transaction( $transaction_id, $comment, $mode, $order );

			if ( ! empty( $refund_transaction ) ) {
				if ( '' === $refund_id && isset( $refund_transaction['id'] ) && is_scalar( $refund_transaction['id'] ) ) {
					$refund_id = trim( (string) $refund_transaction['id'] );
				}
				if ( empty( $refund_details ) ) {
					$refund_details = array( 'transaction' => $refund_transaction );
				}
			}
		}

		if ( '' !== $refund_id ) {
			Helper::add_order_refund_id( $order, $refund_id, $mode );
		}

		if ( ! empty( $refund_details ) ) {
			Helper::order_log( $order, 'lemonway_payment_refund_details', $refund_details );
		}

		if ( $already_refunded ) {
			$refund_log_message = 'Refund already present in Lemonway; reconciled with WooCommerce.';
		} elseif ( $async_confirmed ) {
			$refund_log_message = 'Lemonway refund confirmed asynchronously after an API error.';
		} else {
			$refund_log_message = 'Lemonway refund processed successfully.';
		}

		Helper::log(
			array(
				'Order ID'       => $order_id,
				'Transaction ID' => (string) $transaction_id,
				'Refund ID'      => $refund_id,
				'Amount (cents)' => $refund_amount,
				'Mode'           => $mode,
				'Status'         => $already_refunded ? 'reconciled' : 'processed',
				'Message'        => $refund_log_message,
				'Refund Data'    => $refund_details,
			),
			'Refund',
			'info',
			'refund'
		);

		$refund_note_amount = wc_price( $amount ?? $order->get_total() );
		$refund_note_link   = '' !== $refund_id
			? Helper::get_transaction_link( $refund_id, $mode, $order, true )
			: __( 'N/A', 'lemonway' );
		$transaction_link   = Helper::get_transaction_link( $transaction_id, $mode, $order );
		$mode_label         = Helper::MODE_SANDBOX === $mode ? __( 'Sandbox', 'lemonway' ) : __( 'Live', 'lemonway' );

		if ( $already_refunded ) {
			$refund_note = sprintf(
				/* translators: 1: refund amount, 2: refund ID link, 3: original transaction link, 4: mode label */
				__( 'Lemonway refund of %1$s reconciled with an existing Lemonway refund. Refund ID: %2$s. Original transaction: %3$s. Mode: %4$s.', 'lemonway' ),
				$refund_note_amount,
				$refund_note_link,
				$transaction_link,
				esc_html( $mode_label )
			);
		} elseif ( $async_confirmed ) {
			$refund_note = sprintf(
				/* translators: 1: refund amount, 2: refund ID link, 3: original transaction link, 4: mode label */
				__( 'Lemonway refund of %1$s confirmed after asynchronous processing. Refund ID: %2$s. Original transaction: %3$s. Mode: %4$s.', 'lemonway' ),
				$refund_note_amount,
				$refund_note_link,
				$transaction_link,
				esc_html( $mode_label )
			);
		} else {
			$refund_note = sprintf(
				/* translators: 1: refund amount, 2: refund ID link, 3: original transaction link, 4: mode label */
				__( 'Lemonway refund of %1$s processed. Refund ID: %2$s. Original transaction: %3$s. Mode: %4$s.', 'lemonway' ),
				$refund_note_amount,
				$refund_note_link,
				$transaction_link,
				esc_html( $mode_label )
			);
		}

		$order->add_order_note( $refund_note, false );

		do_action( 'lemonway_refund_processed', $order, $amount, $transaction_id );

		return true;
	}

	/**
	 * Extract a Lemonway refund transaction ID from a refund API response.
	 *
	 * @param array|\WP_Error|null $result Refund API result.
	 *
	 * @return string Refund transaction ID, or an empty string when unavailable.
	 *
	 * @since 1.0.0
	 */
	protected function get_lemonway_refund_id_from_response( $result ) {
		if ( is_array( $result ) && isset( $result['transaction']['id'] ) && is_scalar( $result['transaction']['id'] ) ) {
			return trim( (string) $result['transaction']['id'] );
		}

		return '';
	}

	/**
	 * Extract the Lemonway refund API response data from a refund result.
	 *
	 * @param array|\WP_Error|null $result Refund API result.
	 *
	 * @return array Lemonway refund response data, or an empty array.
	 *
	 * @since 1.0.0
	 */
	protected function get_lemonway_refund_details_from_response( $result ) {
		if ( is_array( $result ) && isset( $result['transaction'] ) && is_array( $result['transaction'] ) ) {
			return $result;
		}

		return array();
	}

	/**
	 * Find a recent Lemonway refund transaction in the account transaction history.
	 *
	 * @param string   $transaction_id Original Lemonway transaction ID.
	 * @param string   $comment        Refund comment sent to Lemonway.
	 * @param string   $mode           Lemonway mode.
	 * @param WC_Order $order          WooCommerce order.
	 *
	 * @return array Lemonway refund transaction data, or an empty array when not found.
	 *
	 * @since 1.0.0
	 */
	protected function find_lemonway_refund_transaction( $transaction_id, $comment, $mode, $order ) {
		$account_id = Helper::get_technical_account_id( $mode );

		if ( '' === (string) $account_id ) {
			return array();
		}

		$response = ( new Transaction( $mode ) )->get_account_transactions( $account_id, time() - HOUR_IN_SECONDS, 100 );

		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			return array();
		}

		$entries        = isset( $response['transactions']['value'] ) && is_array( $response['transactions']['value'] ) ? $response['transactions']['value'] : array();
		$existing_ids   = Helper::get_order_refund_ids( $order, $mode );
		$refund_id      = '';
		$refund_details = array();

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['transactionOut'] ) || ! is_array( $entry['transactionOut'] ) ) {
				continue;
			}

			$refund = $entry['transactionOut'];
			if ( ! isset( $refund['id'], $refund['originId'] ) || ! is_scalar( $refund['id'] ) || ! is_scalar( $refund['originId'] ) ) {
				continue;
			}

			$candidate_id = trim( (string) $refund['id'] );
			if ( '' === $candidate_id || in_array( $candidate_id, $existing_ids, true ) ) {
				continue;
			}

			if ( (string) $refund['originId'] !== (string) $transaction_id ) {
				continue;
			}

			$refund_comment = isset( $refund['comment'] ) && is_scalar( $refund['comment'] ) ? (string) $refund['comment'] : '';
			if ( '' !== $comment && false === strpos( $refund_comment, $comment ) ) {
				continue;
			}

			if ( '' === $refund_id || (int) $candidate_id > (int) $refund_id ) {
				$refund_id      = $candidate_id;
				$refund_details = $refund;
			}
		}

		return $refund_details;
	}

	/**
	 * Retrieve the paid and refunded totals (in cents) for a Lemonway transaction.
	 *
	 * @param string $transaction_id Lemonway transaction ID.
	 * @param string $mode           Lemonway mode.
	 *
	 * @return array{paid:int,refunded:int}
	 *
	 * @since 1.0.0
	 */
	protected function get_lemonway_refund_totals( $transaction_id, $mode ) {
		$totals = array(
			'paid'     => 0,
			'refunded' => 0,
		);

		$response = ( new Transaction( $mode ) )->retrieve( $transaction_id );

		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			return $totals;
		}

		$transactions = isset( $response['transactions']['value'] ) && is_array( $response['transactions']['value'] ) ? $response['transactions']['value'] : array();
		$transaction  = isset( $transactions[0] ) && is_array( $transactions[0] ) ? $transactions[0] : array();

		if ( isset( $transaction['creditAmount'] ) ) {
			$totals['paid'] = (int) $transaction['creditAmount'];
		}

		if ( isset( $transaction['refundAmount'] ) ) {
			$totals['refunded'] = (int) round( (float) $transaction['refundAmount'] );
		}

		return $totals;
	}

	/**
	 * Check if the order can be refunded.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	public function can_refund_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		if ( ! in_array( $order->get_status(), array( 'completed', 'processing' ), true ) ) {
			return false;
		}

		$transaction_id = Helper::get_order_transaction_id_key_value( $order );
		if ( empty( $transaction_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Add Lemonway transaction note to WooCommerce order.
	 *
	 * @param WC_Order $order         WC order.
	 * @param string   $transaction_id Transaction ID.
	 *
	 * @since 1.0.0
	 */
	protected function add_lemonway_transaction_note( $order, $transaction_id, $payment_type = '' ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$mode         = Helper::get_order_payment_mode( $order );
		$mode_label   = Helper::MODE_SANDBOX === $mode ? __( 'Sandbox', 'lemonway' ) : __( 'Live', 'lemonway' );
		$link         = Helper::get_transaction_link( $transaction_id, $mode, $order );
		$payment_type = sanitize_key( (string) $payment_type );
		$options      = Helper::get_payment_method_options();
		$payment_name = isset( $options[ $payment_type ] ) ? $options[ $payment_type ] : ucfirst( str_replace( '_', ' ', $payment_type ) );

		if ( '' !== $payment_type ) {
			$note = sprintf(
				/* translators: 1: payment method name, 2: mode label, 3: transaction ID link */
				__( 'Lemonway %1$s payment pending (%2$s). Transaction ID: %3$s.', 'lemonway' ),
				esc_html( (string) $payment_name ),
				esc_html( $mode_label ),
				$link
			);
		} else {
			$note = sprintf(
				/* translators: 1: transaction ID link, 2: mode label */
				__( 'Lemonway transaction ID: %1$s (%2$s).', 'lemonway' ),
				$link,
				esc_html( $mode_label )
			);
		}

		$order->add_order_note( $note, false );
	}
}
