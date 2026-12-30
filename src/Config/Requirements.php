<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Config;

use Lemonway\Common\Abstracts\Base;
use Lemonway\Common\Utils\Errors;

/**
 * Check if any requirements are needed to run this plugin.
 *
 * @package Lemonway\Config
 * @since 1.0.0
 */
final class Requirements extends Base {

	/**
	 * Represents the requirements.
	 *
	 * @var array
	 */
	public $requirements;

	/**
	 * Specifications for the requirements
	 *
	 * @return array : used to specify the requirements
	 * @since 1.0.0
	 */
	public function specifications(): array {
		return apply_filters(
			'lemonway_plugin_requirements',
			array(
				'php'    => $this->plugin->required_php(),
				'wp'     => $this->plugin->required_wp(),
				'plugin' => array(
					'name'    => 'woocommerce/woocommerce.php',
					'title'   => __( 'WooCommerce', 'lemonway' ),
					'slug'    => 'woocommerce',
				),
			)
		);
	}

	/**
	 * Plugin requirements checker
	 *
	 * @since 1.0.0
	 */
	public function check() {
		$this->requirements = $this->specifications();

		// Check PHP version.
		$php_version_check = version_compare( phpversion(), $this->requirements['php'], '>=' );
		if ( ! $php_version_check ) {
			$this->display_requirement_notice(
				'Invalid PHP version',
				sprintf(
					/* translators: %1$1s: required php version, %2$2s: current php version */
					__( 'You must be using PHP %1$1s or greater. You are currently using PHP %2$2s.', 'lemonway' ),
					$this->requirements['php'],
					phpversion()
				)
			);
		}

		// Check WordPress version.
		$wp_version_check = version_compare( get_bloginfo( 'version' ), $this->requirements['wp'], '>=' );
		if ( ! $wp_version_check ) {
			$this->display_requirement_notice(
				'Invalid WordPress version',
				sprintf(
					/* translators: 1: Required WordPress version, 2: Current WordPress version */
					__( 'You must be using WordPress %1$1s or greater. You are currently using WordPress %2$2s.', 'lemonway' ),
					$this->requirements['wp'],
					get_bloginfo( 'version' )
				)
			);
		}

		// Check WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) && ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtilInterface' ) ) {
			if ( ! $this->is_woocommerce_active() ) {
				$this->display_requirement_notice(
					'WooCommerce not found',
					__( 'Lemonway requires WooCommerce to be installed and activated.', 'lemonway' )
				);
			}
		}
	}

	/**
	 * Check if WooCommerce plugin is active.
	 *
	 * @return bool True if WooCommerce is active, false otherwise.
	 * @since 1.0.0
	 */
	private function is_woocommerce_active(): bool {
		if ( class_exists( 'WooCommerce' ) ) {
			return true;
		}

		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Compares PHP & WP versions and kills plugin if it's not compatible
	 *
	 * @since 1.0.0
	 */
	public function version_compare() {
		foreach (
			array(
				// PHP version check.
				array(
					'current' => phpversion(),
					'compare' => $this->plugin->required_php(),
					'title'   => __( 'Invalid PHP version', 'lemonway' ),
					'message' => sprintf( /* translators: %1$1s: required php version, %2$2s: current php version */
						__( 'You must be using PHP %1$1s or greater. You are currently using PHP %2$2s.', 'lemonway' ),
						$this->plugin->required_php(),
						phpversion()
					),
				),
				// WP version check.
				array(
					'current' => get_bloginfo( 'version' ),
					'compare' => $this->plugin->required_wp(),
					'title'   => __( 'Invalid WordPress version', 'lemonway' ),
					'message' => sprintf( /* translators: %1$1s: required WordPress version, %2$2s: current WordPress version */
						__( 'You must be using WordPress %1$1s or greater. You are currently using WordPress %2$2s.', 'lemonway' ),
						$this->plugin->required_wp(),
						get_bloginfo( 'version' )
					),
				),
			) as $compat_check ) {
			if ( version_compare(
				$compat_check['compare'],
				$compat_check['current'],
				'>='
			) ) {
				// Kill plugin.
				Errors::plugin_die(
					$compat_check['message'],
					$compat_check['title'],
					plugin_basename( __FILE__ )
				);
			}
		}
	}

	/**
	 * Displays a notice and kills the plugin
	 *
	 * @param string $title The title of the notice.
	 * @param string $message The message to display in the notice.
	 *
	 * @since 1.0.0
	 */
	private function display_requirement_notice( string $title, string $message ) {
		Errors::plugin_die(
			$message,
			$title,
			plugin_basename( __FILE__ )
		);
	}
}
