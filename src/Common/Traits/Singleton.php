<?php
/**
 * Singleton trait.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway\Common\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait Singleton
 *
 * Enforces a single shared instance per class.
 * Use `get_instance()` to retrieve or create the instance.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
trait Singleton {

	/**
	 * Shared instance store.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Prevent direct instantiation outside of get_instance().
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	final private function __construct() {}

	/**
	 * Prevent cloning of the singleton.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	private function __clone(): void {
		_doing_it_wrong(
			__FUNCTION__,
			esc_html__( 'Cloning a singleton is not allowed.', 'lemonway' ),
			'1.0.0'
		);
	}

	/**
	 * Prevent unserialization of the singleton.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	public function __wakeup(): void {
		_doing_it_wrong(
			__FUNCTION__,
			esc_html__( 'Unserializing a singleton is not allowed.', 'lemonway' ),
			'1.0.0'
		);
	}

	/**
	 * Return the single instance of the class, creating it on first call.
	 *
	 * Using `static` (late static binding) ensures that
	 * subclasses each get their own independent instance rather than sharing
	 * the parent's.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @return static Shared instance of the class.
	 */
	final public static function get_instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}
}
