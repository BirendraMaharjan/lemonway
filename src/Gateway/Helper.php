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
 * Provides helper methods for interacting with Lemonway payment gateway settings,
 * mode configuration, order metadata, and transaction statuses.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Helper {

	const MODE_SANDBOX = 'sandbox';
	const MODE_LIVE    = 'live';

	const STATUS_COMPLETED = 'completed';
	const STATUS_PENDING   = 'pending';
	const STATUS_FAILED    = 'failed';
	const STATUS_CANCELLED = 'cancelled';

	/**
	 * Check if the payment gateway is in test/sandbox mode.
	 *
	 * @param string|bool|null $mode Optional mode to check.
	 *
	 * @return bool Whether the selected/current mode is sandbox.
	 *
	 * @since 1.0.0
	 */
	public static function is_test_mode( $mode = null ) {
		if ( null !== $mode ) {
			return self::MODE_SANDBOX === self::normalize_mode( $mode );
		}

		$settings = static::get_settings();

		return ! empty( $settings['test_mode'] ) && 'yes' === $settings['test_mode'];
	}

	/**
	 * Get the current payment mode.
	 *
	 * @return string Either sandbox or live.
	 *
	 * @since 1.0.0
	 */
	public static function get_payment_mode() {
		return self::is_test_mode() ? self::MODE_SANDBOX : self::MODE_LIVE;
	}

	/**
	 * Normalize a mode value to sandbox or live.
	 *
	 * @param string|bool|null $mode Mode, test flag, or null for current mode.
	 *
	 * @return string Either sandbox or live.
	 *
	 * @since 1.0.0
	 */
	public static function normalize_mode( $mode = null ) {
		if ( true === $mode || in_array( $mode, array( self::MODE_SANDBOX, 'test' ), true ) ) {
			return self::MODE_SANDBOX;
		}

		if ( false === $mode || self::MODE_LIVE === $mode ) {
			return self::MODE_LIVE;
		}

		return self::get_payment_mode();
	}

	/**
	 * Get endpoint configuration for a Lemonway mode.
	 *
	 * @param string|null $mode Optional mode. Defaults to current mode.
	 *
	 * @return array Mode endpoint configuration.
	 *
	 * @since 1.0.0
	 */
	public static function get_mode_config( $mode = null ) {
		$mode = self::normalize_mode( $mode );

		if ( self::MODE_SANDBOX === $mode ) {
			$config = array(
				'mode'           => self::MODE_SANDBOX,
				'auth_url'       => 'https://sandbox-api.lemonway.fr/oauth/api/v1/oauth/token',
				'webkit_url'     => 'https://sandbox-webkit.lemonway.fr',
				'dashboard_url'  => 'https://sb-bo.lemonway.com',
				'paypal_sdk_url' => 'https://www.sandbox.paypal.com/sdk/js',
			);
		} else {
			$config = array(
				'mode'           => self::MODE_LIVE,
				'auth_url'       => 'https://auth.lemonway.com/oauth/api/v1/oauth/token',
				'webkit_url'     => 'https://webkit.lemonway.fr',
				'dashboard_url'  => 'https://dashboard.lemonway.com',
				'paypal_sdk_url' => 'https://www.paypal.com/sdk/js',
			);
		}

		return apply_filters( 'lemonway_mode_config', $config, $mode );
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
	 * Get all supported payment method options.
	 *
	 * @return array<string, string> Method key => label.
	 */
	public static function get_payment_method_options() {
		return array(
			'card'      => __( 'Card', 'lemonway' ),
			'paypal'    => __( 'PayPal', 'lemonway' ),
			'paybybank' => __( 'Pay By Bank Transfer', 'lemonway' ),
			'applepay'  => __( 'Apple Pay', 'lemonway' ),
		);
	}

	/**
	 * Get enabled payment methods in the saved display order.
	 *
	 * @return string[] Ordered method keys.
	 */
	public static function get_saved_payment_methods() {
		$saved   = self::get_settings( 'payments' );
		$valid   = array_keys( self::get_payment_method_options() );
		$methods = array();

		if ( ! is_array( $saved ) ) {
			return $methods;
		}

		foreach ( $saved as $method ) {
			$method = sanitize_key( (string) $method );

			if ( in_array( $method, $valid, true ) && ! in_array( $method, $methods, true ) ) {
				$methods[] = $method;
			}
		}

		return $methods;
	}

	/**
	 * Get payment methods in order, optionally including disabled methods.
	 *
	 * @param bool $include_disabled Include methods not currently enabled.
	 *
	 * @return string[] Ordered method keys.
	 */
	public static function get_ordered_payment_methods( $include_disabled = false ) {
		$methods = self::get_saved_payment_methods();

		if ( $include_disabled ) {
			$methods = array_merge( $methods, array_diff( array_keys( self::get_payment_method_options() ), $methods ) );
		}

		return $methods;
	}

	/**
	 * Get enabled payment methods in display order for checkout.
	 *
	 * @return string[] Ordered method keys.
	 */
	public static function get_checkout_payment_methods() {
		return self::get_saved_payment_methods();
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

	/**
	 * Get mode-specific site URL.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string Site URL.
	 */
	public static function get_site_url( $mode = null ) {
		$value = self::get_mode_setting( 'site_url', $mode );

		return '' !== $value ? $value : wp_parse_url( site_url(), PHP_URL_HOST );
	}

	/**
	 * Get mode-specific site title.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string Site title.
	 */
	public static function get_site_title( $mode = null ) {
		$value = self::get_mode_setting( 'site_title', $mode );

		return '' !== $value ? $value : get_bloginfo( 'name' );
	}

	/**
	 * Get the payment gateway settings.
	 *
	 * @param string|null $key Optional. Specific setting key to retrieve.
	 *
	 * @return mixed Settings array or setting value, or null if key is missing.
	 *
	 * @since 1.0.0
	 */
	public static function get_settings( $key = null ) {
		$settings = get_option( 'woocommerce_' . static::get_gateway_id() . '_settings', array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( null !== $key ) {
			return array_key_exists( $key, $settings ) ? $settings[ $key ] : null;
		}

		return $settings;
	}

	/**
	 * Get a setting value for a specific mode.
	 *
	 * Live keys are unprefixed; sandbox keys use the test_ prefix.
	 *
	 * @param string      $key     Base setting key.
	 * @param string|null $mode    Optional mode.
	 * @param mixed       $fallback Default value when not configured.
	 *
	 * @return mixed Setting value.
	 */
	public static function get_mode_setting( $key, $mode = null, $fallback = '' ) {
		$mode     = self::normalize_mode( $mode );
		$settings = self::get_settings();
		$key      = ( self::MODE_SANDBOX === $mode ? 'test_' : '' ) . $key;

		return isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $fallback;
	}

	/**
	 * Get the mode used for an order.
	 *
	 * Orders keep their original mode so switching the store between sandbox
	 * and live does not break status checks or refunds for existing orders.
	 *
	 * @param WC_Order $order Order object.
	 *
	 * @return string Either sandbox or live.
	 */
	public static function get_order_payment_mode( $order ) {
		if ( $order instanceof WC_Order ) {
			$mode = $order->get_meta( 'lemonway_payment_mode', true );

			if ( in_array( $mode, array( self::MODE_SANDBOX, self::MODE_LIVE ), true ) ) {
				return $mode;
			}

			$has_test = '' !== (string) $order->get_meta( 'lemonway_test_order_transaction_id', true );
			$has_live = '' !== (string) $order->get_meta( 'lemonway_order_transaction_id', true );

			if ( $has_test && ! $has_live ) {
				return self::MODE_SANDBOX;
			}

			if ( $has_live && ! $has_test ) {
				return self::MODE_LIVE;
			}
		}

		return self::get_payment_mode();
	}

	/**
	 * Get the shared secret used to authenticate Lemonway webhooks for a mode.
	 *
	 * @param string|null $mode Optional mode. Defaults to live.
	 *
	 * @return string Webhook secret, or an empty string when not configured.
	 *
	 * @since 1.0.0
	 */
	public static function get_webhook_secret( $mode = self::MODE_LIVE ) {
		$mode = self::normalize_mode( $mode );

		if ( self::MODE_SANDBOX === $mode ) {
			if ( defined( 'LEMONWAY_SANDBOX_WEBHOOK_SECRET' ) && LEMONWAY_SANDBOX_WEBHOOK_SECRET ) {
				return (string) LEMONWAY_SANDBOX_WEBHOOK_SECRET;
			}

			$settings = static::get_settings();

			return ! empty( $settings['test_webhook_secret'] ) ? (string) $settings['test_webhook_secret'] : '';
		}

		if ( defined( 'LEMONWAY_WEBHOOK_SECRET' ) && LEMONWAY_WEBHOOK_SECRET ) {
			return (string) LEMONWAY_WEBHOOK_SECRET;
		}

		$settings = static::get_settings();

		return ! empty( $settings['webhook_secret'] ) ? (string) $settings['webhook_secret'] : '';
	}

	/**
	 * Return the webhook secret for a mode, generating and storing one when necessary.
	 *
	 * @param string|null $mode Optional mode. Defaults to live.
	 *
	 * @return string Webhook secret.
	 *
	 * @since 1.0.0
	 */
	public static function ensure_webhook_secret( $mode = self::MODE_LIVE ) {
		$mode   = self::normalize_mode( $mode );
		$secret = self::get_webhook_secret( $mode );

		if ( '' !== $secret ) {
			return $secret;
		}

		$settings = self::get_settings();

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$secret = wp_generate_password( 48, false, false );

		if ( self::MODE_SANDBOX === $mode ) {
			$settings['test_webhook_secret'] = $secret;
		} else {
			$settings['webhook_secret'] = $secret;
		}

		update_option( 'woocommerce_' . self::get_gateway_id() . '_settings', $settings, false );

		return $secret;
	}

	/**
	 * Get the public URL Lemonway should call for webhook notifications.
	 *
	 * @param string|null $mode Optional mode. Defaults to live.
	 *
	 * @return string Webhook endpoint URL.
	 *
	 * @since 1.0.0
	 */
	public static function get_webhook_url( $mode = self::MODE_LIVE ) {
		$mode  = self::normalize_mode( $mode );
		$route = self::MODE_SANDBOX === $mode ? 'lemonway/v1/webhook/sandbox' : 'lemonway/v1/webhook';

		return rest_url( $route );
	}

	/**
	 * Get PSU IP address based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string PSU IP address.
	 *
	 * @since 1.0.0
	 */
	public static function get_psu_ip_address( $mode = null ) {
		return (string) self::get_mode_setting( 'psu_ip_address', $mode );
	}

	/**
	 * Get Technical Account based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string Technical Account ID.
	 *
	 * @since 1.0.0
	 */
	public static function get_technical_account_id( $mode = null ) {
		return (string) self::get_mode_setting( 'technical_account_id', $mode );
	}

	/**
	 * Get API Key based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string API Key.
	 *
	 * @since 1.0.0
	 */
	public static function get_api_key( $mode = null ) {
		return (string) self::get_mode_setting( 'api_key', $mode );
	}

	/**
	 * Get API Endpoint based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string API Endpoint.
	 *
	 * @since 1.0.0
	 */
	public static function get_api_endpoint( $mode = null ) {
		return (string) self::get_mode_setting( 'api_endpoint', $mode );
	}

	/**
	 * Get API Webkit Endpoint based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string Webkit endpoint.
	 *
	 * @since 1.0.0
	 */
	public static function get_webkit_api_endpoint( $mode = null ) {
		$config = self::get_mode_config( $mode );

		return $config['webkit_url'];
	}

	/**
	 * Get the Lemonway dashboard URL for a mode.
	 *
	 * Uses the configured dashboard URL (including any account path) when set,
	 * otherwise falls back to the default Lemonway dashboard host for the mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string Dashboard URL.
	 */
	public static function get_dashboard_url( $mode = null ) {
		$mode          = self::normalize_mode( $mode );
		$config        = self::get_mode_config( $mode );
		$default       = untrailingslashit( $config['dashboard_url'] );
		$configured    = self::get_mode_setting( 'dashboard_url', $mode );
		$configured    = is_scalar( $configured ) ? trim( (string) $configured ) : '';
		$dashboard_url = $default;

		if ( '' !== $configured ) {
			if ( preg_match( '#^https?://#i', $configured ) ) {
				$configured_url = untrailingslashit( esc_url_raw( $configured, array( 'http', 'https' ) ) );
			} else {
				$configured_url = untrailingslashit( esc_url_raw( trailingslashit( $default ) . ltrim( $configured, '/' ), array( 'http', 'https' ) ) );
			}

			if ( '' !== $configured_url ) {
				$dashboard_url = $configured_url;
			}
		}

		/**
		 * Filter the Lemonway dashboard base URL for a mode.
		 *
		 * @param string $dashboard_url Dashboard base URL.
		 * @param string $mode          Lemonway mode.
		 *
		 * @since 1.0.0
		 */
		return (string) apply_filters( 'lemonway_dashboard_url', $dashboard_url, $mode );
	}

	/**
	 * Build the Lemonway dashboard URL for a transaction or refund.
	 *
	 * @param string|int    $transaction_id Lemonway transaction or refund ID.
	 * @param string|null   $mode          Optional payment mode.
	 * @param WC_Order|null $order       Optional order for dashboard URL filters.
	 * @param bool          $is_refund      Whether the ID is a refund transaction.
	 *
	 * @return string Transaction details URL, or an empty string when unavailable.
	 *
	 * @since 1.0.0
	 */
	public static function get_transaction_details_url( $transaction_id, $mode = null, $order = null, $is_refund = false ) {
		if ( ! is_scalar( $transaction_id ) || '' === trim( (string) $transaction_id ) ) {
			return '';
		}

		$transaction_id  = trim( (string) $transaction_id );
		$transaction_url = sprintf(
			'%s/transactions/%s/details',
			untrailingslashit( self::get_dashboard_url( $mode ) ),
			rawurlencode( $transaction_id )
		);

		if ( $is_refund ) {
			/**
			 * Filter the Lemonway dashboard refund transaction details URL.
			 *
			 * @param string        $transaction_url Refund details URL.
			 * @param WC_Order|null $order           Order object when available.
			 * @param string        $transaction_id  Lemonway refund transaction ID.
			 *
			 * @since 1.0.0
			 */
			return (string) apply_filters( 'lemonway_refund_dashboard_url', $transaction_url, $order, $transaction_id );
		}

		/**
		 * Filter the Lemonway dashboard transaction details URL.
		 *
		 * @param string        $transaction_url Transaction details URL.
		 * @param WC_Order|null $order           Order object when available.
		 * @param string        $transaction_id  Lemonway transaction ID.
		 *
		 * @since 1.0.0
		 */
		return (string) apply_filters( 'lemonway_transaction_dashboard_url', $transaction_url, $order, $transaction_id );
	}

	/**
	 * Build a safe HTML link to a Lemonway transaction or refund.
	 *
	 * @param string|int    $transaction_id Lemonway transaction or refund ID.
	 * @param string|null   $mode          Optional payment mode.
	 * @param WC_Order|null $order       Optional order for dashboard URL filters.
	 * @param bool          $is_refund      Whether the ID is a refund transaction.
	 *
	 * @return string HTML link, or the escaped ID when no URL is available.
	 *
	 * @since 1.0.0
	 */
	public static function get_transaction_link( $transaction_id, $mode = null, $order = null, $is_refund = false ) {
		$transaction_id = is_scalar( $transaction_id ) ? trim( (string) $transaction_id ) : '';

		if ( '' === $transaction_id ) {
			return '';
		}

		$url = self::get_transaction_details_url( $transaction_id, $mode, $order, $is_refund );

		if ( '' === $url ) {
			return esc_html( $transaction_id );
		}

		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $url ),
			esc_html( $transaction_id )
		);
	}

	/**
	 * Get the key for the order's transaction ID based on mode.
	 *
	 * @param bool|string|null $test_mode Optional mode or legacy test flag.
	 *
	 * @return string The transaction ID key.
	 *
	 * @since 1.0.0
	 */
	public static function get_order_transaction_id_key( $test_mode = null ) {
		return self::MODE_SANDBOX === self::normalize_mode( $test_mode )
			? 'lemonway_test_order_transaction_id'
			: 'lemonway_order_transaction_id';
	}

	/**
	 * Get the order's Lemonway transaction ID.
	 *
	 * Uses the order's stored mode first and falls back to both legacy keys.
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

		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		$mode = self::get_order_payment_mode( $order );
		$id   = (string) $order->get_meta( self::get_order_transaction_id_key( $mode ), true );

		if ( '' !== $id ) {
			return $id;
		}

		foreach ( array( self::MODE_SANDBOX, self::MODE_LIVE ) as $fallback_mode ) {
			$key = self::get_order_transaction_id_key( $fallback_mode );
			if ( $key === self::get_order_transaction_id_key( $mode ) ) {
				continue;
			}

			$fallback_id = (string) $order->get_meta( $key, true );
			if ( '' !== $fallback_id ) {
				return $fallback_id;
			}
		}

		return '';
	}

	/**
	 * Get the meta key for Lemonway refund transaction IDs based on mode.
	 *
	 * @param bool|string|null $test_mode Optional mode or legacy test flag.
	 *
	 * @return string The refund ID meta key.
	 *
	 * @since 1.0.0
	 */
	public static function get_order_refund_ids_key( $test_mode = null ) {
		return self::MODE_SANDBOX === self::normalize_mode( $test_mode )
			? 'lemonway_test_order_refund_id'
			: 'lemonway_order_refund_id';
	}

	/**
	 * Get Lemonway refund transaction IDs stored for an order.
	 *
	 * @param int|WC_Order $order Order ID or order object.
	 * @param string|null  $mode  Optional mode.
	 *
	 * @return string[] Refund transaction IDs.
	 *
	 * @since 1.0.0
	 */
	public static function get_order_refund_ids( $order, $mode = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$refund_ids = array();
		$keys       = array( self::get_order_refund_ids_key( self::MODE_SANDBOX ), self::get_order_refund_ids_key( self::MODE_LIVE ) );

		if ( null !== $mode ) {
			$keys = array( self::get_order_refund_ids_key( $mode ) );
		}

		foreach ( $keys as $key ) {
			$stored_ids = $order->get_meta( $key, true );

			if ( is_scalar( $stored_ids ) && '' !== trim( (string) $stored_ids ) ) {
				$stored_ids = array( $stored_ids );
			}

			if ( ! is_array( $stored_ids ) ) {
				continue;
			}

			foreach ( $stored_ids as $stored_id ) {
				if ( is_scalar( $stored_id ) && '' !== trim( (string) $stored_id ) ) {
					$refund_ids[] = trim( (string) $stored_id );
				}
			}
		}

		$history = $order->get_meta( 'lemonway_payment_refund_details', true );
		if ( is_array( $history ) ) {
			foreach ( $history as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}

				$candidates = array();
				if ( isset( $entry['refund_id'] ) ) {
					$candidates[] = $entry['refund_id'];
				}
				if ( isset( $entry['transaction']['id'] ) ) {
					$candidates[] = $entry['transaction']['id'];
				}
				if ( isset( $entry['data'] ) && is_array( $entry['data'] ) ) {
					if ( isset( $entry['data']['refund_id'] ) ) {
						$candidates[] = $entry['data']['refund_id'];
					}
					if ( isset( $entry['data']['transaction']['id'] ) ) {
						$candidates[] = $entry['data']['transaction']['id'];
					}
					if ( isset( $entry['data']['api_response']['transaction']['id'] ) ) {
						$candidates[] = $entry['data']['api_response']['transaction']['id'];
					}
				}

				foreach ( $candidates as $candidate ) {
					if ( is_scalar( $candidate ) && '' !== trim( (string) $candidate ) ) {
						$refund_ids[] = trim( (string) $candidate );
					}
				}
			}
		}

		return array_values( array_unique( $refund_ids ) );
	}

	/**
	 * Add a Lemonway refund transaction ID to an order.
	 *
	 * The order must be saved by the caller after updating the metadata.
	 *
	 * @param int|WC_Order $order     Order ID or order object.
	 * @param string|int   $refund_id Lemonway refund transaction ID.
	 * @param string|null  $mode      Optional mode.
	 *
	 * @return string[] Refund transaction IDs for the selected mode.
	 *
	 * @since 1.0.0
	 */
	public static function add_order_refund_id( $order, $refund_id, $mode = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof WC_Order || ! is_scalar( $refund_id ) || '' === trim( (string) $refund_id ) ) {
			return array();
		}

		if ( null === $mode ) {
			$mode = self::get_order_payment_mode( $order );
		}

		$key        = self::get_order_refund_ids_key( $mode );
		$stored_ids = $order->get_meta( $key, true );

		if ( is_scalar( $stored_ids ) && '' !== trim( (string) $stored_ids ) ) {
			$stored_ids = array( $stored_ids );
		}

		if ( ! is_array( $stored_ids ) ) {
			$stored_ids = array();
		}

		$normalized_ids = array();
		foreach ( $stored_ids as $stored_id ) {
			if ( is_scalar( $stored_id ) && '' !== trim( (string) $stored_id ) ) {
				$normalized_ids[] = trim( (string) $stored_id );
			}
		}

		$refund_id = trim( (string) $refund_id );
		if ( ! in_array( $refund_id, $normalized_ids, true ) ) {
			$normalized_ids[] = $refund_id;
			$order->update_meta_data( $key, $normalized_ids );
		}

		return $normalized_ids;
	}

	/**
	 * Get PayPal client ID based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string PayPal client ID.
	 */
	public static function get_paypal_client_id( $mode = null ) {
		return (string) self::get_mode_setting( 'paypal_client_id', $mode );
	}

	/**
	 * Get PayPal merchant ID based on mode.
	 *
	 * @param string|null $mode Optional mode.
	 *
	 * @return string PayPal merchant ID.
	 */
	public static function get_paypal_merchant_id( $mode = null ) {
		return (string) self::get_mode_setting( 'paypal_merchant_id', $mode );
	}

	/**
	 * Map a Lemonway transaction status code to a normalized payment state.
	 *
	 * @return array<int, array<string, mixed>> Status map.
	 */
	public static function get_transaction_status_map() {
		return array(
			0  => array(
				'status'       => self::STATUS_COMPLETED,
				'order_status' => null,
				'message'      => __( 'Payment has been successful!', 'lemonway' ),
			),
			3  => array(
				'status'       => self::STATUS_FAILED,
				'order_status' => 'failed',
				'message'      => __( 'Payment failed due to a Lemonway error.', 'lemonway' ),
			),
			4  => array(
				'status'       => self::STATUS_PENDING,
				'order_status' => 'on-hold',
				'message'      => __( 'Your payment is pending. Please wait for confirmation.', 'lemonway' ),
			),
			6  => array(
				'status'       => self::STATUS_FAILED,
				'order_status' => 'failed',
				'message'      => __( 'Payment has failed due to PSP error.', 'lemonway' ),
			),
			7  => array(
				'status'       => self::STATUS_CANCELLED,
				'order_status' => 'cancelled',
				'message'      => __( 'Payment was cancelled by customer.', 'lemonway' ),
			),
			16 => array(
				'status'       => self::STATUS_PENDING,
				'order_status' => 'on-hold',
				'message'      => __( 'Payment validation is pending. Please wait for confirmation.', 'lemonway' ),
			),
		);
	}

	/**
	 * Get normalized status information for a Lemonway status code.
	 *
	 * @param int|string $code Lemonway transaction status code.
	 *
	 * @return array{status:string, order_status:string|null, message:string}
	 */
	public static function get_transaction_status( $code ) {
		$map  = self::get_transaction_status_map();
		$code = (int) $code;

		if ( isset( $map[ $code ] ) ) {
			return $map[ $code ];
		}

		return array(
			'status'       => self::STATUS_FAILED,
			'order_status' => 'failed',
			'message'      => __( 'Payment failed due to unknown status.', 'lemonway' ),
		);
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
	 * Check whether Lemonway logging is enabled.
	 *
	 * Logging is disabled by default unless the admin enables it or a filter turns it on.
	 *
	 * @return bool Whether logging is enabled.
	 *
	 * @since 1.0.0
	 */
	public static function is_logging_enabled() {
		$setting = self::get_settings( 'enable_logging' );
		$enabled = 'yes' === $setting;

		/**
		 * Filter whether Lemonway logging is enabled.
		 *
		 * @param bool $enabled Whether logging is enabled.
		 *
		 * @since 1.0.0
		 */
		return (bool) apply_filters( 'lemonway_logging_enabled', $enabled );
	}

	/**
	 * Normalize a value for safe, readable JSON logging.
	 *
	 * @param mixed $value Value to normalize.
	 * @param int   $depth Current recursion depth.
	 *
	 * @return mixed Normalized value.
	 *
	 * @since 1.0.0
	 */
	private static function normalize_log_data( $value, $depth = 0 ) {
		if ( is_wp_error( $value ) ) {
			return array(
				'code'    => $value->get_error_code(),
				'message' => $value->get_error_message(),
				'data'    => self::normalize_log_data( $value->get_error_data(), $depth + 1 ),
			);
		}

		if ( is_array( $value ) ) {
			if ( $depth > 6 ) {
				return '[max depth reached]';
			}

			$normalized = array();
			foreach ( $value as $key => $item ) {
				$normalized[ $key ] = self::normalize_log_data( $item, $depth + 1 );
			}

			return $normalized;
		}

		if ( is_object( $value ) ) {
			if ( $value instanceof \JsonSerializable ) {
				return self::normalize_log_data( $value->jsonSerialize(), $depth + 1 );
			}

			if ( method_exists( $value, '__toString' ) ) {
				return (string) $value;
			}

			return self::normalize_log_data( get_object_vars( $value ), $depth + 1 );
		}

		if ( is_scalar( $value ) || null === $value ) {
			return $value;
		}

		return (string) $value;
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
		if ( ! self::is_logging_enabled() || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger     = wc_get_logger();
		$context    = array(
			'source' => 'lemonway' . ( ! empty( $source ) ? '-' . $source : '' ),
		);
		$normalized = is_scalar( $message ) ? (string) $message : self::normalize_log_data( $message );
		$entry      = is_scalar( $normalized ) ? (string) $normalized : wp_json_encode( $normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( $category ) {
			$entry = '[' . $category . '] ' . $entry;
		}

		$logger->log( $level, $entry, $context );
	}
}
