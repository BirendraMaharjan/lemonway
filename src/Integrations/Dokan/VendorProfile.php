<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan;

use Lemonway\Integrations\Gateway\Helper;
use WP_Error;

/**
 * Class VendorProfile
 *
 * @package OnlinePaymentPlatformGateway\Integrations\Dokan
 */
class VendorProfile extends Dokan {
	public function init() {
		add_action( 'wp_ajax_lemonway_dokan_settings', array( $this, 'profile' ) );
		add_action( 'wp_ajax_lemonway_deactivate_link_bank_account', array( $this, 'DeactivateLinkBankAccount' ) );
	}

	public function profile() {
		if ( empty( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'dokan_payment_settings_nonce' ) ) {
			wp_send_json_error( __( 'Are you cheating?', 'lemonway' ) );
		}

		if ( ! isset( $_POST['form_step'] ) ) {
			wp_send_json_error( __( 'Invalid Account Data', 'lemonway' ) );
		}

		// A vendor may only change their own payment settings.
		if ( function_exists( 'dokan_is_seller_enabled' ) && ! dokan_is_seller_enabled( get_current_user_id() ) ) {
			wp_send_json_error( __( 'You are not allowed to change payment settings.', 'lemonway' ) );
		}

		$form_step = sanitize_text_field( wp_unslash( $_POST['form_step'] ) );
		$post_data = array();
		if ( isset( $_POST['settings']['lemonway'] ) ) {
			$post_data = map_deep( wp_unslash( $_POST['settings']['lemonway'] ), 'sanitize_text_field' );
		} elseif ( ! in_array( $form_step, array( 'disconnect', 'resume_onboarding' ), true ) ) {
			wp_send_json_error( __( 'Invalid Account Data', 'lemonway' ) );
		}

		if ( ! empty( $_FILES ) ) {
			$post_data['upload_document'] = map_deep( $_FILES, 'sanitize_text_field' );
		} else {
			$post_data['upload_document'] = '';
		}

		switch ( $form_step ) {
			case 'disconnect':
				$result = $this->disconnect();
				break;
			case 'resume_onboarding':
				$result = $this->resumeOnboarding();
				break;
			case 'information':
				$result = $this->information( $post_data );
				break;

			case 'upload_document':
				if ( isset( $_FILES['upload_document'] ) && ! empty( $_FILES['upload_document']['name'] ) ) {
					$post_data['upload_document'] = array_map( 'sanitize_text_field', $_FILES['upload_document'] );
				} else {
					$post_data['upload_document'] = '';
				}
				$result = $this->uploadDocument( $post_data );
				break;
			case 'bank_link':
				$result = $this->bankLink( $post_data );
				break;
			case 'iban_upload_document':
				$result = $this->ibanUploadDocument( $post_data );
				break;
			default:
				$success_msg = esc_html__( 'Your information has been saved successfully', 'lemonway' );
				$result      = array(
					'msg' => $success_msg,
				);
				break;
		}

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();

			if ( is_array( $message ) ) {
				$message = $message['message'][0] ?? __( 'Unknown error.', 'lemonway' );
			}

			wp_send_json_error( $message );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Disconnects the Lemonway payment method for the current Dokan store.
	 *
	 * @return array Array containing result information after disconnecting.
	 */
	public function disconnect() {
		$vendor_id = $this->vendor_id;

		if ( ! $this->vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$dokan_settings = $this->getDokanSettings();
		$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['connected'] = false;

		update_user_meta( $vendor_id, 'dokan_profile_settings', $dokan_settings );
		delete_user_meta( $vendor_id, Helper::getMerchantKey() );

		return array(
			'form_step'    => 'verified',
			'msg'          => esc_html__( 'Disconnect Successfully!', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
			'btn_text'     => esc_html__( 'Redirecting...', 'lemonway' ),
		);
	}

	/**
	 * Resumes (or starts) a Lemonway onboarding session for the current vendor.
	 *
	 * Unlike information(), this does not require the vendor to submit the form
	 * again. It reuses the stored Lemonway data and the account's onboardingId,
	 * so the "Continue onboarding" button always resolves to a valid URL.
	 *
	 * @return array
	 */
	public function resumeOnboarding() {
		$vendor_id = $this->vendor_id;

		if ( ! $vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$account_id = Helper::getMerchantAccountId( $vendor_id );

		if ( ! $account_id ) {
			wp_send_json_error( esc_html__( 'Lemonway account not found. Please start the onboarding again.', 'lemonway' ) );
		}

		$settings = $this->getLemonwaySettings( $vendor_id );
		$result   = $this->account->resumeOnboarding( $account_id, $settings );

		if ( is_wp_error( $result ) ) {
			$error_message = $result->get_error_message();

			if ( is_array( $error_message ) ) {
				$error_message = $error_message['message'][0] ?? __( 'Unknown error.', 'lemonway' );
			}

			Helper::log(
				array(
					'Message'    => 'Lemonway onboarding resume failed',
					'Vendor ID'  => $vendor_id,
					'Account ID' => $account_id,
					'Error'      => $error_message,
				),
				'Onboarding Resume',
				'error',
				'resume-onboarding'
			);

			wp_send_json_error( esc_html__( 'Unable to continue your Lemonway onboarding right now. Please try again later or contact support.', 'lemonway' ) );
		}

		if ( empty( $result['url'] ) ) {
			wp_send_json_error( esc_html__( 'Unable to generate an onboarding link. Please try again later.', 'lemonway' ) );
		}

		return array(
			'form_step'    => 'onboarding',
			'msg'          => esc_html__( 'Redirecting to Lemonway Onboarding...', 'lemonway' ),
			'redirect_url' => esc_url( $result['url'] ),
			'btn_text'     => esc_html__( 'Onboarding...', 'lemonway' ),
		);
	}

	/**
	 * Checks the validity of an email address and retrieves account information if available.
	 *
	 * @param array $data Array containing email address under 'email' key.
	 */
	public function checkEmail( $data ) {

		$email = sanitize_email( $data['email'] );

		if ( ! is_email( $email ) ) {
			wp_send_json_error( esc_html__( 'Invalid email address.', 'lemonway' ) );
		}

		$response = $this->account->retrieve( $email );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( $response->get_error_message() );
		}

		$result = array(
			'form_step' => 'step2',
			'msg'       => esc_html__( 'Please fill out all required fields with valid data.', 'lemonway' ),
			'btn_text'  => esc_html__( 'Connect Account', 'lemonway' ),
		);

		if ( $response['email'] === $email ) {
			$result = array(
				'form_step' => 'verification',
				'msg'       => esc_html__( 'The email address is already in use. Please enter a Date of Birth to verify Account.', 'lemonway' ),
				'btn_text'  => esc_html__( 'Verify Account', 'lemonway' ),
			);
		}

		return $result;
	}

	public function verification( $data ) {

		$email = sanitize_email( $data['email'] );

		$birth_date_verify = sanitize_text_field( $data['birthDateVerify'] );
		$response          = $this->account->retrieve( $email );

		foreach ( $this->setting_dokan->fields()['step1'] as $key => $value ) {
			$message = empty( $value['error_message'] ) ? esc_html__( 'Invalid', 'lemonway' ) : $value['error_message'];

			if ( ! empty( $value['required'] ) && empty( $data[ $key ] ) ) {
				wp_send_json_error( $value['label'] . ': ' . $message );
			}
		}

		$new_birth_date_verify = gmdate( 'd/m/Y', strtotime( $birth_date_verify ) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( $response->get_error_message() );
		}

		if ( $response['birth']['date'] !== $new_birth_date_verify ) {
			wp_send_json_error( esc_html__( "The email address and date of birth don\'t match.", 'lemonway' ) );
		}

		$vendor_id = $this->vendor_id;
		update_user_meta( $vendor_id, Helper::getMerchantKey(), sanitize_text_field( $data['id'] ) );

		$response = $this->insertDokanSettingsInfoFromApi( $response );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( $response->get_error_message() );
		}

		return array(
			'form_step'    => 'verified',
			'msg'          => esc_html__( 'Connect Successfully!', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
			'btn_text'     => esc_html__( 'Redirecting...', 'lemonway' ),
		);
	}

	public function insertDokanSettingsInfoFromApi( $data, $vendor_id = null ) {

		if ( null === $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		if ( ! $vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$dokan_settings = $this->getDokanSettings();

		if ( $data['id'] !== $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['lemonway_account_id'] ) {
			$new_data['email'] = sanitize_email( $data['email'] );

			$new_data['account_title'] = sanitize_text_field( ! empty( $data['clientTitle'] ) ? $data['clientTitle'] : '' );
			$new_data['firstname']     = sanitize_text_field( ! empty( $data['firstname'] ) ? $data['firstname'] : '' );
			$new_data['lastname']      = sanitize_text_field( ! empty( $data['lastname'] ) ? $data['lastname'] : '' );

			$new_data['phone']  = sanitize_text_field( ! empty( $data['phoneNumber'] ) ? $data['phoneNumber'] : '' );
			$new_data['mobile'] = sanitize_text_field( ! empty( $data['mobileNumber'] ) ? $data['mobileNumber'] : '' );

			if ( ! empty( $data['birth']['date'] ) ) {
				$new_data['birth_date'] = sanitize_text_field(
					gmdate(
						'Y/m/d',
						strtotime(
							str_replace( '/', '-', $data['birth']['date'] )
						)
					)
				);
			}

			$new_data['birth_city']    = sanitize_text_field( ! empty( $data['birth']['city'] ) ? $data['birth']['city'] : '' );
			$new_data['birth_country'] = sanitize_text_field( ! empty( $data['birth']['Country'] ) ? $data['birth']['Country'] : '' );

			$new_data['nationality'] = sanitize_text_field( ! empty( $data['nationality'] ) ? $data['nationality'] : '' );

			$new_data['address']     = sanitize_text_field( ! empty( $data['adresse']['street'] ) ? $data['adresse']['street'] : '' );
			$new_data['postal_code'] = sanitize_text_field( ! empty( $data['adresse']['postCode'] ) ? $data['adresse']['postCode'] : '' );
			$new_data['city']        = sanitize_text_field( ! empty( $data['adresse']['city'] ) ? $data['adresse']['city'] : '' );
			$new_data['country']     = sanitize_text_field( ! empty( $data['adresse']['country'] ) ? $data['adresse']['country'] : '' );

			$new_data['account_type']                 = sanitize_text_field( ! empty( $data['accountType'] ) && $data['accountType'] === 1 ? 'company' : 'individual' );
			$new_data['company_name']                 = sanitize_text_field( ! empty( $data['company']['name'] ) ? $data['company']['name'] : '' );
			$new_data['company_description']          = sanitize_text_field( ! empty( $data['company']['description'] ) ? $data['company']['description'] : '' );
			$new_data['company_websiteUrl']           = sanitize_text_field( ! empty( $data['company']['websiteUrl'] ) ? $data['company']['websiteUrl'] : '' );
			$new_data['company_identificationNumber'] = sanitize_text_field( ! empty( $data['company']['identificationNumber'] ) ? $data['company']['identificationNumber'] : '' );

			$new_data['agree_term_condition']          = '1';
			$new_data['agree_term_condition_lemonway'] = '1';
			$new_data['lemonway_account_id']           = sanitize_text_field( $data['id'] );
			$new_data['lemonway_account_internalId']   = sanitize_text_field( $data['internalId'] );
			$new_data['connected']                     = false;

			if ( ! isset( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) ) {
				// Initialize the key if it doesn't exist, here we set it as an empty array.
				$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array();
			}

			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array_merge( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ], $new_data );
		} else {
			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['connected'] = false;
		}

		update_user_meta( $vendor_id, $this->dokanSettingsKey(), $dokan_settings );
		update_user_meta( $vendor_id, Helper::getMerchantKey(), sanitize_text_field( $data['id'] ) );
	}

	public function information( $data ) {

		$vendor_id = $this->vendor_id;

		// Vendor must exist.
		if ( ! $vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$dokan_settings = $this->getDokanSettings();

		// Basic sanitization.
		$new_data = array(
			'email'        => sanitize_email( $data['email'] ?? '' ),
			'account_type' => sanitize_text_field( $data['account_type'] ?? '' ),
			'vendor_id'    => $vendor_id,
		);

		if ( ! is_email( $new_data['email'] ) ) {
			wp_send_json_error( esc_html__( 'Invalid email address.', 'lemonway' ) );
		}

		/**
		 * Validate and sanitize dynamic fields based on Dokan settings.
		 */
		$info_fields = $this->setting_dokan->fields()['information'] ?? array();

		foreach ( $info_fields as $key => $value ) {

			$label   = $value['label'] ?? ucfirst( $key );
			$message = empty( $value['error_message'] ) ?
				esc_html__( 'Invalid', 'lemonway' ) :
				$value['error_message'];

			// Required field missing?
			if ( ! empty( $value['required'] ) && empty( $data[ $key ] ) ) {
				wp_send_json_error( $label . ': ' . $message );
			}

			$new_data[ $key ] = sanitize_text_field( $data[ $key ] ?? '' );
		}

		$new_data = $this->validateKycData( $new_data );

		$account_id = get_user_meta( $vendor_id, Helper::getMerchantAccountIdKey(), true );
		$account    = $this->account->createLegalAccount( $new_data, $account_id );

		if ( is_wp_error( $account ) ) {
			$error_message = $account->get_error_message();

			if ( is_array( $error_message ) ) {
				$error_message = $error_message['message'][0] ?? __( 'Unknown error.', 'lemonway' );
			}

			wp_send_json_error( $error_message );
		}

		/**
		 * STEP 1: Persist any returned account ID immediately. This prevents a
		 * reload or retry from creating a duplicate Lemonway account.
		 */
		$returned_account_id = ! empty( $account['id'] ) ? sanitize_text_field( (string) $account['id'] ) : '';

		if ( '' !== $returned_account_id ) {
			$account_id = $returned_account_id;

			if ( ! isset( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) || ! is_array( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) ) {
				$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array();
			}

			$stored_settings                                      = array_merge( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ], $new_data );
			$stored_settings[ Helper::getMerchantAccountIdKey() ] = $account_id;
			$stored_settings['lemonway_account_id']               = $account_id;
			$stored_settings['connected']                         = false;
			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = $stored_settings;

			update_user_meta( $vendor_id, $this->dokanSettingsKey(), $dokan_settings );
			Helper::updateMerchantAccountId( $vendor_id, $account_id );

			// A newly created account still needs its hosted onboarding session.
			if ( empty( $account['url'] ) ) {
				$next_account = $this->account->createLegalAccount( $new_data, $account_id );

				if ( ! is_wp_error( $next_account ) && is_array( $next_account ) ) {
					$account = $next_account;
				}
			}
		}

		/**
		 * STEP 2: Redirect to the onboarding link when Lemonway provides one.
		 */
		if ( ! empty( $account['url'] ) ) {
			if ( '' !== $account_id ) {
				$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['connected'] = false;
				update_user_meta( $vendor_id, $this->dokanSettingsKey(), $dokan_settings );
			}

			return array(
				'form_step'    => 'onboarding',
				'msg'          => esc_html__( 'Redirecting to Lemonway Onboarding...', 'lemonway' ),
				'redirect_url' => esc_url( $account['url'] ),
				'btn_text'     => esc_html__( 'Onboarding...', 'lemonway' ),
			);
		}

		/**
		 * STEP 3: No onboarding link (analysis, wallet activation, denial...).
		 * Persist the submitted data and sync the connected flag from the
		 * normalized server-side status.
		 */
		if ( '' === (string) $account_id ) {
			wp_send_json_error( esc_html__( 'Lemonway account processing error.', 'lemonway' ) );
		}

		$status    = $this->account->getOnboardingStatus( $account_id, Helper::getMerchantId( $vendor_id ), true );
		$connected = ! empty( $status['can_accept_payments'] );

		if ( ! isset( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) || ! is_array( $dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] ) ) {
			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ] = array();
		}

		$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]                                      = array_merge(
			$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ],
			$new_data
		);
		$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ][ Helper::getMerchantAccountIdKey() ] = $account_id;
		$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['lemonway_account_id']               = $account_id;
		$dokan_settings['payment'][ $this->slug ][ Helper::getPaymentMode() ]['connected']                         = $connected;

		update_user_meta( $vendor_id, $this->dokanSettingsKey(), $dokan_settings );
		Helper::updateMerchantAccountId( $vendor_id, $account_id );

		return array(
			'form_step'    => $connected ? 'verified' : 'status',
			'msg'          => esc_html( ( $status['label'] ?? '' ) . ' - ' . ( $status['description'] ?? '' ) ),
			'btn_text'     => esc_html__( 'Continue Lemonway Onboarding', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
		);
	}

	/**
	 * Validate the KYC fields that are sent to Lemonway.
	 *
	 * @param array $data Sanitized vendor data.
	 *
	 * @return array Normalized data.
	 */
	private function validateKycData( $data ) {
		$registration_date = isset( $data['company_registrationDate'] ) ? strtotime( (string) $data['company_registrationDate'] ) : false;
		$birth_date        = isset( $data['birth_date'] ) ? strtotime( (string) $data['birth_date'] ) : false;

		if ( empty( $data['company_registrationNumber'] ) ) {
			wp_send_json_error( esc_html__( 'Company Registration Number: Invalid Company Registration Number', 'lemonway' ) );
		}

		if ( false === $registration_date || $registration_date > time() ) {
			wp_send_json_error( esc_html__( 'Company Registration Date: Invalid Company Registration Date', 'lemonway' ) );
		}

		if ( false === $birth_date || (int) wp_date( 'Y', $birth_date ) < 1920 || $birth_date > strtotime( '-18 years' ) ) {
			wp_send_json_error( esc_html__( 'Date of Birth: Invalid Date of Birth', 'lemonway' ) );
		}

		foreach ( array( 'nationality', 'company_registrationCountry', 'birth_country' ) as $country_key ) {
			if ( isset( $data[ $country_key ] ) ) {
				$data[ $country_key ] = $this->normalizeCountryCode( $data[ $country_key ] );
			}
		}

		return $data;
	}

	/**
	 * Normalize a country code to ISO 3166-1 alpha-2.
	 *
	 * @param string $value Country code.
	 *
	 * @return string
	 */
	private function normalizeCountryCode( $value ) {
		$code = strtoupper( sanitize_text_field( (string) $value ) );

		return 'UK' === $code ? 'GB' : $code;
	}

	public function uploadDocument( $data ) {

		$vendor_id = $this->vendor_id;

		if ( ! $this->vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$merchant_id = Helper::getMerchantId( $vendor_id );

		if ( ! $merchant_id ) {
			wp_send_json_error( esc_html__( 'Merchant not found.', 'lemonway' ) );
		}

		$document = $this->getLemonwayDocumentSetting();

		$upload_document = array();

		foreach ( $this->setting_dokan->fields()['upload'] as $key => $value ) {
			$message = empty( $value['error_message'] ) ? esc_html__( 'Invalid', 'lemonway' ) : $value['error_message'];

			if ( ! empty( $value['required'] ) && ( $data[ $key ] !== '0' && empty( $data[ $key ] ) ) ) {
				wp_send_json_error( $value['label'] . ': ' . $message );
			}

			if ( $value['type'] === 'file' ) {

				if ( empty( $data[ $key ]['tmp_name'] ) ) {
					wp_send_json_error( $value['label'] . ': ' . $message );
				}

				if ( ! empty( $data[ $key ]['tmp_name'] ) ) {

					$upload = $this->validateAndUploadFile(
						$data[ $key ],
						$value,
						$data['upload_document_type'],
						$merchant_id
					);

					if ( is_wp_error( $upload ) ) {
						wp_send_json_error( $upload->get_error_message() );
					}

					$upload_document[ $data['upload_document_type'] ][ $key ] = sanitize_text_field( $upload );
					$upload_document[ $data['upload_document_type'] ]['user'] = Helper::getMerchantId( $vendor_id );
				}
			} else {
				$upload_document[ $data['upload_document_type'] ][ $key ] = sanitize_text_field( $data[ $key ] );
			}
		}

		$document = array_merge( $document, $upload_document );

		update_user_meta( $vendor_id, $this->lemonwayDocumentKey(), $document );

		return array(
			'form_step'    => 'completed',
			'msg'          => esc_html__( 'Document upload successful. KYC verification is currently in process.', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
			'btn_text'     => esc_html__( 'Redirecting...', 'lemonway' ),
		);
	}

	private function validateAndUploadFile( $file, $value, $document_type, $wallet_id ) {

		if ( empty( $file ) ) {
			return new WP_Error(
				'invalid_file_type',
				$value['label'] . ': ' . esc_html__( 'Invalid file.', 'lemonway' )
			);
		}
		$file_type     = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		$allowed_types = array( 'jpg', 'png', 'jpeg', 'pdf' );
		$max_file_size = 4 * 1024 * 1024; // 4 MB
		$min_file_size = 10 * 1024; // 100 KB

		$file_size = $file['size'];

		if ( ! in_array( $file_type, $allowed_types, true ) ) {
			return new WP_Error( 'invalid_file_type', $value['label'] . ': ' . esc_html__( 'Sorry, only JPG, JPEG, PNG, & PDF files are allowed.', 'lemonway' ) );
		}
		if ( $file_size < $min_file_size ) {
			return new WP_Error( 'file_too_small', $value['label'] . ': ' . esc_html__( 'Sorry, your file is too small. Minimum size is 100 KB.', 'lemonway' ) );
		}
		if ( $file_size > $max_file_size ) {
			return new WP_Error( 'file_too_large', $value['label'] . ': ' . esc_html__( 'Sorry, your file is too large.', 'lemonway' ) );
		}

		// Extension alone is not sufficient for a KYC document.
		$mime_check = wp_check_filetype_and_ext(
			$file['tmp_name'] ?? '',
			$file['name'] ?? '',
			array(
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
				'pdf'  => 'application/pdf',
			)
		);

		if ( empty( $mime_check['ext'] ) || empty( $mime_check['type'] ) ) {
			return new WP_Error( 'invalid_file_type', $value['label'] . ': ' . esc_html__( 'Sorry, only valid JPG, JPEG, PNG, & PDF files are allowed.', 'lemonway' ) );
		}

		$upload_id = $this->handleDocumentUploadOnlyOne( $file );

		if ( is_wp_error( $upload_id ) ) {
			return $upload_id;
		}

		$upload_document = $this->account->uploadDocument( $wallet_id, $upload_id, $document_type );

		$code = 'upload_failed';
		if ( is_wp_error( $upload_document ) ) {
			$this->deleteAttachment( $upload_id );

			$message = $upload_document->get_error_message();

			if ( 'DUPLICATED_DOCUMENT_FOUND' === $upload_document->get_error_message() ) {
				$code    = 'duplicate_document';
				$message = esc_html__( 'This document has already been uploaded.', 'lemonway' );
			}

			return new WP_Error(
				$code,
				sprintf(
				/* translators: %s: document label */
					esc_html__( '%1$s: %2$s', 'lemonway' ),
					$value['label'],
					$message
				)
			);
		}

		if ( ! empty( $upload_document->errors ) ) {
			return new WP_Error( 'upload_failed', $value['label'] . ': ' . esc_html__( 'Document upload failed.', 'lemonway' ) );
		}

		update_post_meta( $upload_id, Helper::getUploadDocumentKey(), $upload_document['uploadDocument']['id'] );

		return $upload_id;
	}

	public function handleDocumentUploadOnlyOne( $file ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		add_filter( 'upload_dir', array( $this, 'customUploadFolder' ) );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'randomizeUploadFilename' ) );
		$upload_file = wp_handle_upload( $file, array( 'test_form' => false ) );
		remove_filter( 'wp_handle_upload_prefilter', array( $this, 'randomizeUploadFilename' ) );
		remove_filter( 'upload_dir', array( $this, 'customUploadFolder' ) );

		if ( $upload_file && ! isset( $upload_file['error'] ) ) {
			// File uploaded successfully.
			$filename = $upload_file['file'];
			$filetype = wp_check_filetype( $filename, null );

			$attachment = array(
				'guid'           => $upload_file['url'],
				'post_mime_type' => $filetype['type'],
				'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			);

			// Insert the attachment into the WordPress media library.
			$attach_id = wp_insert_attachment( $attachment, $filename );

			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attach_data = wp_generate_attachment_metadata( $attach_id, $filename );
			wp_update_attachment_metadata( $attach_id, $attach_data );

			return $attach_id;
		} else {
			return new WP_Error( 'upload_error', $upload_file['error'] );
		}
	}

	/**
	 * Give a KYC upload an unguessable filename.
	 *
	 * @param array $file Upload file data.
	 *
	 * @return array
	 */
	public function randomizeUploadFilename( $file ) {
		if ( empty( $file['name'] ) ) {
			return $file;
		}

		$extension    = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		$file['name'] = 'lw-' . wp_generate_password( 24, false, false ) . ( '' !== $extension ? '.' . $extension : '' );

		return $file;
	}

	/**
	 * Deny direct web access to the local KYC upload directory (Apache).
	 *
	 * @param string $directory Absolute directory path.
	 */
	private function protectUploadDirectory( $directory ) {
		global $wp_filesystem;

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return;
		}

		if ( ! $wp_filesystem->is_dir( $directory ) ) {
			wp_mkdir_p( $directory );
		}

		$htaccess = trailingslashit( $directory ) . '.htaccess';

		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$wp_filesystem->put_contents(
				$htaccess,
				"# Deny direct access to KYC documents.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
				FS_CHMOD_FILE
			);
		}

		$index = trailingslashit( $directory ) . 'index.php';

		if ( ! $wp_filesystem->exists( $index ) ) {
			$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
	}

	private function deleteAttachment( $attachment_id ) {
		if ( ! is_numeric( $attachment_id ) ) {

			return false;
		}

		$attachment = get_post( $attachment_id );
		if ( ! $attachment || $attachment->post_type !== 'attachment' ) {

			return false;
		}

		if ( ! current_user_can( 'delete_post', $attachment_id ) ) {

			return false;
		}

		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path ) {

			return false;
		}

		if ( wp_delete_attachment( $attachment_id, true ) ) {

			if ( file_exists( $file_path ) ) {
				if ( unlink( $file_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					return true;
				} else {
					return false;
				}
			} else {
				return true;
			}
		} else {
			return false;
		}
	}

	public function bankLink( $data ) {

		$vendor_id = $this->vendor_id;

		if ( ! $this->vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$merchant_id = Helper::getMerchantId( $vendor_id );

		if ( ! $merchant_id ) {
			wp_send_json_error( esc_html__( 'Merchant not found.', 'lemonway' ) );
		}

		foreach ( $this->setting_dokan->fields()['iban'] as $key => $value ) {
			$message = empty( $value['error_message'] ) ? esc_html__( 'Invalid', 'lemonway' ) : $value['error_message'];

			if ( ! empty( $value['required'] ) && $data[ $key ] === '' ) {
				wp_send_json_error( $value['label'] . ': ' . $message );
			}
			$new_data[ $key ] = sanitize_text_field( $data[ $key ] );
		}

		$account = $this->iban->iban( $data, $merchant_id );

		if ( is_wp_error( $account ) ) {
			wp_send_json_error( $account->get_error_message() );
		}

		$new_data['ibanId'] = $account['ibanId'];
		$new_data['status'] = $account['status'];
		$store_data['iban'] = $new_data;

		$iban_setting = $this->getLemonwayIbanSetting();

		$document = array_merge( $iban_setting, $store_data );

		update_user_meta( $vendor_id, $this->lemonwayIbanKey(), $document );

		return array(
			'form_step'    => 'bank_link',
			'msg'          => esc_html__( 'Bank Link successful.', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit/' ) ) . '?lemonway-page=bank-link',
			'btn_text'     => esc_html__( 'Reloading...', 'lemonway' ),
		);
	}

	public function ibanUploadDocument( $data ) {
		$vendor_id = $this->vendor_id;

		if ( ! $this->vendor_id ) {
			wp_send_json_error( esc_html__( 'Vendor not found.', 'lemonway' ) );
		}

		$merchant_id = Helper::getMerchantId( $vendor_id );

		if ( ! $merchant_id ) {
			wp_send_json_error( esc_html__( 'Merchant not found.', 'lemonway' ) );
		}

		$document = $this->getLemonwayDocumentSetting();

		$upload_document = array();

		foreach ( $this->setting_dokan->fields()['iban_upload_document'] as $key => $value ) {
			$message = empty( $value['error_message'] ) ? esc_html__( 'Invalid', 'lemonway' ) : $value['error_message'];

			if ( ! empty( $value['required'] ) && empty( $data[ $key ] ) && $value['type'] !== 'file' ) {
				wp_send_json_error( $value['label'] . ': ' . $message );
			}

			if ( $value['type'] === 'file' ) {

				$file = $data['upload_document'][ $key ] ?? array();
				if (
					! empty( $value['required'] ) &&
					( empty( $file ) || empty( $file['tmp_name'] ) )
				) {
					wp_send_json_error( $value['label'] . ': ' . $message );
				}

				$upload = $this->validateAndUploadFile(
					$file,
					$value,
					2, // Document type for IBAN verification.
					$merchant_id
				);

				if ( is_wp_error( $upload ) ) {
					wp_send_json_error( $upload->get_error_message() );
				}

				$upload_document[ $data['iban_upload_document_type'] ][ $key ] = sanitize_text_field( $upload );
				$upload_document[ $data['iban_upload_document_type'] ]['user'] = Helper::getMerchantId( $vendor_id );
			}
		}

		$document = array_merge( $document, $upload_document );

		update_user_meta( $vendor_id, $this->lemonwayDocumentKey(), $document );

		return array(
			'form_step'    => 'iban_upload_document',
			'msg'          => esc_html__( 'Upload successful', 'lemonway' ),
			'redirect_url' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit/' ) ) . '?lemonway-page=bank-link',
			'btn_text'     => esc_html__( 'Reloading...', 'lemonway' ),
		);
	}

	public function DeactivateLinkBankAccount() {

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'lemonway-ajax-nonce' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Nonce verification failed.', 'lemonway' ) ) );

			return; // Stop execution if nonce verification fails.
		}

		if ( ! isset( $_POST['iban_id'] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'IBAN ID missing.', 'lemonway' ) ) );
		}

		$vendor_id = $this->vendor_id;
		if ( ! $this->vendor_id ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Vendor not found.', 'lemonway' ) ) );
		}

		$merchant_id = Helper::getMerchantId( $vendor_id );
		if ( ! $merchant_id ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Merchant not found.', 'lemonway' ) ) );
		}

		$iban_id = sanitize_text_field( wp_unslash( $_POST['iban_id'] ) );

		$account = $this->iban->unregister( $iban_id, $merchant_id );

		if ( ! empty( $account['id'] ) ) {
			wp_send_json_success( array( 'message' => esc_html__( 'IBAN has been deactivated.', 'lemonway' ) ) );
		}
		wp_send_json_error( array( 'message' => esc_html__( 'Merchant not found.', 'lemonway' ) ) );
	}

	public function customUploadFolder( $uploads ) {
		$subdir = '/lemonway/' . wp_date( 'Y' ) . '/' . wp_date( 'm' );

		$full_path = $uploads['basedir'] . $subdir;
		if ( ! file_exists( $full_path ) ) {
			$created = wp_mkdir_p( $full_path );
			if ( ! $created ) {
				$uploads['error'] = 'Could not create upload directory';
				return $uploads;
			}
		}

		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		if ( ! $wp_filesystem->is_writable( $full_path ) ) {
			$uploads['error'] = __( 'Upload directory is not writable.', 'lemonway' );
			return $uploads;
		}

		$this->protectUploadDirectory( $uploads['basedir'] . '/lemonway' );

		$uploads['path']   = $full_path;
		$uploads['url']    = $uploads['baseurl'] . $subdir;
		$uploads['subdir'] = $subdir;
		$uploads['error']  = false;

		return $uploads;
	}
}
