<?php
/**
 * Lemonway Gateway Helper
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Gateway;

use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Helper
 *
 * Provides helper methods for interacting with Lemonway payment gateway settings.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Helper {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
	}

	/**
	 * Check if the payment gateway is in test mode.
	 *
	 * @return bool Whether the gateway is in test mode.
	 *
	 * @since 1.0.0
	 */
	public static function is_test_mode() {
		$settings = static::get_settings();

		return ! empty( $settings['test_mode'] ) && 'yes' === $settings['test_mode'];
	}

	/**
	 * Get the current payment mode based on test mode setting.
	 *
	 * @return string 'sandbox' if test mode, otherwise 'live'.
	 *
	 * @since 1.0.0
	 */
	public static function get_payment_mode() {
		return self::is_test_mode() ? 'sandbox' : 'live';
	}

	/**
	 * Get the gateway ID.
	 *
	 * @return string The gateway ID.
	 *
	 * @since 1.0.0
	 */
	public static function get_gateway_id() {
		return 'lemonway-gateway';
	}

	/**
	 * Check whether the current visitor is allowed to act on an order.
	 *
	 * Access is granted to the logged-in order owner, or to any visitor who
	 * possesses the order key (used by WooCommerce guest pay links).
	 *
	 * @param WC_Order $order     Order object.
	 * @param string   $order_key Order key supplied by the client.
	 *
	 * @return bool Whether access is allowed.
	 *
	 * @since 1.0.0
	 */
	public static function verify_order_access( $order, $order_key = '' ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		$user_id = get_current_user_id();

		if ( $user_id && (int) $order->get_user_id() === (int) $user_id ) {
			return true;
		}

		$order_key = is_string( $order_key ) ? $order_key : '';

		if ( '' !== $order_key ) {
			return hash_equals( (string) $order->get_order_key(), $order_key );
		}

		return false;
	}

	public static function get_site_url() {
		$key      = self::is_test_mode() ? 'test_site_url' : 'site_url';
		$settings = static::get_settings();
		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : wp_parse_url( site_url(), PHP_URL_HOST );
	}

	public static function get_site_title() {
		$key      = self::is_test_mode() ? 'test_site_title' : 'site_title';
		$settings = static::get_settings();
		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : get_bloginfo( 'name' );
	}

	/**
	 * Get the payment gateway settings.
	 *
	 * @param string|null $key Optional. Specific setting key to retrieve.
	 *
	 * @return mixed|array|string|null The settings array or specific setting value if key provided.
	 *
	 * @since 1.0.0
	 */
	public static function get_settings( $key = null ) {
		$settings = get_option( 'woocommerce_' . static::get_gateway_id() . '_settings', array() );
		if ( $key && isset( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}

		return $settings;
	}

	/**
	 * Get the shared secret used to authenticate Lemonway webhooks.
	 *
	 * @return string Webhook secret, or an empty string when not configured.
	 *
	 * @since 1.0.0
	 */
	public static function get_webhook_secret() {
		if ( defined( 'LEMONWAY_WEBHOOK_SECRET' ) && LEMONWAY_WEBHOOK_SECRET ) {
			return (string) LEMONWAY_WEBHOOK_SECRET;
		}

		$settings = static::get_settings();

		return ! empty( $settings['webhook_secret'] ) ? (string) $settings['webhook_secret'] : '';
	}

	/**
	 * Return the webhook secret, generating and storing one when necessary.
	 *
	 * @return string Webhook secret.
	 *
	 * @since 1.0.0
	 */
	public static function ensure_webhook_secret() {
		$secret = self::get_webhook_secret();

		if ( '' !== $secret ) {
			return $secret;
		}

		$settings = self::get_settings();

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$secret                     = wp_generate_password( 48, false, false );
		$settings['webhook_secret'] = $secret;

		update_option( 'woocommerce_' . self::get_gateway_id() . '_settings', $settings, false );

		return $secret;
	}

	/**
	 * Get the public URL Lemonway should call for webhook notifications.
	 *
	 * @return string Webhook endpoint URL.
	 *
	 * @since 1.0.0
	 */
	public static function get_webhook_url() {
		return rest_url( 'lemonway/v1/webhook' );
	}

	/**
	 * Get PSU IP address based on test mode.
	 *
	 * @return string PSU IP address.
	 *
	 * @since 1.0.0
	 */
	public static function get_psu_ip_address() {
		$key      = self::is_test_mode() ? 'test_psu_ip_address' : 'psu_ip_address';
		$settings = static::get_settings();

		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/**
	 * Get Technical Account.
	 *
	 * @return string Technical Account ID.
	 *
	 * @since 1.0.0
	 */
	public static function get_technical_account_id() {
		$key      = self::is_test_mode() ? 'test_technical_account_id' : 'technical_account_id';
		$settings = static::get_settings();

		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/**
	 * Get API Key based on test mode.
	 *
	 * @return string API Key.
	 *
	 * @since 1.0.0
	 */
	public static function get_api_key() {
		$key      = self::is_test_mode() ? 'test_api_key' : 'api_key';
		$settings = static::get_settings();

		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/**
	 * Get API Endpoint based on test mode.
	 *
	 * @return string API Endpoint.
	 *
	 * @since 1.0.0
	 */
	public static function get_api_endpoint() {
		$key      = self::is_test_mode() ? 'test_api_endpoint' : 'api_endpoint';
		$settings = self::get_settings();

		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/**
	 * Get API Webkit Endpoint based on test mode.
	 *
	 * @return string API Endpoint.
	 *
	 * @since 1.0.0
	 */
	public static function get_webkit_api_endpoint() {
		return self::is_test_mode() ? 'https://sandbox-webkit.lemonway.fr' : 'https://webkit.lemonway.fr';
	}

	/**
	 * Get the key for the order's transaction ID based on test mode.
	 *
	 * @param bool|null $test_mode Optional. Whether to use test mode. Defaults to null (automatic detection).
	 *
	 * @return string The transaction ID key.
	 *
	 * @since 1.0.0
	 */
	public static function get_order_transaction_id_key( $test_mode = null ) {
		if ( null === $test_mode ) {
			$test_mode = static::is_test_mode();
		}
		return $test_mode ? 'lemonway_test_order_transaction_id' : 'lemonway_order_transaction_id';
	}

	/**
	 * Get the order's transaction ID.
	 *
	 * @param int|WC_Order $order The ID of the order or order object.
	 *
	 * @return string The order's transaction ID.
	 *
	 * @since 1.0.0
	 */
	public static function get_order_transaction_id_key_value( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return '';
		}

		return (string) $order->get_meta( static::get_order_transaction_id_key(), true );
	}

	public static function get_paypal_client_id() {
		$key      = self::is_test_mode() ? 'test_paypal_client_id' : 'paypal_client_id';
		$settings = self::get_settings();

		return ! empty( $settings[ $key ] ) ? $settings[ $key ] : '';
	}

	/**
	 * Convert a value to cents (integer format).
	 *
	 * @param float $value The value to convert.
	 *
	 * @return int The value in cents.
	 *
	 * @since 1.0.0
	 */
	public static function to_cents( $value ) {
		$value = wc_format_decimal( $value, 2 );

		return intval( round( $value * 100 ) );
	}

	/**
	 * Store transaction history on an order.
	 *
	 * @param mixed  $order    The order or order ID.
	 * @param string $meta_key Meta key.
	 * @param array  $details  Details to store.
	 *
	 * @return array
	 *
	 * @since 1.0.0
	 */
	public static function order_log( $order, string $meta_key, array $details ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof \WC_Order ) {
			return array();
		}

		$histories = $order->get_meta( $meta_key, true );
		if ( ! is_array( $histories ) ) {
			$histories = array();
		}
		$histories[] = array(
			'time' => current_time( 'mysql' ),
			'data' => $details,
		);
		$order->update_meta_data( $meta_key, $histories );
		$order->save();

		return $histories;
	}

	/**
	 * Log messages for Lemonway integration.
	 *
	 * @param mixed  $message  The message or data to log.
	 * @param string $category Optional category label for the log entry.
	 * @param string $level    Log level.
	 * @param string $source   Optional source label.
	 *
	 * @since 1.0.0
	 */
	public static function log( $message, $category = '', $level = 'debug', $source = '' ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger  = wc_get_logger();
		$context = array(
			'source' => 'lemonway' . ( ! empty( $source ) ? '-' . $source : '' ),
		);
		$entry   = is_scalar( $message ) ? (string) $message : wp_json_encode( $message );
		if ( $category ) {
			$entry = '[' . $category . '] ' . $entry;
		}

		$logger->log( $level, $entry, $context );
	}
}
