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

		$this->lemonway_admin_form_html( $user->ID );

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
