<?php
/**
 * PSR-4 autoloader for the plugin.
 *
 * The plugin has no runtime Composer dependencies. This loader maps the
 * `Lemonway\` namespace to the `src/` directory so the plugin can be
 * distributed without shipping `vendor/`.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Lemonway\\';
		$length = strlen( $prefix );

		if ( 0 !== strncmp( (string) $class_name, $prefix, $length ) ) {
			return;
		}

		$relative = substr( (string) $class_name, $length );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
