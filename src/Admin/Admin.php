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
		wp_add_inline_script(
			'jquery-ui-sortable',
			'jQuery(function($){$(".lemonway-sortable-payments").sortable({items:"> li",handle:".lemonway-sortable-handle",axis:"y",tolerance:"pointer"});});'
		);

		wp_register_style( 'lemonway-admin-settings', false, array(), '1.0.0' );
		wp_enqueue_style( 'lemonway-admin-settings' );
		wp_add_inline_style(
			'lemonway-admin-settings',
			'.lemonway-sortable-payments{list-style:none;margin:0;padding:0;max-width:420px}.lemonway-sortable-payments li{display:flex;align-items:center;gap:8px;padding:8px 10px;margin:0 0 6px;background:#fff;border:1px solid #dcdcde;border-radius:4px}.lemonway-sortable-payments label{display:flex;align-items:center;gap:6px;flex:1;margin:0;cursor:pointer}.lemonway-sortable-handle{color:#787c82;cursor:move}.lemonway-sortable-payments .ui-sortable-helper{box-shadow:0 2px 8px rgba(0,0,0,.15)}'
		);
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
