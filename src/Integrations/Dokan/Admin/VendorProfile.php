<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan\Admin;

use Lemonway\Integrations\Dokan\Dokan;
use Lemonway\Integrations\Dokan\UserProfile;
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
		add_action( 'wp_ajax_' . 'lemonway_dokan_admin_lemonway_details', array( $this, 'save_vendor_form' ) );
	}

	/**
	 * Register dynamic block
	 */
	public function register_vendor_block() {
		register_block_type(
			'lemonway-dokan-admin-lemonway-details/vendor-settings',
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
		// $this->display_lemonway_data($vendor_id);
		?>
		<div class="w-full rounded transition-all duration-300 border bg-white shadow p-6">
			<form class="lemonway-dokan-admin-lemonway-details" id="lemonway-dokan-admin-lemonway-details" method="post">
				<h2 class="text-lg"><?php esc_html_e( 'Lemonway Payment Options', 'lemonway' ); ?></h2>
				<?php wp_nonce_field( 'lemonway_dokan_admin_lemonway_details_nonce' ); ?>
				<?php $this->lemonway_admin_form_html( $vendor_id ); ?>

				<br>
				<!-- update Button -->
				<button
					class="button button-secondary lemonway-save-dokan-btn"
					type="submit"
					name="dokan_update_payment_settings"
					data-action="information"
				>
					<?php esc_html_e( 'Update Lemonway', 'lemonway' ); ?>
				</button>
				<span id="lemonway-message" style="margin-left:10px;"></span>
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
			'lemonway-dokan-admin-lemonway-details/v1',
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

		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'lemonway-dokan-admin-lemonway-details/vendor-settings' ) ) {
			$this->register_vendor_block();
		}

		$block = sprintf(
			'<!-- wp:lemonway-dokan-admin-lemonway-details/vendor-settings {"vendorId":%d} /-->',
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
	 * Handle form submission.
	 */
	public function save_vendor_form() {
		check_ajax_referer( 'lemonway_dokan_admin_lemonway_details_nonce' );

		// Security check.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Insufficient user capabilities.', 'lemonway' ),
				)
			);
		}

		$user_id  = isset( $_POST['vendor_id'] ) ? absint( wp_unslash( $_POST['vendor_id'] ) ) : 0;
		if ( ! $user_id ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid vendor.', 'lemonway' ),
				)
			);
		}
		// Only process if fields exist.
		if (
			isset( $_POST['lemonway_wallet_id'] ) ||
			isset( $_POST['lemonway_account_id'] )
		) {

			$wallet_id = isset( $_POST['lemonway_wallet_id'] ) ?
				sanitize_text_field( wp_unslash( $_POST['lemonway_wallet_id'] ) ) :
				'';

			$account_id = isset( $_POST['lemonway_account_id'] ) ?
				sanitize_text_field( wp_unslash( $_POST['lemonway_account_id'] ) ) :
				'';

			Helper::updateMerchantAccountId( $user_id, $account_id );
			Helper::updateMerchantId( $user_id, $wallet_id );
		}

		if ( isset( $_POST['settings']['lemonway'] ) ) {

			$dokan_settings = $this->getDokanSettings();
			$data           = wp_unslash( $_POST['settings']['lemonway'] ) ?? array();

			$new_data = array(
				'email'                         => sanitize_email( $data['email'] ?? '' ),
				'company_name'                  => sanitize_text_field( $data['company_name'] ?? '' ),
				'company_registrationNumber'    => sanitize_text_field( $data['company_registrationNumber'] ?? '' ),
				'company_registrationDate'      => sanitize_text_field( $data['company_registrationDate'] ?? '' ),
				'company_registrationCountry'   => sanitize_text_field( $data['company_registrationCountry'] ?? '' ),
				'firstname'                     => sanitize_text_field( $data['firstname'] ?? '' ),
				'lastname'                      => sanitize_text_field( $data['lastname'] ?? '' ),
				'birth_date'                    => sanitize_text_field( $data['birth_date'] ?? '' ),
				'birth_country'                 => sanitize_text_field( $data['birth_country'] ?? '' ),
				'nationality'                   => sanitize_text_field( $data['nationality'] ?? '' ),
				'agree_term_condition'          => sanitize_text_field( $data['agree_term_condition'] ?? '' ),
				'agree_term_condition_lemonway' => sanitize_text_field( $data['agree_term_condition_lemonway'] ?? '' ),
			);


			if ( ! isset( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) ) {
				// Initialize the key if it doesn't exist, here we set it as an empty array.
				$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array();
			}

			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array_merge( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ], $new_data );
			update_user_meta( $user_id, $this->dokanSettingsKey(), $dokan_settings );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Settings updated successfully.', 'lemonway' ),
			)
		);
	}
}
