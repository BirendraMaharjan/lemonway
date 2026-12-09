<?php
/**
 * Lemonway dokan setting
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Gateway;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

/**
 * Class Settings
 *
 * Handles Lemonway settings for the WooCommerce payment gateway.
 */
class Settings {
	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'metaBox' ) );
	}

	public function metaBox() {

		$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'lemonway_payment_transactions_details',
			esc_html__( 'Lemonway Transaction Details:', 'lemonway' ),
			array( $this, 'transactionsDetails' ),
			$screen
		);
		/*
		add_meta_box(
			'lemonway_payment_transactions_pending_details',
			esc_html__( 'Lemonway Transaction Pending Details:', 'lemonway' ),
			array( $this, 'transactionsPendingDetails' ),
			$screen,
			'advanced',
			'default'
		);*/
		/*
		add_meta_box(
			'lemonway_payment_transactions_error_details',
			esc_html__( 'Lemonway Transaction Error Details:', 'lemonway' ),
			array( $this, 'transactionsErrorDetails' ),
			$screen,
			'advanced',
			'default'
		);*/
		add_meta_box(
			'lemonway_payment_settlement_details',
			esc_html__( 'Lemonway Settlement Details:', 'lemonway' ),
			array( $this, 'settlementDetails' ),
			$screen
		);
		add_meta_box(
			'lemonway_payment_refund_details',
			esc_html__( 'Lemonway Refund Details:', 'lemonway' ),
			array( $this, 'refundDetails' ),
			$screen
		);
		add_meta_box(
			'lemonway_payment_refund_settlement_details',
			esc_html__( 'Lemonway Refund Settlement Details:', 'lemonway' ),
			array( $this, 'refundSettlementDetails' ),
			$screen,
			'advanced',
			'default'
		);
		add_meta_box(
			'lemonway_details',
			esc_html__( 'Lemonway Details:', 'lemonway' ),
			array( $this, 'lemonwayDetails' ),
			$screen,
			'side',
			'default'
		);
	}

	public function transactionsDetails( $post ) {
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

	public function transactionsPendingDetails( $post ) {

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_payment_transactions_pending_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	public function transactionsErrorDetails( $post ) {

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_payment_transactions_error_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	public function settlementDetails( $post ) {

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_p2p_transaction_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	public function refundDetails( $post ) {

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

	public function refundSettlementDetails( $post ) {

		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;

		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order found.', 'lemonway' ) . '</p>';

			return;
		}

		$transaction_history = $order->get_meta( 'lemonway_payment_refund_settlement_details' );

		if ( ! empty( $transaction_history ) ) {
			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	/**
	 * Initialise Gateway Settings Form Fields.
	 */
	public function fields( $payments ) {
		$webhook_url    = Helper::getWebhookUrl();
		$webhook_secret = Helper::getWebhookSecret();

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
				'type'  => 'safe_text',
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
				'type'  => 'safe_text',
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
					__( 'Add this URL in Lemonway Dashboard → Developers → Notifications, then enable the profile-status (49, 50), wallet-status (8, 13, 52) and payment notifications: %s. Webhooks only trigger a fresh API check; they never change an order or vendor on their own.', 'lemonway' ),
					'<code>' . esc_html( $webhook_url ) . '</code>'
				),
			),
			'webhook_secret'            => array(
				'title'       => __( 'Webhook Secret', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'Optional shared secret. It is added to the URL above as ?token=... You can also define LEMONWAY_WEBHOOK_SECRET in wp-config.php (recommended). Save the settings to refresh the URL.', 'lemonway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Display Lemonway transaction link in WooCommerce admin order page.
	 *
	 * @param Object $post Order post object.
	 */
	public function lemonwayDetails( $post ) {

		// Only show to WooCommerce admins.
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- 'manage_woocommerce' is registered by WooCommerce core
			echo '<p>' . esc_html__( 'You do not have permission to view this.', 'lemonway' ) . '</p>';

			return;
		}

		// Get the order object.
		$order = is_a( $post, 'WP_Post' ) ? wc_get_order( $post->ID ) : $post;
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order not found.', 'lemonway' ) . '</p>';

			return;
		}

		// Base URL depending on test mode.
		$base_url = Helper::isTestMode() ? 'https://sb-bo.lemonway.com' : 'https://dashboard.lemonway.com';

		// Get transaction and settlement IDs.
		$transaction_id = Helper::getOrderTransactionID( $order );
		$settlement_id  = $order->get_meta( 'lemonway_p2p_transaction_id', true );

		// Transaction URL.
		if ( $transaction_id ) {
			$transaction_url = sprintf(
				'%s/santerris/transactions/%s/details',
				esc_url( $base_url ),
				esc_attr( $transaction_id )
			);

			echo '<p>' . sprintf(
				/* translators: %1$s: Transaction label, %2$s: Transaction link, %3$s: Transaction ID */
				'%1$s: <a href="%2$s" target="_blank">%3$s</a>',
				esc_html__( 'Transaction Details', 'lemonway' ),
				esc_url( $transaction_url ),
				esc_html( $transaction_id )
			) . '</p>';
		}

		// Settlement URL.
		if ( $settlement_id ) {
			$settlement_url = sprintf(
				'%s/santerris/transactions/p2p/%s/details',
				esc_url( $base_url ),
				esc_attr( $settlement_id )
			);

			echo '<p>' . sprintf(
				/* translators: %1$s: Settlement label, %2$s: Settlement link, %3$s: Settlement ID */
				'%1$s: <a href="%2$s" target="_blank">%3$s</a>',
				esc_html__( 'Settlement Details', 'lemonway' ),
				esc_url( $settlement_url ),
				esc_html( $settlement_id )
			) . '</p>';
		}
	}
}
