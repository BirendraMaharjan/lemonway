<?php
/**
 * Lemonway gateway settings
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 *
 * Handles Lemonway settings for the WooCommerce payment gateway.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Settings {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		Helper::ensure_webhook_secret( Helper::MODE_LIVE );
		Helper::ensure_webhook_secret( Helper::MODE_SANDBOX );
	}

	/**
	 * Register admin meta boxes for order pages.
	 *
	 * @since 1.0.0
	 */
	public function meta_box() {
		$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'lemonway_payment_transactions_details',
			esc_html__( 'Lemonway Transaction Details:', 'lemonway' ),
			array( $this, 'transactions_details' ),
			$screen
		);
		add_meta_box(
			'lemonway_payment_refund_details',
			esc_html__( 'Lemonway Refund Details:', 'lemonway' ),
			array( $this, 'refund_details' ),
			$screen
		);
		add_meta_box(
			'lemonway_details',
			esc_html__( 'Lemonway Details:', 'lemonway' ),
			array( $this, 'lemonway_details' ),
			$screen,
			'side',
			'default'
		);
	}

	/**
	 * Display transaction history meta box.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @since 1.0.0
	 */
	public function transactions_details( $post ) {
		$this->render_history_meta_box( $post, 'lemonway_payment_transactions_details' );
	}

	/**
	 * Display refund history meta box.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @since 1.0.0
	 */
	public function refund_details( $post ) {
		$this->render_history_meta_box( $post, 'lemonway_payment_refund_details' );
	}

	/**
	 * Render a stored Lemonway history meta box.
	 *
	 * @param WP_Post|WC_Order $post     Order post object.
	 * @param string           $meta_key Meta key holding the history.
	 *
	 * @return void
	 */
	private function render_history_meta_box( $post, $meta_key ) {
		$order = $this->get_order_for_meta_box( $post );

		if ( ! $order ) {
			return;
		}

		$transaction_history = $order->get_meta( $meta_key );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	/**
	 * Validate the current admin user and resolve the order for a meta box.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @return WC_Order|null Order when available and allowed, otherwise null.
	 */
	private function get_order_for_meta_box( $post ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this.', 'lemonway' ) . '</p>';

			return null;
		}

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order instanceof \WC_Order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return null;
		}

		return $order;
	}

	/**
	 * Display Lemonway transaction link in WooCommerce admin order page.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @since 1.0.0
	 */
	public function lemonway_details( $post ) {
		$order = $this->get_order_for_meta_box( $post );

		if ( ! $order ) {
			return;
		}

		$order_mode = Helper::get_order_payment_mode( $order );
		$base_url   = Helper::get_dashboard_url( $order_mode );
		$mode_label = Helper::MODE_SANDBOX === $order_mode ? __( 'Sandbox', 'lemonway' ) : __( 'Live', 'lemonway' );

		echo '<p>' . esc_html__( 'Mode:', 'lemonway' ) . ' <strong>' . esc_html( $mode_label ) . '</strong></p>';

		$transaction_id = Helper::get_order_transaction_id_key_value( $order );

		if ( $transaction_id ) {
			$transaction_url = sprintf(
				'%s/transactions/%s/details',
				untrailingslashit( $base_url ),
				rawurlencode( (string) $transaction_id )
			);

			/**
			 * Filter the Lemonway dashboard transaction details URL.
			 *
			 * @param string   $transaction_url Transaction details URL.
			 * @param WC_Order $order           Order object.
			 * @param string   $transaction_id  Lemonway transaction ID.
			 *
			 * @since 1.0.0
			 */
			$transaction_url = apply_filters( 'lemonway_transaction_dashboard_url', $transaction_url, $order, $transaction_id );

			echo '<p>' . sprintf(
				/* translators: %1$s: Transaction label, %2$s: Transaction link, %3$s: Transaction ID */
				'%1$s: <a href="%2$s" target="_blank">%3$s</a>',
				esc_html__( 'Transaction Details', 'lemonway' ),
				esc_url( $transaction_url ),
				esc_html( $transaction_id )
			) . '</p>';
		}
	}

	/**
	 * Initialise Gateway Settings Form Fields.
	 *
	 * @param array $payments Available payment methods.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	public function fields( $payments ) {
		$live_webhook_secret    = Helper::get_webhook_secret( Helper::MODE_LIVE );
		$sandbox_webhook_secret = Helper::get_webhook_secret( Helper::MODE_SANDBOX );
		$live_webhook_url       = $this->get_webhook_url_with_token( Helper::MODE_LIVE );
		$sandbox_webhook_url    = $this->get_webhook_url_with_token( Helper::MODE_SANDBOX );

		$fields = array(
			'enabled'      => array(
				'title'   => __( 'Enable/Disable', 'lemonway' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Title', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'lemonway' ),
				'default'     => __( 'Lemonway Payment', 'lemonway' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Description', 'lemonway' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'lemonway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'instructions' => array(
				'title'       => __( 'Instructions', 'lemonway' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'lemonway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'payments'     => array(
				'title'       => __( 'Payments', 'lemonway' ),
				'type'        => 'lemonway_sortable_checkboxes',
				'description' => __( 'Select enabled payment methods. Drag to reorder how they appear at checkout.', 'lemonway' ),
				'desc_tip'    => false,
				'default'     => array( 'card' ),
				'options'     => $payments,
			),
			'test_mode'    => array(
				'title'       => __( 'Sandbox Mode', 'lemonway' ),
				'label'       => __( 'Enable Sandbox Mode', 'lemonway' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable to use the test/sandbox credentials and Lemonway sandbox environment. Disable to use the live/production credentials and environment.', 'lemonway' ),
				'desc_tip'    => false,
			),
		);

		$fields['live_title'] = array(
			'title' => __( 'Live/Production Lemonway Details:', 'lemonway' ),
			'type'  => 'title',
		);
		$fields               = array_merge( $fields, $this->mode_fields() );

		$fields['test_title'] = array(
			'title' => __( 'Test/Sandbox Lemonway Details:', 'lemonway' ),
			'type'  => 'title',
		);
		$fields               = array_merge( $fields, $this->mode_fields( 'test_' ) );

		$fields['webhook_title']       = array(
			'title'       => __( 'Webhooks', 'lemonway' ),
			'type'        => 'title',
			'description' => sprintf(
				/* translators: %1$s: Live webhook URL, %2$s: Sandbox webhook URL. */
				__( 'Add the matching URL in Lemonway Dashboard → Developers → Notifications, then enable payment notifications.<br><strong>Live/Production:</strong> %1$s<br><strong>Test/Sandbox:</strong> %2$s', 'lemonway' ),
				'<code>' . esc_html( $live_webhook_url ) . '</code>',
				'<code>' . esc_html( $sandbox_webhook_url ) . '</code>'
			),
		);
		$fields['webhook_secret']      = array(
			'title'       => __( 'Live Webhook Secret', 'lemonway' ),
			'type'        => 'password',
			'description' => __( 'Required shared secret for the live webhook URL. It is added to the URL above as ?token=... A strong secret is generated automatically when empty. You can also define LEMONWAY_WEBHOOK_SECRET in wp-config.php (recommended).', 'lemonway' ),
			'default'     => $live_webhook_secret,
			'desc_tip'    => true,
		);
		$fields['test_webhook_secret'] = array(
			'title'       => __( 'Sandbox Webhook Secret', 'lemonway' ),
			'type'        => 'password',
			'description' => __( 'Required shared secret for the sandbox webhook URL. It is added to the URL above as ?token=... A strong secret is generated automatically when empty. You can also define LEMONWAY_SANDBOX_WEBHOOK_SECRET in wp-config.php (recommended).', 'lemonway' ),
			'default'     => $sandbox_webhook_secret,
			'desc_tip'    => true,
		);

		return $fields;
	}

	/**
	 * Build the webhook URL for a mode with its token query argument.
	 *
	 * @param string $mode Payment mode.
	 *
	 * @return string Webhook URL including token when configured.
	 */
	private function get_webhook_url_with_token( $mode ) {
		$webhook_url    = Helper::get_webhook_url( $mode );
		$webhook_secret = Helper::get_webhook_secret( $mode );

		if ( '' !== $webhook_secret ) {
			$webhook_url = add_query_arg( 'token', $webhook_secret, $webhook_url );
		}

		return $webhook_url;
	}

	/**
	 * Build the shared credential fields for a mode.
	 *
	 * @param string $prefix Setting key prefix: empty for live, test_ for sandbox.
	 *
	 * @return array
	 */
	private function mode_fields( $prefix = '' ) {
		return array(
			$prefix . 'psu_ip_address'       => array(
				'title' => __( 'PSU-IP-Address', 'lemonway' ),
				'type'  => 'safe_text',
			),
			$prefix . 'api_endpoint'         => array(
				'title' => __( 'API Endpoint', 'lemonway' ),
				'type'  => 'safe_text',
			),
			$prefix . 'api_key'              => array(
				'title' => __( 'API Key', 'lemonway' ),
				'type'  => 'password',
			),
			$prefix . 'technical_account_id' => array(
				'title' => __( 'Technical Account Id', 'lemonway' ),
				'type'  => 'safe_text',
			),
			$prefix . 'paypal_client_id'     => array(
				'title'       => __( 'PayPal Client ID', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'PayPal Client ID supplied for this mode.', 'lemonway' ),
				'desc_tip'    => true,
			),
			$prefix . 'paypal_merchant_id'   => array(
				'title'       => __( 'PayPal Merchant ID', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'PayPal Merchant ID supplied for this mode. Leave empty to omit merchant-id from the PayPal SDK URL.', 'lemonway' ),
				'desc_tip'    => true,
			),
			$prefix . 'site_title'           => array(
				'title' => __( 'Site Name for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
			$prefix . 'site_url'             => array(
				'title' => __( 'Site URL for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
		);
	}
}
