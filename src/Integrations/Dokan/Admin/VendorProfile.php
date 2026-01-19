<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan\Admin;

use Lemonway\Integrations\Dokan\Dokan;
use Lemonway\Integrations\Gateway\Helper;
use WP_Block_Type_Registry;
use WP_Error;
use WP_REST_Request;

/**
 * Class VendorProfile
 *
 * @package OnlinePaymentPlatformGateway\Integrations\Dokan
 */
class VendorProfile extends Dokan {
	public function init() {
		add_action( 'init', array( $this, 'register_vendor_block' ) );
		add_action( 'rest_api_init', array( $this, 'register_vendor_block_rest' ) );
		add_filter( 'dokan-admin-vendor-tabs', array( $this, 'add_vendor_tab' ) );
		add_action( 'wp_ajax_my_plugin_save_vendor', array( $this, 'save_vendor_form' ) );
	}

	/**
	 * Register dynamic block
	 */
	public function register_vendor_block() {
		/*
		register_block_type( 'my-plugin/vendor-settings', [
			'render_callback' => [ $this, 'render_vendor_block' ],
		] );*/
		register_block_type(
			'my-plugin/vendor-settings',
			array(
				'render_callback' => array( $this, 'render_vendor_block' ),
			)
		);
	}

	/**
	 * Render the block
	 */
	public function render_vendor_block( $attributes ) {
		$vendor_id = isset( $attributes['vendorId'] ) ? absint( $attributes['vendorId'] ) : 0;

		ob_start();
		?>
		<div class="w-full rounded transition-all duration-300 border bg-white shadow p-6">
		<form class="my-vendor-form" method="post">
			<h2 class="text-lg"><?php esc_html_e( 'Lemonway Payment Options', 'lemonway' ); ?></h2>
			<?php
			$lemonway_args = $this->getLemonwaySettings( $vendor_id );
			?>
			<?php echo wp_kses_post( $this->lemonwayConnectionInfo( $vendor_id ) ); ?>
			<?php echo wp_kses_post( $this->lemonwayBalance( $vendor_id) ); ?>
			<div class="dokan-dashboard-header"></div>
			<table class="form-table dataviews-view-table">
				<tbody>

				<tr>
					<th><?php esc_html_e( 'Wallet/Merchant ID', 'lemonway' ); ?></th>
					<td>
						<label>
							<input type="text" name="lemonway_wallet_id" class="regular-text" value="<?php echo esc_attr( Helper::getMerchantId( $vendor_id ) ); ?>">
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Account ID', 'lemonway' ); ?></th>
					<td>
						<label>
							<input type="text" name="lemonway_account_id" class="regular-text" value="<?php echo esc_attr( Helper::getMerchantAccountId( $vendor_id ) ); ?>">
						</label>
					</td>
				</tr>
				<?php $this->setting_dokan->formStep( $lemonway_args, 'information', 'tr' ); ?>
				<tr>
					<th colspan="2"><?php esc_html_e( 'Documents', 'lemonway' ); ?>
						<?php $this->getDocumentsHtml( $vendor_id ); ?>
					</th>
				</tr>
				</tbody>
			</table>
			<!-- Connect Button -->
			<!--<button
				class="button button-secondary lemonway-save-dokan-btn"
				type="submit"
				name="dokan_update_payment_settings"
				data-action="information"
			>
				<?php /*esc_html_e( 'Connect Lemonway', 'lemonway' ); */ ?>
			</button>-->
		</form>
		</div>
		<?php
		return ob_get_clean();
	}


	/**
	 * REST endpoint to get the block HTML
	 */
	public function register_vendor_block_rest() {
		register_rest_route(
			'my-plugin/v1',
			'/vendor-block',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_vendor_block_rest' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	public function get_vendor_block_rest( \WP_REST_Request $request ) {
		$vendor_id = absint( $request->get_param( 'vendor_id' ) );

		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'my-plugin/vendor-settings' ) ) {
			$this->register_vendor_block();
		}

		$block = sprintf(
			'<!-- wp:my-plugin/vendor-settings {"vendorId":%d} /-->',
			$vendor_id
		);

		return rest_ensure_response(
			array(
				'html' => do_blocks( $block ),
			)
		);
	}


	/**
	 * Add the vendor tab in Dokan admin
	 */
	public function add_vendor_tab( $tabs ) {
		$tabs[] = array(
			'name'      => 'vendor_settings',
			'title'     => __( 'Vendor Settings', 'lemonway' ),
			'component' => 'VendorSettingsTab', // JS component
			'position'  => 30,
		);

		return $tabs;
	}

	/**
	 * Handle form submission
	 */
	public function save_vendor_form() {
		check_ajax_referer( 'my_plugin_vendor_nonce' );

		$vendor_id  = absint( wp_unslash( $_POST['vendor_id'] ) );
		$store_note = sanitize_text_field( wp_unslash( $_POST['store_note'] ) );

		update_user_meta( $vendor_id, 'store_note', $store_note );

		wp_send_json_success();
	}
}
