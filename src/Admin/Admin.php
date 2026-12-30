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

use Lemonway\Common\Abstracts\Base;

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
final class Admin extends Base {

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
