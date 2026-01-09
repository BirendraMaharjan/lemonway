<?php
/**
 * Lemonway setting option for dokan
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan;

use Lemonway\Integrations\Gateway\Helper;

/**
 * Class SettingDokan
 *
 * Handles the settings for the Dokan plugin integration with Lemonway.
 */
class UserProfile extends Dokan {
	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'show_user_profile', array( $this, 'addMetaFields' ), 30 );
		add_action( 'edit_user_profile', array( $this, 'addMetaFields' ), 30 );

		add_action( 'personal_options_update', array( $this, 'saveMetaFields' ) );
		add_action( 'edit_user_profile_update', array( $this, 'saveMetaFields' ) );
	}

	/**
	 * Add fields to user profile
	 *
	 * @return void|false
	 */
	public function addMetaFields( $user ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}

		if ( ! user_can( $user, 'dokandar' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}

		?>
		<h3>
			<?php esc_html_e( 'Lemonway Payment Options', 'lemonway' ); ?>
		</h3>


		<?php
		$vendor_id     = $user->ID;
		$lemonway_args = $this->getLemonwaySettings( $vendor_id );

		echo wp_kses_post( $this->lemonwayConnectionInfo() );
		?>

		<div class="dokan-dashboard-header"></div>
		<table class="form-table">
			<tbody>

			<tr>
				<th><?php esc_html_e( 'Wallet/Merchant ID', 'lemonway' ); ?></th>
				<td>
					<label>
						<input
							type="text"
							name="lemonway_wallet_id"
							class="regular-text"
							value="<?php echo esc_attr( Helper::getMerchantId( $vendor_id ) ); ?>"
						>
					</label>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Account ID', 'lemonway' ); ?></th>
				<td>
					<label>
						<input
							type="text"
							name="lemonway_account_id"
							class="regular-text"
							value="<?php echo esc_attr( Helper::getMerchantAccountId( $vendor_id ) ); ?>"
						>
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
		<?php
	}

	public function saveMetaFields( $user_id ) {
		// Security check.
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return false;
		}

		// Only process if fields exist.
		if (
			isset( $_POST['lemonway_wallet_id'] ) ||
			isset( $_POST['lemonway_account_id'] )
		) {

			$wallet_id = isset( $_POST['lemonway_wallet_id'] )
				? sanitize_text_field( wp_unslash( $_POST['lemonway_wallet_id'] ) )
				: '';

			$account_id = isset( $_POST['lemonway_account_id'] )
				? sanitize_text_field( wp_unslash( $_POST['lemonway_account_id'] ) )
				: '';

			Helper::updateMerchantAccountId( $user_id, $account_id );
			Helper::updateMerchantId( $user_id, $wallet_id );
		}

		return true;
	}
}
