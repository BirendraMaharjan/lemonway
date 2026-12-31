<?php
/**
 * Plugin configuration and metadata.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */

namespace Lemonway\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for plugin metadata and runtime paths.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Cached plugin data. Null until first call to data().
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Prevent direct instantiation.
	 */
	private function __construct() {}

	/**
	 * Return the shared plugin instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Build and return the full plugin dataset (cached after first call).
	 *
	 * @return array<string, mixed> Plugin dataset.
	 */
	public function data(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$plugin_file = LEMONWAY_FILE;

		$runtime = apply_filters(
			'lemonway_plugin_data',
			array(
				'plugin_path'            => untrailingslashit( plugin_dir_path( $plugin_file ) ),
				'plugin_url'             => untrailingslashit( plugin_dir_url( $plugin_file ) ),
				'plugin_basename'        => plugin_basename( $plugin_file ),
				'plugin_template_folder' => 'templates',
			)
		);

		$meta = apply_filters(
			'lemonway_plugin_meta_data',
			get_file_data(
				$plugin_file,
				array(
					'name'        => 'Plugin Name',
					'description' => 'Description',
					'version'     => 'Version',
				),
				'plugin'
			)
		);

		$this->cache = array_merge( (array) $meta, (array) $runtime );

		return $this->cache;
	}

	/**
	 * Absolute path to the templates directory (no trailing slash).
	 *
	 * @return string Templates directory path.
	 */
	public function template_path(): string {
		return $this->data()['plugin_path'] . '/' . $this->data()['plugin_template_folder'];
	}

	/**
	 * Plugin name from the file header.
	 *
	 * @return string Plugin name.
	 */
	public function name(): string {
		return $this->data()['name'];
	}

	/**
	 * Plugin description from the file header.
	 *
	 * @return string Plugin description.
	 */
	public function description(): string {
		return $this->data()['description'];
	}

	/**
	 * Plugin version string (e.g. "1.0.0").
	 *
	 * @return string Plugin version.
	 */
	public function version(): string {
		return $this->data()['version'];
	}
}
