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

		if ( is_admin() ) {
			Helper::ensure_webhook_secret( Helper::MODE_LIVE );
			Helper::ensure_webhook_secret( Helper::MODE_SANDBOX );
		}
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

		$show_transaction_details = Helper::get_settings( 'show_transaction_details' );
		if ( 'yes' === $show_transaction_details ) {
			add_meta_box(
				'lemonway_payment_transactions_details',
				esc_html__( 'Lemonway Transaction Details:', 'lemonway' ),
				array( $this, 'transactions_details' ),
				$screen
			);
		}
		$show_refund_details = Helper::get_settings( 'show_refund_details' );
		if ( 'yes' === $show_refund_details ) {
			add_meta_box(
				'lemonway_payment_refund_details',
				esc_html__( 'Lemonway Refund Details:', 'lemonway' ),
				array( $this, 'refund_details' ),
				$screen
			);
		}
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
			$status = $this->get_latest_history_status( $meta_key, $transaction_history );

			if ( ! empty( $status ) ) {
				$this->render_status_summary( $status );
			}

			echo '<pre>' . esc_html( wp_json_encode( $transaction_history, JSON_PRETTY_PRINT ) ) . '</pre>';
		} else {
			echo '<p>' . esc_html__( 'No history available.', 'lemonway' ) . '</p>';
		}
	}

	/**
	 * Render a short human-readable status summary for a history entry.
	 *
	 * @param array $status Status summary data.
	 *
	 * @return void
	 */
	private function render_status_summary( $status ) {
		$parts = array();

		if ( ! empty( $status['label'] ) ) {
			$label = $status['label'];
			if ( isset( $status['code'] ) && '' !== $status['code'] ) {
				$label .= ' (' . $status['code'] . ')';
			}
			$parts[] = esc_html( $label );
		}

		if ( ! empty( $status['substatus'] ) ) {
			$parts[] = esc_html( $status['substatus'] );
		}

		if ( ! empty( $status['message'] ) ) {
			$parts[] = esc_html( $status['message'] );
		}

		if ( empty( $parts ) ) {
			return;
		}

		echo '<p><strong>' . esc_html__( 'Status:', 'lemonway' ) . '</strong> ' . wp_kses_post( implode( ' — ', $parts ) ) . '</p>';
	}

	/**
	 * Get a short human-readable status summary for the latest history entry.
	 *
	 * @param string $meta_key Meta key holding the history.
	 * @param mixed  $history  Stored history data.
	 *
	 * @return array Status summary data, or an empty array when unavailable.
	 */
	private function get_latest_history_status( $meta_key, $history ) {
		if ( ! is_array( $history ) || empty( $history ) ) {
			return array();
		}

		$entry = end( $history );
		if ( ! is_array( $entry ) ) {
			return array();
		}

		$data        = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
		$transaction = array();

		if ( isset( $data['transaction'] ) && is_array( $data['transaction'] ) ) {
			$transaction = $data['transaction'];
		} elseif ( isset( $data['transactions']['value'][0] ) && is_array( $data['transactions']['value'][0] ) ) {
			$transaction = $data['transactions']['value'][0];
		}

		$status_code = null;
		if ( isset( $transaction['status'] ) && is_numeric( $transaction['status'] ) ) {
			$status_code = (int) $transaction['status'];
		} elseif ( isset( $data['status'] ) && is_numeric( $data['status'] ) ) {
			$status_code = (int) $data['status'];
		}

		if ( null !== $status_code ) {
			$status_info = Helper::get_transaction_status( $status_code );
			$is_refund   = 'lemonway_payment_refund_details' === $meta_key;
			$labels      = $is_refund
				? array(
					Helper::STATUS_COMPLETED => __( 'Refund successful', 'lemonway' ),
					Helper::STATUS_PENDING   => __( 'Refund pending', 'lemonway' ),
					Helper::STATUS_FAILED    => __( 'Refund failed', 'lemonway' ),
					Helper::STATUS_CANCELLED => __( 'Refund cancelled', 'lemonway' ),
				)
				: array(
					Helper::STATUS_COMPLETED => __( 'Successful', 'lemonway' ),
					Helper::STATUS_PENDING   => __( 'Pending', 'lemonway' ),
					Helper::STATUS_FAILED    => __( 'Failed', 'lemonway' ),
					Helper::STATUS_CANCELLED => __( 'Cancelled', 'lemonway' ),
				);

			$message = $is_refund && Helper::STATUS_COMPLETED === $status_info['status']
				? __( 'Refund was successful.', 'lemonway' )
				: (string) $status_info['message'];

			return array(
				'label'     => $labels[ $status_info['status'] ] ?? ucfirst( (string) $status_info['status'] ),
				'code'      => (string) $status_code,
				'substatus' => isset( $transaction['substatus'] ) && is_scalar( $transaction['substatus'] ) ? trim( (string) $transaction['substatus'] ) : '',
				'message'   => $message,
			);
		}

		if ( isset( $data['status'] ) && is_string( $data['status'] ) && '' !== trim( $data['status'] ) ) {
			$refund_status = sanitize_key( $data['status'] );
			$refund_labels = array(
				'processed'  => array( __( 'Processed', 'lemonway' ), __( 'Refund was processed by Lemonway.', 'lemonway' ) ),
				'reconciled' => array( __( 'Reconciled', 'lemonway' ), __( 'Refund already existed in Lemonway and was reconciled with WooCommerce.', 'lemonway' ) ),
			);

			if ( isset( $refund_labels[ $refund_status ] ) ) {
				return array(
					'label'   => $refund_labels[ $refund_status ][0],
					'code'    => '',
					'message' => $refund_labels[ $refund_status ][1],
				);
			}
		}

		return array();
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
		$mode_label = Helper::MODE_SANDBOX === $order_mode ? __( 'Sandbox', 'lemonway' ) : __( 'Live', 'lemonway' );

		echo '<p>' . esc_html__( 'Mode:', 'lemonway' ) . ' <strong>' . esc_html( $mode_label ) . '</strong></p>';

		$transaction_id = Helper::get_order_transaction_id_key_value( $order );

		if ( $transaction_id ) {
			$transaction_url = Helper::get_transaction_details_url( $transaction_id, $order_mode, $order );

			echo '<p>' . sprintf(
				/* translators: %1$s: Transaction label, %2$s: Transaction link, %3$s: Transaction ID */
				'%1$s: <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
				esc_html__( 'Transaction Details', 'lemonway' ),
				esc_url( $transaction_url ),
				esc_html( $transaction_id )
			) . '</p>';
		}

		$refund_ids = Helper::get_order_refund_ids( $order, $order_mode );
		foreach ( $refund_ids as $refund_id ) {
			$refund_url = Helper::get_transaction_details_url( $refund_id, $order_mode, $order, true );

			echo '<p>' . sprintf(
				/* translators: %1$s: Refund label, %2$s: Refund link, %3$s: Refund ID */
				'%1$s: <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
				esc_html__( 'Refund Details', 'lemonway' ),
				esc_url( $refund_url ),
				esc_html( (string) $refund_id )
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
		);

		$fields['mode_title'] = array(
			'title' => __( 'Mode', 'lemonway' ),
			'type'  => 'title',
		);
		$fields['test_mode']  = array(
			'title'       => __( 'Sandbox Mode', 'lemonway' ),
			'label'       => __( 'Enable Sandbox Mode', 'lemonway' ),
			'type'        => 'checkbox',
			'description' => __( 'Enable to use the test/sandbox credentials and Lemonway sandbox environment. Disable to use the live/production credentials and environment.', 'lemonway' ),
			'desc_tip'    => false,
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

		$fields['enable_logging']           = array(
			'title'       => __( 'Lemonway Logging', 'lemonway' ),
			'label'       => __( 'Enable Lemonway logging', 'lemonway' ),
			'type'        => 'checkbox',
			'default'     => 'no',
			'description' => __( 'Write Lemonway payment, refund, webhook and synchronization events to WooCommerce → Status → Logs. Disable to stop plugin logging.', 'lemonway' ),
			'desc_tip'    => false,
		);
		$fields['show_transaction_details'] = array(
			'title'       => __( 'Lemonway Transaction Details', 'lemonway' ),
			'label'       => __( 'Show Lemonway transaction details on the order page', 'lemonway' ),
			'type'        => 'checkbox',
			'default'     => 'no',
			'description' => __( 'Display the Lemonway Transaction Details meta box with the data returned by Lemonway on WooCommerce order edit pages.', 'lemonway' ),
			'desc_tip'    => false,
		);
		$fields['show_refund_details']      = array(
			'title'       => __( 'Lemonway Refund Details', 'lemonway' ),
			'label'       => __( 'Show Lemonway refund details on the order page', 'lemonway' ),
			'type'        => 'checkbox',
			'default'     => 'no',
			'description' => __( 'Display the Lemonway Refund Details meta box with the data returned by Lemonway on WooCommerce order edit pages.', 'lemonway' ),
			'desc_tip'    => false,
		);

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
			'type'        => 'text',
			'description' => __( 'Required shared secret for the live webhook URL. This is the same value shown as ?token=... in the Live/Production URL above. A strong secret is generated automatically when empty. You can also define LEMONWAY_WEBHOOK_SECRET in wp-config.php (recommended).', 'lemonway' ),
			'default'     => $live_webhook_secret,
			'desc_tip'    => true,
		);
		$fields['test_webhook_secret'] = array(
			'title'       => __( 'Sandbox Webhook Secret', 'lemonway' ),
			'type'        => 'text',
			'description' => __( 'Required shared secret for the sandbox webhook URL. This is the same value shown as ?token=... in the Test/Sandbox URL above. A strong secret is generated automatically when empty. You can also define LEMONWAY_SANDBOX_WEBHOOK_SECRET in wp-config.php (recommended).', 'lemonway' ),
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
			$prefix . 'dashboard_url'        => array(
				'title'       => __( 'Dashboard URL', 'lemonway' ),
				'type'        => 'safe_text',
				'description' => __( 'Base URL of your Lemonway dashboard including the account path. Used for order transaction and refund links in this mode. Leave empty to use the default Lemonway dashboard host for this mode.', 'lemonway' ),
				'desc_tip'    => false,
			),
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
