<?php
/**
 * Admin module.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway\Admin;

use Lemonway\Gateway\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin
 *
 * Handles admin-side initialization: settings page link and meta boxes.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
final class Admin {

	/**
	 * Initialize the admin module.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'plugin_action_links_' . plugin_basename( LEMONWAY_FILE ), array( $this, 'add_settings_link' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
	}

	/**
	 * Enqueue the sortable payment-method UI on the gateway settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 *
	 * @return void
	 */
	public function enqueue_settings_assets( $hook_suffix ): void {
		if ( 'woocommerce_page_wc-settings' !== $hook_suffix ) {
			return;
		}

		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';

		if ( Helper::get_gateway_id() !== $section ) {
			return;
		}

		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_add_inline_script( 'jquery-ui-sortable', $this->get_settings_inline_script() );

		wp_register_style( 'lemonway-admin-settings', false, array(), '1.0.0' );
		wp_enqueue_style( 'lemonway-admin-settings' );
		wp_add_inline_style( 'lemonway-admin-settings', $this->get_settings_inline_style() );

		// Check Lemonway configuration and show admin notice
		$this->check_lemonway_configuration();
	}

	/**
	 * Check Lemonway configuration and display admin notice.
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	private function check_lemonway_configuration(): void {
		$notice = null;

		$technical_account_id = Helper::get_settings( 'technical_account_id' );
		$mode                 = Helper::get_settings( 'mode' );
		$dashboard_url        = Helper::get_settings( 'dashboard_url' );

		$mode_setting = Helper::get_mode_setting( 'technical_account_id' );

		// Build a detailed message about what's missing
		$missing_parts = array();

		// Check technical_account_id
		if ( '' === $mode_setting ) {
			$missing_parts[] = __( 'Technical Account ID', 'lemonway' );
		}

		// Check dashboard_url
		if ( '' === $dashboard_url ) {
			$missing_parts[] = __( 'Dashboard URL', 'lemonway' );
		}

		if ( ! empty( $missing_parts ) ) {
			$notice = sprintf(
				// Translators: %s: comma-separated list of missing fields
				__( 'Lemonway is not properly configured. The following required fields are missing: %s. Please complete the setup in WooCommerce → Settings → Lemonway Payment gateway.', 'lemonway' ),
				implode( ', ', $missing_parts )
			);
		} else {
			$notice = null;
		}

		if ( $notice ) {
			add_action(
				'admin_notices',
				function () use ( $notice ) {
					wc_add_notice( $notice, 'error' );
				}
			);
		}
	}

	/**
	 * Build inline JavaScript for the gateway settings screen.
	 *
	 * Enables payment-method sorting and shows only the credential fields
	 * belonging to the currently selected mode.
	 *
	 * @return string Inline JavaScript.
	 */
	private function get_settings_inline_script(): string {
		$script = <<<'JS'
jQuery( function ( $ ) {
	var fieldPrefix = 'woocommerce_lemonway-gateway_';
	var liveFields = [
		'live_title',
		'dashboard_url',
		'psu_ip_address',
		'api_endpoint',
		'api_key',
		'technical_account_id',
		'paypal_client_id',
		'paypal_merchant_id',
		'site_title',
		'site_url'
	];
	var sandboxFields = [
		'test_title',
		'test_dashboard_url',
		'test_psu_ip_address',
		'test_api_endpoint',
		'test_api_key',
		'test_technical_account_id',
		'test_paypal_client_id',
		'test_paypal_merchant_id',
		'test_site_title',
		'test_site_url'
	];

	$( '.lemonway-sortable-payments' ).sortable( {
		items: '> li',
		handle: '.lemonway-sortable-handle',
		axis: 'y',
		tolerance: 'pointer'
	} );

	var $sandboxToggle = $( '#' + fieldPrefix + 'test_mode' );

	if ( $sandboxToggle.length ) {
		var toggleField = function ( fieldKey, visible ) {
			var $field = $( '#' + fieldPrefix + fieldKey );

			if ( ! $field.length ) {
				return;
			}

			if ( 'H3' === $field.prop( 'tagName' ) ) {
				$field.toggleClass( 'lemonway-mode-hidden', ! visible );
			} else {
				$field.closest( 'tr' ).toggleClass( 'lemonway-mode-hidden', ! visible );
			}
		};

		var updateModeFields = function () {
			var sandboxEnabled = $sandboxToggle.is( ':checked' );

			liveFields.forEach( function ( fieldKey ) {
				toggleField( fieldKey, ! sandboxEnabled );
			} );

			sandboxFields.forEach( function ( fieldKey ) {
				toggleField( fieldKey, sandboxEnabled );
			} );
		};

		$sandboxToggle.on( 'change', updateModeFields );
		updateModeFields();
	}
} );
JS;

		return $script;
	}

	/**
	 * Build inline CSS for the gateway settings screen.
	 *
	 * @return string Inline CSS.
	 */
	private function get_settings_inline_style(): string {
		return '.lemonway-mode-hidden{display:none!important}'
			. '.lemonway-sortable-payments{list-style:none;margin:0;padding:0;max-width:420px}'
			. '.lemonway-sortable-payments li{display:flex;align-items:center;gap:8px;padding:8px 10px;margin:0 0 6px;background:#fff;border:1px solid #dcdcde;border-radius:4px}'
			. '.lemonway-sortable-payments label{display:flex;align-items:center;gap:6px;flex:1;margin:0;cursor:pointer}'
			. '.lemonway-sortable-handle{color:#787c82;cursor:move}'
			. '.lemonway-sortable-payments .ui-sortable-helper{box-shadow:0 2px 8px rgba(0,0,0,.15)}';
	}

	/**
	 * Adds a settings link to the plugin action links.
	 *
	 * @param array $links Existing plugin action links.
	 *
	 * @return array Modified links with settings link prepended.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	public function add_settings_link( $links ) {
		$url           = add_query_arg(
			array(
				'page'    => 'wc-settings',
				'tab'     => 'checkout',
				'section' => 'lemonway-gateway',
			),
			admin_url( 'admin.php' )
		);
		$settings_link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'lemonway' ) . '</a>';

		array_unshift( $links, $settings_link );

		return $links;
	}
}
