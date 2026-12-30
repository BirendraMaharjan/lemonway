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
		Helper::ensure_webhook_secret();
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
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this.', 'lemonway' ) . '</p>';

			return;
		}

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_payment_transactions_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	/**
	 * Display refund history meta box.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @since 1.0.0
	 */
	public function refund_details( $post ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this.', 'lemonway' ) . '</p>';

			return;
		}

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_payment_refund_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	/**
	 * Display Lemonway transaction link in WooCommerce admin order page.
	 *
	 * @param WP_Post|WC_Order $post Order post object.
	 *
	 * @since 1.0.0
	 */
	public function lemonway_details( $post ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this.', 'lemonway' ) . '</p>';

			return;
		}

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order not found.', 'lemonway' ) . '</p>';

			return;
		}

		$base_url = Helper::is_test_mode() ? 'https://sb-bo.lemonway.com' : 'https://dashboard.lemonway.com';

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
		$webhook_url    = Helper::get_webhook_url();
		$webhook_secret = Helper::get_webhook_secret();

		if ( '' !== $webhook_secret ) {
			$webhook_url = add_query_arg( 'token', $webhook_secret, $webhook_url );
		}

		return array(
			'enabled'                   => array(
				'title'   => __( 'Enable/Disable', 'lemonway' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			'title'                     => array(
				'title'       => __( 'Title', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'lemonway' ),
				'default'     => __( 'Lemonway Payment', 'lemonway' ),
				'desc_tip'    => true,
			),
			'description'               => array(
				'title'       => __( 'Description', 'lemonway' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'lemonway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'instructions'              => array(
				'title'       => __( 'Instructions', 'lemonway' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'lemonway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'payments'                  => array(
				'title'       => __( 'Payments', 'lemonway' ),
				'type'        => 'multiselect',
				'description' => __( 'Select which payment methods to enable.', 'lemonway' ),
				'desc_tip'    => true,
				'default'     => array( 'card' ),
				'options'     => $payments,
				'class'       => 'wc-enhanced-select lemonway-sortable-select',
			),
			'test_mode'                 => array(
				'title' => __( 'Sandbox', 'lemonway' ),
				'label' => __( 'Enable/Disable', 'lemonway' ),
				'type'  => 'checkbox',
			),
			'live_title'                => array(
				'title' => __( 'Live/Production Lemonway Details:', 'lemonway' ),
				'type'  => 'title',
			),
			'psu_ip_address'            => array(
				'title' => __( 'PSU-IP-Address', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'api_endpoint'              => array(
				'title' => __( 'API Endpoint', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'api_key'                   => array(
				'title' => __( 'API Key', 'lemonway' ),
				'type'  => 'password',
			),
			'technical_account_id'      => array(
				'title'   => __( 'Technical Account Id', 'lemonway' ),
				'type'    => 'safe_text',
				'default' => 'MKP',
			),
			'paypal_client_id'          => array(
				'title' => __( 'Paypal client Id', 'lemonway' ),
				'type'  => 'textarea',
			),
			'site_title'                => array(
				'title' => __( 'Site Name for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'site_url'                  => array(
				'title' => __( 'Site URL for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'test_title'                => array(
				'title' => __( 'Test/Sandbox Lemonway Details:', 'lemonway' ),
				'type'  => 'title',
			),
			'test_psu_ip_address'       => array(
				'title' => __( 'PSU-IP-Address', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'test_api_endpoint'         => array(
				'title' => __( 'API Endpoint', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'test_api_key'              => array(
				'title' => __( 'API Key', 'lemonway' ),
				'type'  => 'password',
			),
			'test_technical_account_id' => array(
				'title'   => __( 'Technical Account Id', 'lemonway' ),
				'type'    => 'safe_text',
				'default' => 'MKP',
			),
			'test_paypal_client_id'     => array(
				'title' => __( 'Paypal client Id', 'lemonway' ),
				'type'  => 'textarea',
			),
			'test_site_title'           => array(
				'title' => __( 'Site Name for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'test_site_url'             => array(
				'title' => __( 'Site URL for Apple Pay', 'lemonway' ),
				'type'  => 'safe_text',
			),
			'webhook_title'             => array(
				'title'       => __( 'Webhooks', 'lemonway' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: Lemonway webhook URL (with token when configured). */
					__( 'Add this URL in Lemonway Dashboard → Developers → Notifications, then enable payment notifications: %s.', 'lemonway' ),
					'<code>' . esc_html( $webhook_url ) . '</code>'
				),
			),
			'webhook_secret'            => array(
				'title'       => __( 'Webhook Secret', 'lemonway' ),
				'type'        => 'password',
				'description' => __( 'Required shared secret. It is added to the URL above as ?token=... A strong secret is generated automatically when empty. You can also define LEMONWAY_WEBHOOK_SECRET in wp-config.php (recommended).', 'lemonway' ),
				'default'     => $webhook_secret,
				'desc_tip'    => true,
			),
		);
	}
}
