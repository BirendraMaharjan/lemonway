<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Common\Abstracts;

defined( 'ABSPATH' ) || exit;

use Lemonway\Config\Plugin;

/**
 * The Base class which can be extended by other classes to load in default methods
 *
 * @package Lemonway\Common\Abstracts
 * @since 1.0.0
 */
abstract class Base {
	/**
	 * Plugin configuration and metadata instance.
	 *
	 * @var Plugin
	 * @see Plugin
	 */
	protected Plugin $plugin;

	/**
	 * Base constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->plugin = Plugin::get_instance();
	}
}
