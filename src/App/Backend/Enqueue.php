<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\App\Backend;

use Lemonway\Common\Abstracts\Base;
use Lemonway\Integrations\Gateway\Handler;

/**
 * Class Enqueue
 *
 * @package Lemonway\App\Frontend
 * @since 1.0.0
 */
class Enqueue extends Base {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		/**
		 * This frontend class is only being instantiated in the frontend as requested in the Bootstrap class
		 *
		 * @see Requester::isFrontend()
		 * @see Bootstrap::__construct
		 *
		 * Add plugin code here
		 */
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueueScripts' ) );
	}

	/**
	 * Enqueue scripts function
	 *
	 * @since 1.0.0
	 */
	public function enqueueScripts() {
		// jQuery UI Datepicker
		wp_enqueue_script( 'jquery-ui-datepicker' );

		// Enqueue JS.
		foreach (
			array(
				array(
					'type'      => 'enqueue',
					'deps'      => array( 'jquery', 'wp-i18n' ),
					'handle'    => 'dokan-payment-lemonway-js',
					'in_footer' => true,
					'source'    => plugins_url( '/assets/public/js/dokan-payment-lemonway.js', LEMONWAY_PLUGIN_FILE ),
					'version'   => $this->plugin->version(),
				),
			) as $js ) {
			$js['type'] === 'enqueue' ?
			wp_enqueue_script( $js['handle'], $js['source'], $js['deps'], $js['version'], $js['in_footer'] ) :
			wp_register_script( $js['handle'], $js['source'], $js['deps'], $js['version'], $js['in_footer'] );
		}

		// localize script and send variables.
		wp_localize_script(
			'dokan-payment-lemonway-js',
			'ajaxObj',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'security'    => wp_create_nonce( 'lemonway-ajax-nonce' ),
				'loadingText' => esc_attr__( 'Loading...', 'lemonway' ),
			)
		);
	}
}
