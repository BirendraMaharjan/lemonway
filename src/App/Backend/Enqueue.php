<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\App\Backend;

use Lemonway\Common\Abstracts\Base;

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
		// No backend scripts required for the minimal WooCommerce payment gateway.
	}
}
