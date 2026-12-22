<?php
/**
 * Lemonway Account Integration Class
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Lemonway;

use Lemonway\Integrations\Gateway\Helper;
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
	 * @param string $wallet_id Wallet ID.
	 * @param mixed  $key Optional response key to return.
	 *
	 *  Wallet id = Merchant id.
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

			'data'   => array(
				'redirectUrl'         => esc_url(
					add_query_arg(
						'lemonway-refresh',
						'1',
						dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' )
					)
				),
				'legalEntity'         => array(
					'name'               => sanitize_text_field( $data['company_name'] ?? '' ),
					'type'               => sanitize_text_field( 'COMPANY' ),
					'registrationNumber' => sanitize_text_field( $data['company_registrationNumber'] ?? ( $data['company_identificationNumber'] ?? 'R' ) ),
					'registrationDate'   => $this->formatDateForApi( $data['company_registrationDate'] ?? '', current_time( 'Y-m-d' ) ),
					'address'            => array(
						'country' => $this->normalizeCountryCode( $data['company_registrationCountry'] ?? ( $data['country'] ?? ( $data['nationality'] ?? '' ) ) ),
					),
				),
				'legalRepresentative' => array(
					'email'         => sanitize_email( $data['email'] ?? '' ),
					'firstName'     => sanitize_text_field( $data['firstname'] ?? '' ),
					'lastName'      => sanitize_text_field( $data['lastname'] ?? '' ),
					'birthDate'     => $this->formatDateForApi( $data['birth_date'] ?? '', current_time( 'Y-m-d' ) ),
					'nationalities' => array(
						$this->normalizeCountryCode( $data['nationality'] ?? '' ),
					),
					'birthCountry'  => $this->normalizeCountryCode( $data['birth_country'] ?? ( $data['country'] ?? ( $data['nationality'] ?? '' ) ) ),
					'address'       => array(
						'country' => $this->normalizeCountryCode( $data['company_registrationCountry'] ?? ( $data['country'] ?? ( $data['nationality'] ?? '' ) ) ),
					),
				),
				'profile'             => sanitize_text_field( 'MERCHANT' ),
			),
		);

		/**
		 * New legal entity account creation (no existing account)
		 */
		if ( empty( $account_id ) ) {
			return $this->makeRequest( $args );
		}

		/**
		 * Existing account flow
		 */
		$result = $this->getOverview( (string) $account_id, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$profile        = $this->findProfile( $result );
		$profile_status = (string) ( $profile['status']['type'] ?? '' );
		$onboarding_id  = (string) ( $result['onboardingId'] ?? '' );

		// Safety check.
		if ( '' === $profile_status ) {
			return new WP_Error(
				'account_data_missing',
				__( 'Unable to retrieve valid legal account status.', 'lemonway' )
			);
		}

		$onboarding = $result;

		/**
		 * 1. Need to (re)send required info. Covers every status where the
		 * vendor still has to provide information/documents, matching
		 * Account::resumeOnboarding().
		 */
		if (
			in_array(
				$profile_status,
				array(
					'AWAITING_INFORMATION',
					'INFORMATION_COLLECTION_IN_PROGRESS',
					'CREATION_IN_PROGRESS',
					'IDENTITY_VERIFICATION_IN_PROGRESS',
					'IDENTITY_VERIFICATION_ABANDONED',
					'IDENTITY_VERIFICATION_ERROR',
					'REJECTED',
				),
				true
			)
		) {

			$payload                = $args['data'];
			$payload['accountId']   = sanitize_text_field( $account_id );
			$payload['redirectUrl'] = esc_url(
				add_query_arg(
					'lemonway-refresh',
					'1',
					dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' )
				)
			);

			$onboarding = $this->onboarding( null, $payload );
		} elseif ( '' !== $onboarding_id ) {
			$onboarding = $this->onboarding( $onboarding_id );
		}

		/**
		 * 3. A session may already exist (409): resume it instead of failing.
		 */
		if ( is_wp_error( $onboarding ) && '' !== $onboarding_id ) {
			$onboarding = $this->onboarding( $onboarding_id );
		}

		$this->invalidateOverview( (string) $account_id );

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

	/**
	 * Resumes or starts a Lemonway onboarding session for an existing account.
	 *
	 * The account overview returns the current onboardingId (which changes for
	 * KYC updates). When no session exists but Lemonway is awaiting information,
	 * a new onboarding session is started using the stored vendor data.
	 *
	 * @param string $account_id Lemonway legal account ID.
	 * @param array  $settings   Stored Lemonway vendor settings.
	 *
	 * @return array|WP_Error Onboarding response (contains `url`) or WP_Error.
	 */
	public function resumeOnboarding( $account_id, $settings = array() ) {
		$account_id = sanitize_text_field( (string) $account_id );

		if ( '' === $account_id ) {
			return new WP_Error(
				'account_id_missing',
				__( 'Lemonway account ID is missing.', 'lemonway' )
			);
		}

		$response = $this->getOverview( $account_id, true );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'account_unavailable',
				__( 'Unable to retrieve your Lemonway account. Please try again later.', 'lemonway' )
			);
		}

		$profile        = $this->findProfile( $response );
		$onboarding_id  = sanitize_text_field( (string) ( $response['onboardingId'] ?? '' ) );
		$profile_status = sanitize_text_field( (string) ( $profile['status']['type'] ?? '' ) );

		/**
		 * 1. Resume the existing session.
		 *
		 * The onboardingId changes for KYC updates, so always read it from the
		 * account overview instead of relying on a stored value.
		 */
		if ( '' !== $onboarding_id ) {
			$resume = $this->onboarding( $onboarding_id );

			if ( ! is_wp_error( $resume ) && ! empty( $resume['url'] ) ) {
				return $resume;
			}
		}

		/**
		 * 2. No resumable session: start a new one for every profile status
		 * where the vendor still has to provide information/documents.
		 * UNDER_ANALYSIS / ACCEPTED / DENIED are intentionally excluded:
		 * Lemonway is reviewing, already finished, or has rejected them.
		 */
		$resumable_statuses = array(
			'AWAITING_INFORMATION',
			'INFORMATION_COLLECTION_IN_PROGRESS',
			'CREATION_IN_PROGRESS',
			'IDENTITY_VERIFICATION_IN_PROGRESS',
			'IDENTITY_VERIFICATION_ABANDONED',
			'IDENTITY_VERIFICATION_ERROR',
			'REJECTED',
		);

		if ( in_array( $profile_status, $resumable_statuses, true ) ) {
			$result = $this->createLegalAccount( is_array( $settings ) ? $settings : array(), $account_id );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			if ( is_array( $result ) && ! empty( $result['url'] ) ) {
				return $result;
			}
		}

		return new WP_Error(
			'onboarding_unavailable',
			__( 'No active onboarding session was found. Please contact support to continue your verification.', 'lemonway' )
		);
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

	/**
	 * Retrieve a trimmed account overview, cached for a short time.
	 *
	 * Only the fields needed for status/onboarding decisions are cached;
	 * KYC documents and other personal data from the API response are not.
	 *
	 * @param string $account_id Lemonway account ID.
	 * @param bool   $force      Whether to bypass the cache.
	 *
	 * @return array|WP_Error
	 */
	public function getOverview( $account_id, $force = false ) {
		$account_id = sanitize_text_field( (string) $account_id );

		if ( '' === $account_id ) {
			return new WP_Error( 'account_id_missing', __( 'Lemonway account ID is missing.', 'lemonway' ) );
		}

		$key = 'lemonway_overview_' . md5( $account_id . '|' . ( Helper::isTestMode() ? 'test' : 'live' ) );

		if ( $force ) {
			delete_transient( $key );
		}

		$overview = get_transient( $key );

		if ( is_array( $overview ) && isset( $overview['profiles'] ) ) {
			return $overview;
		}

		$overview = $this->getLegalAccount( $account_id );

		if ( is_wp_error( $overview ) ) {
			return $overview;
		}

		if ( ! is_array( $overview ) ) {
			return new WP_Error( 'account_unavailable', __( 'Unable to retrieve your Lemonway account. Please try again later.', 'lemonway' ) );
		}

		$overview = $this->prepareOverview( $overview );

		set_transient( $key, $overview, 2 * MINUTE_IN_SECONDS );

		return $overview;
	}

	/**
	 * Clear cached account/status data for an account.
	 *
	 * @param string $account_id Lemonway account ID.
	 */
	public function invalidateOverview( $account_id ) {
		$account_id = sanitize_text_field( (string) $account_id );
		$mode       = Helper::isTestMode() ? 'test' : 'live';

		delete_transient( 'lemonway_overview_' . md5( $account_id . '|' . $mode ) );
		delete_transient( 'lemonway_onboarding_' . md5( $account_id . '||' . $mode ) );
		delete_transient( 'lemonway_onboarding_' . md5( $account_id . '|' . $mode ) );
	}

	/**
	 * Find the profile relevant to this vendor.
	 *
	 * A wallet match wins first; then a MERCHANT profile; then an accepted
	 * profile. This avoids assuming profiles[0] is the seller profile.
	 *
	 * @param array       $overview  Account overview.
	 * @param string|null $wallet_id Lemonway wallet ID/internal ID.
	 *
	 * @return array|null
	 */
	public function findProfile( $overview, $wallet_id = null ) {
		$profiles = isset( $overview['profiles'] ) && is_array( $overview['profiles'] ) ? $overview['profiles'] : array();

		if ( empty( $profiles ) ) {
			return null;
		}

		$wallet_id = '' === (string) $wallet_id ? '' : (string) $wallet_id;

		if ( '' !== $wallet_id ) {
			foreach ( $profiles as $profile ) {
				foreach ( $profile['wallets'] ?? array() as $wallet ) {
					$candidates = array( $wallet['id'] ?? '', $wallet['internalId'] ?? '' );

					foreach ( $candidates as $candidate ) {
						if ( '' !== (string) $candidate && (string) $candidate === $wallet_id ) {
							return $profile;
						}
					}
				}
			}
		}

		foreach ( $profiles as $profile ) {
			if ( 'MERCHANT' === ( $profile['type'] ?? '' ) ) {
				return $profile;
			}
		}

		foreach ( $profiles as $profile ) {
			if ( 'ACCEPTED' === ( $profile['status']['type'] ?? '' ) ) {
				return $profile;
			}
		}

		$first_profile = reset( $profiles );

		return false === $first_profile ? null : $first_profile;
	}

	/**
	 * Reduce an API overview to the fields this plugin may cache.
	 *
	 * @param array $overview Full API response.
	 *
	 * @return array
	 */
	private function prepareOverview( $overview ) {
		$profiles = array();

		foreach ( $overview['profiles'] ?? array() as $profile ) {
			$wallets = array();

			foreach ( $profile['wallets'] ?? array() as $wallet ) {
				$wallets[] = array(
					'id'         => isset( $wallet['id'] ) ? sanitize_text_field( (string) $wallet['id'] ) : '',
					'internalId' => isset( $wallet['internalId'] ) ? sanitize_text_field( (string) $wallet['internalId'] ) : '',
					'type'       => isset( $wallet['type'] ) ? sanitize_text_field( (string) $wallet['type'] ) : '',
				);
			}

			$profiles[] = array(
				'id'      => isset( $profile['id'] ) ? sanitize_text_field( (string) $profile['id'] ) : '',
				'type'    => isset( $profile['type'] ) ? sanitize_text_field( (string) $profile['type'] ) : '',
				'status'  => array(
					'type'      => isset( $profile['status']['type'] ) ? sanitize_text_field( (string) $profile['status']['type'] ) : '',
					'subStatus' => isset( $profile['status']['subStatus'] ) && is_scalar( $profile['status']['subStatus'] ) ? sanitize_text_field( (string) $profile['status']['subStatus'] ) : null,
				),
				'wallets' => $wallets,
			);
		}

		return array(
			'id'           => isset( $overview['id'] ) ? sanitize_text_field( (string) $overview['id'] ) : '',
			'status'       => isset( $overview['status'] ) ? sanitize_text_field( (string) $overview['status'] ) : '',
			'onboardingId' => isset( $overview['onboardingId'] ) ? sanitize_text_field( (string) $overview['onboardingId'] ) : '',
			'profiles'     => $profiles,
			'updatedAt'    => isset( $overview['updatedAt'] ) ? sanitize_text_field( (string) $overview['updatedAt'] ) : '',
		);
	}

	/**
	 * Format a submitted date as YYYY-MM-DD for the Lemonway API.
	 *
	 * @param mixed  $value    Submitted date value.
	 * @param string $fallback Fallback date.
	 *
	 * @return string
	 */
	private function formatDateForApi( $value, $fallback = '' ) {
		$timestamp = is_scalar( $value ) && '' !== trim( (string) $value ) ? strtotime( (string) $value ) : false;

		return false === $timestamp ? (string) $fallback : wp_date( 'Y-m-d', $timestamp );
	}

	/**
	 * Normalize a country code to ISO 3166-1 alpha-2.
	 *
	 * @param mixed $value Country code.
	 *
	 * @return string
	 */
	private function normalizeCountryCode( $value ) {
		$code = strtoupper( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );

		return 'UK' === $code ? 'GB' : $code;
	}

	public function getAccountStatus( $account_id, $type = null ) {

		if ( empty( $account_id ) ) {
			return false;
		}

		$response = $this->getOverview( (string) $account_id );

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

	public function getProfileStatus( $account_id, $type = null, $wallet_id = null ) {

		if ( empty( $account_id ) ) {
			return false;
		}

		$response = $this->getOverview( (string) $account_id );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$profile = $this->findProfile( $response, $wallet_id );

		// Validate structure to avoid PHP notices.
		if ( empty( $profile['status']['type'] ) ) {
			return new WP_Error(
				'account_status_missing',
				__( 'Unable to retrieve account profile status from the response.', 'lemonway' )
			);
		}

		if ( $type === 'text' ) {
			return $this->profileStatus( $profile['status']['type'] );
		}

		return $profile['status']['type'];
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

	/**
	 * Authoritative server-side check used before settling funds to a vendor.
	 *
	 * Uses the same resolver as the vendor profile so the "approved" state can
	 * never drift from the actual settlement gate. The status is fetched fresh
	 * (cache bypassed) because this guards a financial transfer.
	 *
	 * @param string $account_id Lemonway legal account ID.
	 * @param string $wallet_id  Lemonway wallet ID (merchant ID).
	 *
	 * @return array{status: bool, message: string}
	 */
	public function hasPaymentAccept( $account_id, $wallet_id ) {
		if ( empty( $account_id ) || empty( $wallet_id ) ) {
			return array(
				'status'  => false,
				'message' => __( 'Account ID or Wallet ID is missing.', 'lemonway' ),
			);
		}

		$status = $this->getOnboardingStatus( $account_id, $wallet_id, true );

		if ( 'approved' === $status['state'] ) {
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
	 * Returns a normalized onboarding status for the vendor profile.
	 *
	 * This is the single source of truth for the onboarding state. It is used
	 * for the vendor-facing display and, via {@see Account::hasPaymentAccept()},
	 * for the server-side settlement gate.
	 *
	 * @param string      $account_id Lemonway legal account ID.
	 * @param string|null $wallet_id  Lemonway wallet ID (merchant ID).
	 * @param bool        $force      Whether to bypass the short-lived cache.
	 *
	 * @return array Normalized onboarding status.
	 */
	public function getOnboardingStatus( $account_id, $wallet_id = null, $force = false ) {
		$account_id = sanitize_text_field( (string) $account_id );
		$wallet_id  = sanitize_text_field( (string) $wallet_id );

		if ( '' === $account_id ) {
			return $this->onboardingState( 'not_started' );
		}

		$cache_key = 'lemonway_onboarding_' . md5(
			$account_id . '|' . $wallet_id . '|' . ( Helper::isTestMode() ? 'test' : 'live' )
		);

		if ( ! $force ) {
			$cached = get_transient( $cache_key );

			if ( is_array( $cached ) && ! empty( $cached['state'] ) ) {
				return $cached;
			}
		}

		$response = $this->getOverview( $account_id, $force );

		if ( is_wp_error( $response ) ) {
			// Never expose raw API errors to the vendor and never cache them.
			$state               = $this->onboardingState( 'error' );
			$state['account_id'] = $account_id;
			$state['wallet_id']  = $wallet_id;

			return $state;
		}

		$account_status = sanitize_text_field( (string) ( $response['status'] ?? '' ) );
		$profile        = $this->findProfile( $response, $wallet_id );
		$profile_status = sanitize_text_field( (string) ( $profile['status']['type'] ?? '' ) );

		// Fall back to the wallet ID returned by the selected profile when not stored yet.
		if ( '' === $wallet_id && ! empty( $profile['wallets'][0]['id'] ) ) {
			$wallet_id = sanitize_text_field( (string) $profile['wallets'][0]['id'] );
		} elseif ( '' === $wallet_id && ! empty( $profile['wallets'][0]['internalId'] ) ) {
			$wallet_id = sanitize_text_field( (string) $profile['wallets'][0]['internalId'] );
		}

		$wallet_status = '';

		if ( '' !== $wallet_id ) {
			$wallet = $this->getDetails( $wallet_id );

			if ( is_array( $wallet ) && ! empty( $wallet['status'] ) ) {
				$wallet_status = (string) $wallet['status'];
			}
		}

		$status = $this->resolveOnboardingState( $account_status, $profile_status, $wallet_status );

		$status['account_status'] = $account_status;
		$status['profile_status'] = $profile_status;
		$status['wallet_status']  = $wallet_status;
		$status['account_id']     = $account_id;
		$status['wallet_id']      = $wallet_id;
		$status['onboarding_id']  = sanitize_text_field( (string) ( $account_status === 'ACCEPTED' ? 'Completed' : $response['onboardingId'] ?? '' ) );

		set_transient( $cache_key, $status, 5 * MINUTE_IN_SECONDS );

		return $status;
	}

	/**
	 * Alias kept for callers that use "state" terminology.
	 *
	 * @param string      $account_id Lemonway legal account ID.
	 * @param string|null $wallet_id  Lemonway wallet ID.
	 * @param bool        $force      Whether to bypass the cache.
	 *
	 * @return array Normalized onboarding status.
	 */
	public function getOnboardingState( $account_id, $wallet_id = null, $force = false ) {
		return $this->getOnboardingStatus( $account_id, $wallet_id, $force );
	}

	/**
	 * Resolves a single vendor-friendly onboarding state from Lemonway statuses.
	 *
	 * Account status: ACCEPTED | CREATED | DENIED | BLOCKED.
	 * Profile status: ACCEPTED | AWAITING_INFORMATION | CREATION_IN_PROGRESS |
	 *                 DENIED | IDENTITY_VERIFICATION_IN_PROGRESS |
	 *                 IDENTITY_VERIFICATION_ABANDONED |
	 *                 IDENTITY_VERIFICATION_ERROR |
	 *                 INFORMATION_COLLECTION_IN_PROGRESS | REJECTED | UNDER_ANALYSIS.
	 * Wallet status: numeric (6 = Active payment wallet).
	 *
	 * @param string $account_status Account status.
	 * @param string $profile_status Profile status.
	 * @param string $wallet_status  Wallet status.
	 *
	 * @return array Normalized onboarding state.
	 */
	private function resolveOnboardingState( $account_status, $profile_status, $wallet_status ) {
		$wallet_status = (string) $wallet_status;

		// Hard blocks first.
		if ( 'BLOCKED' === $account_status || in_array( $wallet_status, array( '10', '12' ), true ) ) {
			return $this->onboardingState( 'blocked' );
		}

		// Rejected / denied accounts.
		if ( 'DENIED' === $account_status || in_array( $profile_status, array( 'DENIED', 'REJECTED' ), true ) ) {
			return $this->onboardingState( 'rejected' );
		}

		// Identity verification error (action needed from Lemonway/support).
		if ( 'IDENTITY_VERIFICATION_ERROR' === $profile_status ) {
			return $this->onboardingState( 'error' );
		}

		// Fully verified and able to receive payouts.
		if (
			'ACCEPTED' === $account_status &&
			'ACCEPTED' === $profile_status &&
			'6' === $wallet_status
		) {
			return $this->onboardingState( 'approved' );
		}

		// Vendor still needs to provide information/documents.
		if (
			in_array( $profile_status, array( 'AWAITING_INFORMATION', 'IDENTITY_VERIFICATION_ABANDONED' ), true ) ||
			in_array( $wallet_status, array( '2', '3', '8', '13' ), true )
		) {
			return $this->onboardingState( 'action_required' );
		}

		// Everything else is being processed by Lemonway.
		return $this->onboardingState( 'under_review' );
	}

	/**
	 * Returns the display definition for a normalized onboarding state.
	 *
	 * @param string $state Onboarding state key.
	 *
	 * @return array
	 */
	private function onboardingState( $state ) {
		$states = array(
			'not_started'     => array(
				'state'               => 'not_started',
				'tone'                => 'neutral',
				'icon'                => 'dashicons-info-outline',
				'label'               => esc_html__( 'Not connected', 'lemonway' ),
				'description'         => esc_html__( 'Connect your Lemonway account to start receiving payouts.', 'lemonway' ),
				'action_required'     => false,
				'can_accept_payments' => false,
			),
			'under_review'    => array(
				'state'               => 'under_review',
				'tone'                => 'info',
				'icon'                => 'dashicons-update',
				'label'               => esc_html__( 'Verification in progress', 'lemonway' ),
				'description'         => esc_html__( 'Your onboarding is not complete yet. Lemonway may still be waiting for information from you, or is reviewing what you submitted.', 'lemonway' ),
				'action_required'     => false,
				'can_accept_payments' => false,
			),
			'action_required' => array(
				'state'               => 'action_required',
				'tone'                => 'warning',
				'icon'                => 'dashicons-warning',
				'label'               => esc_html__( 'Action required', 'lemonway' ),
				'description'         => esc_html__( 'Some information or documents are missing. Continue the onboarding to complete verification.', 'lemonway' ),
				'action_required'     => true,
				'can_accept_payments' => false,
			),
			'approved'        => array(
				'state'               => 'approved',
				'tone'                => 'success',
				'icon'                => 'dashicons-yes-alt',
				'label'               => esc_html__( 'Connected', 'lemonway' ),
				'description'         => esc_html__( 'Your Lemonway account is verified and ready to receive payouts.', 'lemonway' ),
				'action_required'     => false,
				'can_accept_payments' => true,
			),
			'rejected'        => array(
				'state'               => 'rejected',
				'tone'                => 'danger',
				'icon'                => 'dashicons-dismiss',
				'label'               => esc_html__( 'Verification rejected', 'lemonway' ),
				'description'         => esc_html__( 'Your verification was rejected. Please contact support for assistance.', 'lemonway' ),
				'action_required'     => true,
				'can_accept_payments' => false,
			),
			'blocked'         => array(
				'state'               => 'blocked',
				'tone'                => 'danger',
				'icon'                => 'dashicons-lock',
				'label'               => esc_html__( 'Account blocked', 'lemonway' ),
				'description'         => esc_html__( 'Your account is currently blocked. Please contact support for assistance.', 'lemonway' ),
				'action_required'     => false,
				'can_accept_payments' => false,
			),
			'error'           => array(
				'state'               => 'error',
				'tone'                => 'danger',
				'icon'                => 'dashicons-warning',
				'label'               => esc_html__( 'Status unavailable', 'lemonway' ),
				'description'         => esc_html__( 'We could not retrieve your verification status right now. Please try again later.', 'lemonway' ),
				'action_required'     => false,
				'can_accept_payments' => false,
			),
		);

		$state_data = $states[ $state ] ?? $states['error'];

		// An unfinished onboarding can be continued/resumed unless it is
		// blocked or the status itself could not be retrieved.
		$state_data['can_continue_onboarding'] = in_array(
			$state_data['state'],
			array( 'under_review', 'action_required', 'rejected' ),
			true
		);

		$state_data['account_status'] = $state_data['account_status'] ?? '';
		$state_data['profile_status'] = $state_data['profile_status'] ?? '';
		$state_data['wallet_status']  = $state_data['wallet_status'] ?? '';
		$state_data['account_id']     = $state_data['account_id'] ?? '';
		$state_data['wallet_id']      = $state_data['wallet_id'] ?? '';
		$state_data['onboarding_id']  = $state_data['onboarding_id'] ?? '';

		return $state_data;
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
