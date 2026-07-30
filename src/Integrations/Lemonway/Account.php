<?php
/**
 * Lemonway Account Integration Class
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Lemonway;

use WP_Error;

/**
 * Class Account
 *
 * Handles integration with Lemonway API for account management.
 *
 * @package Lemonway\Integrations\Lemonway
 * @since 1.0.0
 */
class Account extends Api {

	/**
	 * Api endpoint.
	 *
	 * @var string The type of entity for API requests
	 */
	protected $type = 'accounts';

	/**
	 * Retrieves account information by email.
	 *
	 * @param string $email The email address associated with the account.
	 *
	 * @return WP_Error | false Account information on success, WP_Error on failure.
	 */
	public function retrieve( string $email ) {
		$url  = $this->makeUrl( $this->type . '/retrieve' );
		$args = array(
			'url'  => $url,
			'data' => array(
				'accounts' => array(
					array(
						'email' => sanitize_email( $email ),
					),
				),
			),
		);

		$response = $this->makeRequest( $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['accounts'][0]['id'] ) ) {
			return false;
		}

		return $response['accounts'][0];
	}

	/**
	 * Get Details.
	 *
	 * @param string $wallet_id
	 * @param $key
	 *
	 * Wallet id = Merchant id
	 *
	 * @return array|bool|mixed|string|string[]|WP_Error
	 */
	public function getDetails( string $wallet_id, $key = null ) {
		$url = $this->makeUrl( $this->type . '/' . $wallet_id );

		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		$response = $this->makeRequest( $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['account']['id'] ) || $wallet_id !== $response['account']['id'] ) {
			return false;
		}

		if ( $key !== null && array_key_exists( (string) $key, $response['account'] ) ) {
			return $response['account'][ (string) $key ];
		}

		return $response['account'];
	}

	/**
	 * Checks if an email is verified in Lemonway system.
	 *
	 * @param string $email The email address to check.
	 *
	 * @return bool True if email is verified, false otherwise.
	 */
	public function verifiedEmail( string $email ): bool {
		$result = $this->retrieve( $email );

		return isset( $result['email'] ) && $result['email'] === $email;
	}

	/**
	 * Generates a unique account ID for sellers.
	 *
	 * @param string $seller_id The seller's identifier.
	 * @param int    $total_length Total length of the generated account ID.
	 *
	 * @return string The generated unique account ID.
	 */
	public function generateSellerUniqueAccountId( string $seller_id, int $total_length = 20 ): string {
		$seller_id          = (string) $seller_id;
		$random_part_length = $total_length - strlen( $seller_id );

		if ( $random_part_length <= 0 ) {
			return substr( $seller_id, 0, $total_length );
		}

		$random_string = substr( bin2hex( random_bytes( $random_part_length ) ), 0, $random_part_length );

		return $seller_id . $random_string;
	}

	/**
	 * Creates or updates a user account for a merchant.
	 *
	 * @param array    $data User account details including email, name, address, birth info, and company details.
	 * @param int|null $merchant_id Merchant ID for updating an existing account (optional).
	 *
	 * @return mixed API response from the request.
	 */
	public function userAccount( array $data, $merchant_id = null ) {
		$url    = $this->makeUrl( $this->type . '/legal' );
		$method = 'post';

		if ( $merchant_id ) :
			$url    = $this->makeUrl( $this->type . '/legal/' . $merchant_id );
			$method = 'put';
		endif;

		$args = array(
			'method' => $method,
			'url'    => $url,
			'data'   => array(
				'email'              => sanitize_email( $data['email'] ?? '' ),
				'title'              => sanitize_text_field( $data['account_title'] ?? '' ),
				'firstName'          => sanitize_text_field( $data['firstname'] ?? '' ),
				'lastName'           => sanitize_text_field( $data['lastname'] ?? '' ),
				'adresse'            => array(
					'country'  => sanitize_text_field( $data['country'] ?? '' ),
					'postCode' => sanitize_text_field( $data['postal_code'] ?? '' ),
					'city'     => sanitize_text_field( $data['city'] ?? '' ),
					'street'   => sanitize_text_field( $data['address'] ?? '' ),
				),
				'birth'              => array(
					'date'    => sanitize_text_field( $data['birth_date'] ?? '' ),
					'city'    => sanitize_text_field( $data['birth_city'] ?? '' ),
					'country' => sanitize_text_field( $data['birth_country'] ?? '' ),
				),
				'nationality'        => sanitize_text_field( $data['nationality'] ?? '' ),
				'payerOrBeneficiary' => 2,
				'company'            => array(
					'name'        => sanitize_text_field( $data['company_name'] ?? '' ),
					'description' => sanitize_text_field( $data['company_description'] ?? '' ),
				),
			),
		);

		if ( ! $merchant_id ) :
			$args['data']['accountId'] = $this->generateSellerUniqueAccountId( sanitize_text_field( $data['vendor_id'] ?? '' ) . '-user-' );
		endif;

		if ( ! empty( $data['phone'] ) ) {
			$args['phoneNumber'] = strval( sanitize_text_field( $data['phone'] ) );
		}

		if ( ! empty( $data['mobile'] ) ) {
			$args['mobileNumber'] = strval( sanitize_text_field( $data['mobile'] ) );
		}

		if ( ! empty( $data['company_identificationNumber'] ) ) {
			$args['data']['company']['identificationNumber'] = $data['company_identificationNumber'];
		}

		if ( ! empty( $data['company_websiteUrl'] ) ) {
			$args['data']['company']['websiteUrl'] = $data['company_websiteUrl'];
		}

		return $this->makeRequest( $args );
	}

	/**
	 * Creates or updates a user account for a merchant.
	 *
	 * @param array    $data User account details including email, name, address, birth info, and company details.
	 * @param int|null $account_id Account ID for updating an existing account (optional).
	 */
	public function createLegalAccount( array $data, $account_id = null ) {
		$url    = $this->makeUrl( $this->type . '/legal-entity', 'onboarding' );
		$method = 'post';

		$args = array(
			'method' => $method,
			'url'    => $url,

			/*
			'data'   => array(
				'redirectUrl' => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
				'legalEntity'         => array(
					'name'               => sanitize_text_field( $data['company_name'] ?? '' ),
					'type'               => sanitize_text_field( 'COMPANY' ),
					'registrationNumber' => sanitize_text_field( $data['company_registrationNumber'] ?? '' ),
					'registrationDate'   => sanitize_text_field( wp_date( 'Y-m-d', strtotime( $data['company_registrationDate'] ?? '' ) ) ),
					'address'            => array( 'country' => sanitize_text_field( $data['company_registrationCountry'] ?? '' ) ),
				),
				'legalRepresentative' => array(
					'email'         => sanitize_email( $data['email'] ?? '' ),
					'firstName'     => sanitize_text_field( $data['firstname'] ?? '' ),
					'lastName'      => sanitize_text_field( $data['lastname'] ?? '' ),
					'birthDate'     => sanitize_text_field( wp_date( 'Y-m-d', strtotime( $data['birth_date'] ?? '' ) ) ),
					'nationalities' => array(
						sanitize_text_field( $data['nationality'] ?? '' ),
					),
					'birthCountry'  => sanitize_text_field( $data['birth_country'] ?? '' ),
					'address'       => array(
						'country' => sanitize_text_field( $data['company_registrationCountry'] ?? '' ),
					),
				),
				'profile'             => sanitize_text_field( 'MERCHANT' ),
			),
			*/

			'data'   => array(
				'redirectUrl'         => esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ),
				'legalEntity'         => array(
					'name'               => sanitize_text_field( $data['company_name'] ?? '' ),
					'type'               => sanitize_text_field( 'COMPANY' ),
					'registrationNumber' => sanitize_text_field( 'R' ),
					'registrationDate'   => sanitize_text_field( current_time( 'Y-m-d' ) ),
					'address'            => array( 'country' => sanitize_text_field( $data['nationality'] ?? '' ) ),
				),
				'legalRepresentative' => array(
					'email'         => sanitize_email( $data['email'] ?? '' ),
					'firstName'     => sanitize_text_field( $data['firstname'] ?? '' ),
					'lastName'      => sanitize_text_field( $data['lastname'] ?? '' ),
					'birthDate'     => sanitize_text_field( current_time( 'Y-m-d' ) ),
					'nationalities' => array(
						sanitize_text_field( $data['nationality'] ?? '' ),
					),
					'birthCountry'  => sanitize_text_field( $data['nationality'] ?? '' ),
					'address'       => array(
						'country' => sanitize_text_field( $data['nationality'] ?? '' ),
					),
				),
				'profile'             => sanitize_text_field( 'MERCHANT' ),
			),
		);

		/*
		if ( ! $merchant_id ) :
			$args['data']['walletId'] = $this->generateSellerUniqueAccountId( sanitize_text_field( $data['vendor_id'] ?? '' ) . '-user-' );
		endif; */

		/**
		 * New legal entity account creation (no existing account)
		 */
		if ( empty( $account_id ) ) {
			return $this->makeRequest( $args );
		}

		/**
		 * Existing account flow
		 */
		$result = $this->getLegalAccount( $account_id );

		// Safety check.
		if (
			empty( $result['profiles'][0]['status']['type'] )
		) {
			return new WP_Error(
				'account_data_missing',
				__( 'Unable to retrieve valid legal account status.', 'lemonway' )
			);
		}

		$account_status = $result['profiles'][0]['status']['type'];
		$onboarding     = false;

		/**
		 * 1. Need to resend required info
		 */
		if ( 'AWAITING_INFORMATION' === $account_status ) {

			$payload                = $args['data'];
			$payload['accountId']   = sanitize_text_field( $account_id );
			$payload['redirectUrl'] = esc_url(
				dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' )
			);

			$onboarding = $this->onboarding( null, $payload );

		}

		/**
		 * 2. Information already submitted, process continues
		 */
		elseif ( 'INFORMATION_COLLECTION_IN_PROGRESS' === $account_status || 'IDENTITY_VERIFICATION_IN_PROGRESS' === $account_status ) {
			$onboarding = $this->onboarding( $result['onboardingId'] );
		}

		return $onboarding;
	}

	public function onboarding( $onboarding_id = null, $data = array() ) {

		if ( $onboarding_id ) {
			$url    = $this->makeUrl( "onboardings/{$onboarding_id}/resume", 'onboarding' );
			$method = 'get';
		} else {
			$url    = $this->makeUrl( 'onboardings/company', 'onboarding' );
			$method = 'post';
		}

		$args = array(
			'method' => $method,
			'url'    => $url,
		);

		if ( ! empty( $data ) ) {
			$args['data'] = $data;
		}

		return $this->makeRequest( $args );
	}

	public function getLegalAccount( $account_id ) {
		$url    = $this->makeUrl( $this->type . '/' . $account_id, 'onboarding' );
		$method = 'get';

		$args = array(
			'method' => $method,
			'url'    => $url,
		);

		return $this->makeRequest( $args );
	}

	public function getAccountStatus( $account_id, $type = null ) {

		if ( empty( $account_id ) ) {
			return false;
		}

		$response = $this->getLegalAccount( $account_id );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Validate structure to avoid PHP notices.
		if ( empty( $response['status'] ) ) {
			return new WP_Error(
				'account_status_missing',
				__( 'Unable to retrieve account status from the response.', 'lemonway' )
			);
		}

		if ( $type === 'text' ) {
			return $this->accountStatus( $response['status'] );
		}

		return $response['status'];
	}

	public function getProfileStatus( $account_id, $type = null ) {

		if ( empty( $account_id ) ) {
			return false;
		}

		$response = $this->getLegalAccount( $account_id );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Validate structure to avoid PHP notices.
		if ( empty( $response['profiles'][0]['status']['type'] ) ) {
			return new WP_Error(
				'account_status_missing',
				__( 'Unable to retrieve account profile status from the response.', 'lemonway' )
			);
		}

		if ( $type === 'text' ) {
			return $this->profileStatus( $response['profiles'][0]['status']['type'] );
		}

		return $response['profiles'][0]['status']['type'];
	}

	public function getWalletStatus( $wallet_id, $type = null ) {

		if ( empty( $wallet_id ) ) {
			return false;
		}

		$response = $this->getDetails( $wallet_id );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Validate structure to avoid PHP notices.
		if ( empty( $response['status'] ) ) {
			return new WP_Error(
				'account_status_missing',
				__( 'Unable to retrieve merchant/wallet status from the response.', 'lemonway' )
			);
		}

		if ( $type === 'text' ) {
			return $this->walletStatus( $response['status'] );
		}

		return $response['status'];
	}

	public function hasPaymentAccept( $account_id, $wallet_id ) {
		if ( empty( $account_id ) || empty( $wallet_id ) ) {
			return array(
				'status'  => false,
				'message' => __( 'Account ID or Wallet ID is missing.', 'lemonway' ),
			);
		}

		$account_status = $this->getAccountStatus( $account_id );
		if ( is_wp_error( $account_status ) ) {
			return array(
				'status'  => false,
				'message' => $account_status->get_error_message(),
			);
		}

		$wallet_status = $this->getWalletStatus( $wallet_id );
		if ( is_wp_error( $wallet_status ) ) {
			return array(
				'status'  => false,
				'message' => $wallet_status->get_error_message(),
			);
		}

		if ( $account_status === 'ACCEPTED' && $wallet_status === 6 ) {
			return array(
				'status'  => true,
				'message' => __( 'Vendor is ready to accept payments.', 'lemonway' ),
			);
		}

		return array(
			'status'  => false,
			'message' => __( 'Vendor has not accepted payments yet.', 'lemonway' ),
		);
	}

	/**
	 * Uploads a document to a Lemonway account.
	 *
	 * @param string $wallet_id The ID of the wallet to upload the document to.
	 * @param int    $upload_id The attachment ID of the document to upload.
	 * @param string $upload_type The type of the document being uploaded.
	 *
	 * @return array|WP_Error Uploaded document information on success, WP_Error on failure.
	 */
	public function uploadDocument( $wallet_id, $upload_id, $upload_type ) {
		// Get the actual file path instead of URL.
		$file_path = get_attached_file( $upload_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error( 'lemonway_document_error', 'File not found.' );
		}

		$document_name = basename( $file_path );

		// Read directly from file path (more reliable).
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		$file_content = $wp_filesystem->get_contents( $file_path );

		if ( $file_content === false ) {
			return new WP_Error( 'lemonway_document_error', 'Failed to read the file content.' );
		}

		$base64_encoded = base64_encode( $file_content ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$url            = $this->makeUrl( $this->type . '/' . $wallet_id . '/documents/upload' );

		$args = array(
			'url'  => $url,
			'data' => array(
				'type'   => sanitize_text_field( $upload_type ),
				'buffer' => sanitize_text_field( $base64_encoded ),
				'name'   => sanitize_text_field( $document_name ),
			),
		);

		return $this->makeRequest( $args );
	}

	/**
	 * Retrieves uploaded documents for a Lemonway account.
	 *
	 * @param string $account_id The ID of the account to retrieve documents for.
	 *
	 * @return array|WP_Error Retrieved document information on success, WP_Error on failure.
	 */
	public function retrieveUploadDocument( string $account_id ) {
		$url  = $this->makeUrl( $this->type . '/' . $account_id . '/documents' );
		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		return $this->makeRequest( $args );
	}

	public function kycstatus( string $account_id ) {
		$url  = $this->makeUrl( $this->type . '/kycstatus' );
		$args = array(
			'url'    => $url,
			'method' => 'get',
		);

		return $this->makeRequest( $args );
	}
}
