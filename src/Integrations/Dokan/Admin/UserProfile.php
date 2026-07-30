<?php
/**
 * Lemonway setting option for dokan
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan\Admin;

use Lemonway\Integrations\Dokan\Dokan;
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
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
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

		if ( isset( $_POST['settings']['lemonway'] ) ) {

			$dokan_settings = $this->getDokanSettings();
			$data           = map_deep( wp_unslash( $_POST['settings']['lemonway'] ) ?? array(), 'sanitize_text_field' );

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

		return true;
	}
}
