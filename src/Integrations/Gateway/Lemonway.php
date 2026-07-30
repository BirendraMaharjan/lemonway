<?php
/**
 * Lemonway Gateway
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use Lemonway\Config\Plugin;
use Lemonway\Integrations\Lemonway\Payment;
use Lemonway\Integrations\Lemonway\Transaction;
use WC_Logger;
use WC_Order;
use WC_Payment_Gateway;

/**
 * Class Lemonway
 *
 * WooCommerce's payment gateway integration for Lemonway.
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
	 * Plugin metadata from the Plugin configuration.
	 *
	 * @var array $plugin Will be filled with data from the plugin config class.
	 * @see Plugin
	 */
	protected $plugin = array();
	/**
	 * Whether logging is enabled.
	 *
	 * @var bool
	 */
	protected $setting_lemonway = array();


	/**
	 * Lemonway settings.
	 *
	 * @var array
	 */
	protected $default_instance = array(
		'title'       => 'title',
		'description' => 'description',
		'enabled'     => 'enabled',
	);

	/**
	 * Payment instance.
	 *
	 * Manages payment-related operations.
	 *
	 * @var Payment
	 */
	protected Payment $payment;

	/**
	 * Transaction instance.
	 *
	 * Handles transaction-related operations.
	 *
	 * @var Transaction
	 */
	protected Transaction $transaction;

	/**
	 * Constructor for the payment gateway.
	 */
	public function __construct() {
		$this->plugin           = Plugin::init();
		$this->setting_lemonway = new Settings();
		$this->payment          = new Payment();
		$this->transaction      = new Transaction();

		$this->id                 = 'lemonway-gateway';
		$this->icon               = '';
		$this->has_fields         = true;
		$this->method_title       = $this->plugin->name();
		$this->method_description = $this->plugin->description();

		$this->supports = array(
			'products',
			'refunds',
		);

		$payments = (array) $this->get_option( 'payments', array() );

		if ( in_array( 'card', $payments, true ) ) {
			$this->supports = array_merge(
				$this->supports,
				array(
					'subscriptions',
					'subscription_cancellation',
					'subscription_suspension',
					'subscription_reactivation',
					'subscription_amount_changes',
					'subscription_date_changes',
					'subscription_payment_method_change',
					'subscription_payment_method_change_customer',
					'subscription_payment_method_change_admin',
					'multiple_subscriptions',
					'tokenization',
					'add_payment_method',
				)
			);
		}

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'wp_ajax_get_order_payment_request_data', array( $this, 'getOrderPaymentRequestData' ) );
		add_action( 'wp_ajax_nopriv_get_order_payment_request_data', array( $this, 'getOrderPaymentRequestData' ) );

		add_action( 'wp_ajax_lemonway_applepay_process', array( $this, 'handleLemonwayApplepay' ) );
		add_action( 'wp_ajax_nopriv_lemonway_applepay_process', array( $this, 'handleLemonwayApplepay' ) );
	}

	public function getOrderPaymentRequestData() {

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
				'amount' => wc_format_decimal( $cart->get_total( 'edit' ), 2 ), // Cart total.
			),
		);

		wp_send_json_success( $payment_request );
	}
	public function handleLemonwayApplepay() {
		$post     = wp_unslash( $_POST );
		$order_id = $post['order_id'];

		if ( ! $order_id ) {
			wp_send_json_error(
				array(
					'message' => 'Order ID missing.',
				)
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error(
				array(
					'message' => 'Invalid order ID.',
				)
			);
		}

		$payer_first_name = $order->get_billing_first_name();
		$payer_last_name  = $order->get_billing_last_name();
		$payer_name       = trim( $payer_first_name . ' ' . $payer_last_name );

		$new_data = array(
			'webkitToken'         => $post['webkitToken'],
			'merchantCheckoutUrl' => wc_get_checkout_url(),
			'payerName'           => $payer_name,
			'rawPaymentResponse'  => array( 'details' => $post['rawPaymentResponsePaymentData'] ),
		);

		$result = $this->payment->applePayResume( $new_data );

		if ( is_wp_error( $result ) ) {
			$error_message = $result->get_error_message();
			wc_add_notice( $error_message, 'error' );

			wp_send_json_error(
				array(
					'redirect' => false,
					'messages' => '<ul class="woocommerce-error" role="alert"><li>' . wp_kses_post( $error_message ) . '</li></ul>',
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
	 */
	public function init_form_fields() {
		$this->form_fields = $this->setting_lemonway->fields( $this->getPayments() );
	}

	private function getPayments() {

		$saved = (array) $this->get_option( 'payments', array() );

		$payment_options = array(
			'card'      => __( 'Card', 'lemonway' ),
			'paypal'    => __( 'PayPal', 'lemonway' ),
			'paybybank' => __( 'Pay By Bank Transfer', 'lemonway' ),
			'applepay'  => __( 'Apple Pay', 'lemonway' ),
		);

		if ( empty( $saved ) ) {
			return $payment_options;
		}

		$ordered = array();

		foreach ( $saved as $value ) {
			if ( isset( $payment_options[ $value ] ) ) {
				$ordered[ $value ] = $payment_options[ $value ];
				unset( $payment_options[ $value ] );
			}
		}

		return $ordered + $payment_options;
	}

	/**
	 * Logging method.
	 *
	 * @param string $message The log message.
	 */
	public static function log( $message ) {
		if ( self::$log_enabled ) {
			if ( empty( self::$log ) ) {
				self::$log = new WC_Logger();
			}
			self::$log->add( esc_html__( 'Lemonway', 'lemonway' ), $message );
		}
	}

	public function payment_fields() {
		if ( $this->description ) {
			echo wp_kses_post( wpautop( $this->description ) );
		}

		$available_payment_types = Helper::getAvailablePyamentTypes();

		lemonway()->templates()->get(
			'payment-form',
			null,
			array(
				'available_payment_types' => $available_payment_types,
			)
		);
		?>


		<?php
	}


	/**
	 * Process the payment and return the result
	 *
	 * @param int $order_id The ID of the order being processed.
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return wc_add_notice( __( 'Payment error: No valid order found.', 'lemonway' ), 'error' );
		}

		$process_result = false;
		$payment_type   = ! empty( $_POST['lemonway_payment_type'] )
			? sanitize_text_field( wp_unslash( $_POST['lemonway_payment_type'] ) )
			: '';

		if (
			function_exists( 'wcs_order_contains_subscription' ) &&
			wcs_order_contains_subscription( $order ) &&
			'card' !== $payment_type
		) {
			$error_message = __( 'Subscriptions can only be purchased using Card.', 'lemonway' );
			wc_add_notice(
				$error_message,
				'error'
			);

			return array(
				'result'   => 'failure',
				'redirect' => false,
				'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html( $error_message ) . '</li></ul>',
			);
		}

		if ( $payment_type === 'paypal' ) {
			$process_result = $this->paypalProcess( $order_id );
		} elseif ( $payment_type === 'card' ) {
			$process_result = $this->cardProcess( $order_id );
		} elseif ( $payment_type === 'applepay' || $payment_type === 'applepay_session' ) {
			$process_result = $this->applePayProcess( $order_id );
		} elseif ( $payment_type === 'paybybank' ) {
			$process_result = $this->paybybankProcess( $order_id );
		} elseif ( $payment_type === 'wire-transfer' ) {
			$process_result = true;
		}

		if ( is_wp_error( $process_result ) || empty( $process_result['id'] ) ) {
			$error_message = $process_result->get_error_message();

			if ( is_array( $error_message ) ) {
				if ( isset( $error_message['title'] ) ) {
					$error_message = $error_message['title'];
				} elseif ( isset( $error_message['type'] ) ) {
					$error_message = $error_message['type'];
				} else {
					$error_message = 'An unexpected error occurred.';
				}
			}

			// Show WooCommerce notice.
			wc_add_notice( $error_message, 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => false,
				'messages' => '<ul class="woocommerce-error" role="alert"><li>' . esc_html( $error_message ) . '</li></ul>',
			);
		}

		$order->update_status( 'pending', sprintf( /* translators: %s: Order ID */ __( 'Lemonway %1$s payment pending: Order #%2$s.', 'lemonway' ), esc_attr( $payment_type ), absint( $order_id ) ) );

		$transaction_id = sanitize_text_field( $process_result['id'] );

		$order->update_meta_data( 'lemonway_payment_return_data', $process_result );
		$order->update_meta_data( Helper::getOrderTransactionIdKey(), $transaction_id );
		$this->add_lemonway_transaction_note(
			$order,
			$transaction_id
		);
		$order->update_meta_data( 'lemonway_payment_type', $payment_type );
		$order->update_meta_data( 'lemonway_payment_mode', Helper::getPaymentMode() );

		/*
		 * Save card registration ID for future subscription renewals
		 */
		if ( $payment_type === 'card' && ! empty( $process_result['cardId'] ) ) {

			$card_id = sanitize_text_field( $process_result['cardId'] );

			// Save on order.
			$order->update_meta_data(
				'lemonway_card_registration_id',
				$card_id
			);

			// Save on subscription for future renewals.
			if (
				function_exists( 'wcs_order_contains_subscription' ) &&
				wcs_order_contains_subscription( $order )
			) {
				$subscriptions = wcs_get_subscriptions_for_order( $order );

				foreach ( $subscriptions as $subscription ) {
					$subscription->update_meta_data(
						'lemonway_card_registration_id',
						$card_id
					);
					$this->add_lemonway_transaction_note(
						$subscription,
						$transaction_id
					);
					$subscription->update_meta_data( 'lemonway_payment_type', $payment_type );
					$subscription->update_meta_data( 'lemonway_payment_mode', Helper::getPaymentMode() );

					$subscription->save();
				}
			}
		}

		$order->save();

		$return = array(
			'result'                  => 'success',
			'order_id'                => $order_id,
			'payment_type'            => $payment_type,
			'success_redirect'        => $this->getPaymentReturnUrl( $order_id, 'success' ),
			'cancel_redirect'         => $this->getPaymentReturnUrl( $order_id, 'cancel' ),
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

		return $return;
	}

	public function paypalProcess( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		// Calculate discounts.
		$total_discount = $order->get_total_discount();

		$data = array(
			'redirections'    => array(
				'returnUrl' => $this->getPaymentReturnUrl( $order_id, 'success' ),
				'errorUrl'  => $this->getPaymentReturnUrl( $order_id, 'error' ),
				'cancelUrl' => $this->getPaymentReturnUrl( $order_id, 'cancel' ),
			),
			'transaction'     => array(
				'reference'      => $order_id,
				'accountId'      => Helper::getTechnicalAccountId(),
				'totalAmount'    => Helper::toCents( $order->get_total() ),
				'comment'        => sprintf(
				/* translators: %s: Order ID */
					esc_html__( 'Order number %s', 'lemonway' ),
					$order_id
				),
				'autoCommission' => false,
			),
			'amountBreakdown' => array(
				'totalItems'       => Helper::toCents( $order->get_subtotal() ),
				'shipping'         => Helper::toCents( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ),
				'totalItemTaxes'   => Helper::toCents( $order->get_total_tax() ),
				'handling'         => 0,
				'shippingDiscount' => 0,
				'discount'         => Helper::toCents( $order->get_total_discount() ),
			),
			'items'           => $this->getProductItemsForPaypal( $order ),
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

		return $this->payment->paypal( $data );
	}

	public function getPaymentReturnUrl( $order_id, $status = 'cancel' ) {
		$order_id     = absint( $order_id );
		$order        = wc_get_order( $order_id );
		$allow_status = array( 'cancel', 'success', 'error' );
		if ( ! in_array( $status, $allow_status, true ) ) {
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

	public static function getProductItemsForPaypal( \WC_Order $order ) {
		$items = array();

		foreach ( $order->get_items( 'line_item' ) as $key => $line_item ) {
			$product = wc_get_product( $line_item->get_product_id() );
			$type    = $product->is_downloadable() || $product->is_virtual() ? 2 : 1; // 1 = Physical. 2 = Digital.

			$seller_id = get_post_field( 'post_author', $product->get_id() );

			if ( $line_item->get_subtotal() <= 0 ) {
				continue;
			}

			$items[] = array(
				'merchantAccountId' => Helper::getMerchantId( $seller_id ),
				'description'       => $line_item->get_name(),
				'type'              => $type,
				'unitAmount'        => Helper::toCents( $line_item->get_subtotal() ),
				'quantity'          => 1,
			);
		}

		return $items;
	}

	public function cardProcess( $order_id ) {
		$order_id        = absint( $order_id );
		$order           = wc_get_order( $order_id );
		$is_subscription = function_exists( 'wcs_order_contains_subscription' )
							&& wcs_order_contains_subscription( $order );
		$data            = array(
			'returnUrl'      => $this->getPaymentReturnUrl( $order_id, 'success' ),
			'errorUrl'       => $this->getPaymentReturnUrl( $order_id, 'error' ),
			'cancelUrl'      => $this->getPaymentReturnUrl( $order_id, 'cancel' ),
			'registerCard'   => $is_subscription,
			'reference'      => $order_id,
			'accountId'      => Helper::getTechnicalAccountId(),
			'totalAmount'    => Helper::toCents( $order->get_total() ),
			'comment'        => sprintf(
			/* translators: %s: Order ID */
				esc_html__( 'Order number %s', 'lemonway' ),
				$order_id
			),
			'autoCommission' => false,
		);

		return $this->payment->webinit( $data );
	}

	public function applePayProcess( $order_id ) {

		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		$data = array(
			'returnUrl'      => $this->getPaymentReturnUrl( $order_id, 'success' ),
			'errorUrl'       => $this->getPaymentReturnUrl( $order_id, 'error' ),
			'cancelUrl'      => $this->getPaymentReturnUrl( $order_id, 'cancel' ),
			'registerCard'   => false,
			'reference'      => $order_id,
			'accountId'      => Helper::getTechnicalAccountId(),
			'totalAmount'    => Helper::toCents( $order->get_total() ),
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

		return $this->payment->applePayInit( $data );
	}

	public function paybybankProcess( $order_id ) {
		$order_id = absint( $order_id );
		$order    = wc_get_order( $order_id );

		// Available country codes for lemonway pay by bank payment.
		$available_countries = array(
			'FR' => 'France',
			'ES' => 'Spain',
			'IT' => 'Italy',
			'DE' => 'Germany',
			'PT' => 'Portugal',
		);

		$billing_country = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : 'DE';

		// Check if the country is in the available list.
		if ( ! array_key_exists( $billing_country, $available_countries ) ) {
			$billing_country = 'DE';
		}

		$data = array(
			'returnUrl'      => $this->getPaymentReturnUrl( $order_id, 'success' ),
			'errorUrl'       => $this->getPaymentReturnUrl( $order_id, 'error' ),
			'cancelUrl'      => $this->getPaymentReturnUrl( $order_id, 'cancel' ),
			'countryCode'    => $billing_country,
			'reference'      => $order_id,
			'accountId'      => Helper::getTechnicalAccountId(),
			'totalAmount'    => Helper::toCents( $order->get_total() ),
			'comment'        => sprintf(
			/* translators: %s: Order ID */
				esc_html__( 'Order number %s', 'lemonway' ),
				$order_id
			),
			'autoCommission' => false,
		);

		return $this->payment->paybybankinit( $data );
	}

	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		if ( ! $this->can_refund_order( $order ) ) {
			return new WP_Error( 'error', __( 'Refund failed.', 'lemonway' ) );
		}

		return true;
	}

	/**
	 * Add Lemonway transaction note to WooCommerce order.
	 * Admin sees link, customer sees plain text.
	 *
	 * @param WC_Order $order WC order.
	 * @param string   $transaction_id Transiaction ID.
	 */
	public function add_lemonway_transaction_note( $order, $transaction_id ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$order->add_order_note(
			sprintf(
				/* Translators: %s: Transaction ID */
				__( 'Lemonway transaction ID: %s', 'lemonway' ),
				esc_html( $transaction_id )
			),
			false
		);
	}
}
