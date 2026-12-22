<?php
/**
 * Dokan integration for Lemonway payment gateway.
 *
 * Integrates Lemonway with Dokan to manage payment settings, withdrawals, and KYC verification.
 *
 * @package   lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan;

use Lemonway\Config\Plugin;
use Lemonway\Integrations\Gateway\Helper;
use Lemonway\Integrations\Lemonway\Account;
use Lemonway\Integrations\Lemonway\Api;
use Lemonway\Integrations\Lemonway\Iban;
use Lemonway\Integrations\Lemonway\Payment;
use Lemonway\Integrations\Lemonway\Refund;


/**
 * Class Dokan
 *
 * Main class for integrating Lemonway with Dokan plugin.
 *
 * @package Lemonway\Integrations\Dokan
 */
class Dokan {

	/**
	 * Plugin metadata.
	 *
	 * @var array Contains metadata from the Plugin class.
	 */
	protected $plugin = array();

	/**
	 * Lemonway API instance.
	 *
	 * @var Api Instance of Lemonway API for payment processing.
	 */
	public $lemonway_api;

	/**
	 * Dokan settings instance.
	 *
	 * @var SettingDokan Instance of Dokan settings handler.
	 */
	public $setting_dokan = array();

	/**
	 * Account instance.
	 *
	 * @var Account Instance of Lemonway account handler.
	 */
	public $account;

	/**
	 * Instance of Iban.
	 *
	 * @var iban
	 */
	public $iban;

	/**
	 * Instance of refund.
	 *
	 * @var iban
	 */
	public $lemonway_refund;

	/**
	 * Instance of payment.
	 *
	 * @var iban
	 */
	public $lemonway_payment;

	/**
	 * Title of the plugin.
	 *
	 * @var string Represents the title of the Lemonway plugin.
	 */
	protected $title;


	/**
	 * Slug of the plugin.
	 *
	 * @var string Represents the slug of the Lemonway plugin.
	 */
	protected $slug;

	/**
	 * Holds the ID of the current vendor.
	 *
	 * @var int|null Vendor ID, or null if no vendor is logged in.
	 */
	public $vendor_id = null;

	/**
	 * Lemonway account id.
	 *
	 * @var string|null
	 */
	public $lemonway_account_id = null;

	/**
	 * Lemonway wallet id.
	 *
	 * @var string|null
	 */
	public $lemonway_wallet_id = null;

	/**
	 * Initialize the class.
	 *
	 * Sets up necessary hooks and initializes plugin dependencies.
	 *
	 * @since 1.0.0
	 */
	public function init() {

		// Defer to wp_loaded: Bootstrap instantiates classes in classmap order,
		// so Dokan::__construct() runs before BackgroundProcess::hooks() has
		// registered the lemonway_account_status_checking listener. Firing
		// do_action() there would be a no-op. By wp_loaded every listener exists.
		add_action( 'wp_loaded', array( $this, 'maybe_check_account_status' ) );

		add_filter( 'dokan_withdraw_methods', array( $this, 'registerLemonwayWithdrawMethod' ), 99 );
		add_filter( 'dokan_withdraw_method_icon', array( $this, 'getIcon' ), 10, 2 );
		add_filter( 'dokan_withdraw_method_settings_title', array( $this, 'paymentHeading' ), 10, 2 );

		add_filter( 'dokan_payment_settings_required_fields', array( $this, 'requiredFields' ), 10, 2 );
		add_filter( 'dokan_withdraw_method_additional_info', array( $this, 'additionalInfo' ), 10, 2 );

		// vendor withdraw.
		add_filter(
			'dokan_get_seller_active_withdraw_methods',
			array(
				$this,
				'customMethodInActiveWithdrawMethod',
			),
			99,
			2
		);
		add_filter(
			'dokan_withdraw_withdrawable_payment_methods',
			array(
				$this,
				'includeMethodInWithdrawMethodSection',
			)
		);

		// Remove payment nav form vendor dashboard.
		add_filter( 'dokan_get_dashboard_nav', array( $this, 'dokanNav' ) );
	}

	/**
	 * Constructor.
	 *
	 * Initializes plugin dependencies and sets up necessary hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		if ( ! class_exists( 'WeDevs_Dokan' ) ) {
			// Dokan plugin is not active.
			return;
		}

		$this->plugin              = Plugin::init();
		$this->setting_dokan       = new SettingDokan();
		$this->lemonway_api        = new Api();
		$this->account             = new Account();
		$this->lemonway_refund     = new Refund();
		$this->lemonway_payment    = new Payment();
		$this->iban                = new Iban();
		$this->vendor_id           = dokan_get_current_user_id();
		$this->lemonway_account_id = Helper::getMerchantAccountId( $this->vendor_id );
		$this->lemonway_wallet_id  = Helper::getMerchantId( $this->vendor_id );

		$this->title = $this->plugin->title();
		$this->slug  = $this->plugin->slug();
	}

	/**
	 * Sync the Lemonway wallet ID for the current vendor, if pending.
	 *
	 * Runs on wp_loaded (see init()) so BackgroundProcess is already registered.
	 */
	public function maybe_check_account_status() {
		if ( empty( $this->vendor_id ) || ! empty( $this->lemonway_wallet_id ) || empty( $this->lemonway_account_id ) ) {
			return;
		}

		do_action( 'lemonway_account_status_checking', $this->vendor_id );

		// Refresh for the remainder of this request; no exit — let the page render.
		$this->lemonway_wallet_id = Helper::getMerchantId( $this->vendor_id );
	}

	/**
	 * Dokan Nav function.
	 *
	 * @param array $urls Vendor dashboard URLs.
	 *
	 * @return array
	 */
	public function dokanNav( $urls ) {
		// $user_id = get_current_user_id();

		if ( ! dokan_is_seller_enabled( $this->vendor_id ) ) {
			unset( $urls['settings']['submenu']['payment'] );
		}

		return $urls;
	}

	public function includeMethodInWithdrawMethodSection( $methods ) {
		$methods[] = $this->slug;

		return $methods;
	}

	public function customMethodInActiveWithdrawMethod( $active_payment_methods, $vendor_id ) {
		$store_info = dokan_get_store_info( $vendor_id );

		if ( ! empty( $store_info['payment'][ $this->slug ][ Helper::getPaymentMode() ]['connected'] ) ) {
			$active_payment_methods[] = $this->slug;
		}

		return $active_payment_methods;
	}


	/**
	 * Register new withdrawal method.
	 *
	 * Adds Lemonway as a withdrawal method in Dokan.
	 *
	 * @param array $methods Available withdrawal methods.
	 *
	 * @return array Modified list of withdrawal methods.
	 */
	public function registerLemonwayWithdrawMethod( $methods ) {
		$methods[ $this->slug ] = array(
			'title'        => $this->title,
			'callback'     => array( $this, 'dokanWithdrawMethodCustom' ),
			'apply_charge' => true,
		);

		return $methods;
	}

	/**
	 * Get the withdrawal method icon.
	 *
	 * Retrieves the icon URL for Lemonway withdrawal method.
	 *
	 * @param string $method_icon Method icon URL.
	 * @param string $method_key Method key.
	 *
	 * @return string Modified method icon URL.
	 */
	public function getIcon( $method_icon, $method_key ) {
		if ( $this->slug === $method_key ) {
			$method_icon = $this->plugin->url() . '/assets/public/images/lemonway-icon.jpg';
		}

		return $method_icon;
	}

	/**
	 * Modify payment heading.
	 *
	 * Modifies the payment settings title displayed in Dokan settings.
	 *
	 * @param string $heading Current heading title.
	 * @param string $slug Slug identifier.
	 *
	 * @return string Modified heading title.
	 */
	public function paymentHeading( $heading, $slug ) {
		if ( ! in_array( $slug, array( $this->slug, $this->slug . '-edit' ), true ) ) {
			return $heading;
		}

		return $this->title . ' ' . esc_html__( 'Setting', 'lemonway' );
	}

	/**
	 * Modify required fields for payment settings.
	 *
	 * Modifies the list of required fields for Lemonway payment settings in Dokan.
	 *
	 * @param array  $required_fields Current required fields.
	 * @param string $payment_method_id Payment method identifier.
	 *
	 * @return array Modified list of required fields.
	 */
	public function requiredFields( $required_fields, $payment_method_id ) {
		if ( $this->slug === $payment_method_id ) {
			$required_fields = array( Helper::getPaymentMode() );
		}

		return $required_fields;
	}

	/**
	 * Modify additional information for payment method.
	 *
	 * Modifies additional information displayed for Lemonway payment method in Dokan.
	 *
	 * @param string $method_info Additional information HTML.
	 * @param string $method_key Method key.
	 *
	 * @return string Modified additional information HTML.
	 */
	public function additionalInfo( $method_info, $method_key ) {

		if ( $method_key !== $this->slug ) {
			return $method_info;
		}

		$status            = $this->getOnboardingStatus( $this->vendor_id );
		$connection_status = ! empty( $status['label'] )
			? $status['label']
			: ( $this->isSellerConnected()
				? esc_html__( 'Connected', 'lemonway' )
				: esc_html__( 'Not Connected', 'lemonway' ) );

		$method_info = sprintf(
			wp_kses_post( '- %1$s  : %2$s ' ),
			esc_html__( 'Connect', 'lemonway' ),
			esc_html( $connection_status )
		);

		return $method_info;
	}

	/**
	 * Returns the normalized onboarding status for a vendor.
	 *
	 * @param int|null $vendor_id Vendor ID.
	 * @param bool     $force     Whether to bypass the short-lived cache.
	 *
	 * @return array
	 */
	public function getOnboardingStatus( $vendor_id = null, $force = false ) {
		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		$account_id = Helper::getMerchantAccountId( $vendor_id );
		$wallet_id  = Helper::getMerchantId( $vendor_id );

		return $this->account->getOnboardingStatus( $account_id, $wallet_id, $force );
	}

	public function lemonwayConnectionInfo( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			return '<div class="lemonway-connection-info">
				<p>' . esc_html__( 'Vendor ID is not provided.', 'lemonway' ) . '</p>
			</div>';
		}

		// Single API request shared by all statuses (cached for 5 minutes).
		$status = $this->getOnboardingStatus( $vendor_id );

		// Resolve a human-readable label for a raw Lemonway status. Unknown
		// (e.g. newly introduced) values fall back to the raw value itself.
		$status_label = function ( $raw_value, $labels ) {
			if ( '' === (string) $raw_value ) {
				return esc_html__( 'N/A', 'lemonway' );
			}

			$label = $labels( (string) $raw_value );

			return is_array( $label ) ? (string) $raw_value : $label;
		};

		$onboarding_status = ! empty( $status['label'] )
			? $status['label']
			: esc_html__( 'N/A', 'lemonway' );

		$account_status = $status_label(
			$status['account_status'] ?? '',
			function ( $key ) {
				return $this->lemonway_api->accountStatus( $key );
			}
		);

		$profile_status = $status_label(
			$status['profile_status'] ?? '',
			function ( $key ) {
				return $this->lemonway_api->profileStatus( $key );
			}
		);

		$wallet_status = $status_label(
			$status['wallet_status'] ?? '',
			function ( $key ) {
				return $this->lemonway_api->walletStatus( $key );
			}
		);

		// Fall back to the stored user meta for caches created before the
		// IDs were added to the onboarding status array.
		$account_id    = ! empty( $status['account_id'] )
			? $status['account_id']
			: Helper::getMerchantAccountId( $vendor_id );
		$wallet_id     = ! empty( $status['wallet_id'] )
			? $status['wallet_id']
			: Helper::getMerchantId( $vendor_id );
		$onboarding_id = ! empty( $status['onboarding_id'] )
			? $status['onboarding_id']
			: '';

		$id_or_na = function ( $id ) {
			return '' !== (string) $id ? (string) $id : esc_html__( 'N/A', 'lemonway' );
		};

		return sprintf(
			'<div class="lemonway-connection-info">
						<p>
							<strong>%1$s</strong>
							<span>%2$s</span>
						</p>
						<p>
							<strong>%3$s</strong>
							<span>%4$s</span>
						</p>
						<p>
							<strong>%5$s</strong>
							<span>%6$s</span>
						</p>
						<p>
							<strong>%7$s</strong>
							<span>%8$s</span>
						</p>
						<p>
							<strong>%9$s</strong>
							<span>%10$s</span>
						</p>
						<p>
							<strong>%11$s</strong>
							<span>%12$s</span>
						</p>
						<p>
							<strong>%13$s</strong>
							<span>%14$s</span>
						</p>
					</div>',
			esc_html__( 'Onboarding Status:', 'lemonway' ),
			esc_html( $onboarding_status ),
			esc_html__( 'Account Status:', 'lemonway' ),
			esc_html( $account_status ),
			esc_html__( 'Account Profile Status:', 'lemonway' ),
			esc_html( $profile_status ),
			esc_html__( 'Wallet Status:', 'lemonway' ),
			esc_html( $wallet_status ),
			esc_html__( 'Lemonway Account ID:', 'lemonway' ),
			esc_html( $id_or_na( $account_id ) ),
			esc_html__( 'Lemonway Wallet ID:', 'lemonway' ),
			esc_html( $id_or_na( $wallet_id ) ),
			esc_html__( 'Onboarding ID:', 'lemonway' ),
			esc_html( $id_or_na( $onboarding_id ) )
		);
	}


	/**
	 * Check if a seller is connected to a payment method.
	 *
	 * Checks if the current seller is connected to the Lemonway payment method.
	 *
	 * @return bool True if connected, false otherwise.
	 */
	public function isSellerConnected( $vendor_id = null ) {
		$is_connected   = false;
		$store_id       = $vendor_id ?? dokan_get_current_user_id();
		$store_settings = get_user_meta( $store_id, 'dokan_profile_settings', true );

		if ( isset( $store_settings['payment']['lemonway'][ Helper::getPaymentMode() ]['connected'] ) && $store_settings['payment']['lemonway'][ Helper::getPaymentMode() ]['connected'] ) {
			$is_connected = true;
		}

		return $is_connected;
	}

	/**
	 * Custom callback for bank in store settings.
	 *
	 * Handles custom display for bank details in Dokan store settings.
	 *
	 * @param array $store_settings Store settings data.
	 *
	 * @return void
	 */
	public function dokanWithdrawMethodCustom( $store_settings ) {
		if ( dokan_is_seller_enabled( $this->vendor_id ) ) {
			lemonway()->templates()->get(
				'dokan/vendor-dashboard/settings/payment/payment',
				null,
				$this
			);
		} else {
			dokan_seller_not_enabled_notice();
		}
	}

	public function dokanSettingsKey() {
		return 'dokan_profile_settings';
	}

	public function getDokanSettings( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		$dokan_setting = get_user_meta( $vendor_id, $this->dokanSettingsKey(), true );

		return $dokan_setting ?? array();
	}

	public function getLemonwaySettings( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		return $this->getDokanSettings( $vendor_id )['payment'][ $this->slug ][ Helper::getPaymentMode() ] ?? array();
	}

	public function lemonwayProfileKey() {
		return 'lemonway_profile_settings_' . Helper::getPaymentMode();
	}

	public function getLemonwayProfileSetting( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		$lemonway_profile = get_user_meta( $vendor_id, $this->lemonwayProfileKey(), true );

		return is_array( $lemonway_profile ) ? $lemonway_profile : array();
	}

	public function lemonwayDocumentKey() {
		return 'lemonway_profile_document_settings_' . Helper::getPaymentMode();
	}

	public function getLemonwayDocumentSetting( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		$lemonway_profile_document = get_user_meta( $vendor_id, $this->lemonwayDocumentKey(), true );

		return is_array( $lemonway_profile_document ) ? $lemonway_profile_document : array();
	}

	public function lemonwayIbanKey() {
		return 'lemonway_profile_iban_settings_' . Helper::getPaymentMode();
	}

	public function getLemonwayIbanSetting( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		$lemonway_iban = get_user_meta( $vendor_id, $this->lemonwayIbanKey(), true );

		return is_array( $lemonway_iban ) ? $lemonway_iban : array();
	}

	public function getDocumentsHtml( $vendor_id = null, $type = null ) {
		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}
		$documents = $this->account->retrieveUploadDocument( Helper::getMerchantId( $vendor_id ) );

		if ( ! is_wp_error( $documents ) && ! empty( $documents['documents'] ) ) :
			?>
			<div class="lemonway-uploaded-document">
				<h4><?php esc_html_e( 'Updated Documents', 'lemonway' ); ?></h4>
				<ul class="grid-list">
					<?php
					foreach ( $documents['documents'] as $value ) :
						if ( $type !== null && $type !== $value['type'] ) {
							continue;
						}
						$attachment_id = Helper::getUploadDocumentPostId( $value['id'] );
						?>
						<li>
							<a href="<?php echo esc_url( wp_get_attachment_url( $attachment_id ) ); ?>" target="_blank"
								rel="noopener noreferrer">
								<h4>
									<?php echo esc_attr( $this->lemonway_api->documentTypes( $value['type'] ) ); ?>
								</h4>
							</a>
							<h6>
								<strong><?php esc_html_e( 'Status:', 'lemonway' ); ?></strong> <?php echo esc_attr( $this->lemonway_api->documentStatus( $value['status'] ) ); ?>
							</h6>
							<?php if ( ! empty( $value['comment'] ) ) : ?>
								<p>
									<strong><?php esc_html_e( 'Details:', 'lemonway' ); ?></strong> <?php echo wp_kses_post( $value['comment'] ); ?>
								</p>
							<?php endif; ?>
						</li>
						<?php
					endforeach;
					?>
				</ul>
			</div>
			<?php
		endif;
	}

	public function lemonwayBalance( $vendor_id = null ) {

		$merchant_id = Helper::getMerchantId( $vendor_id ?? $this->vendor_id );
		$balance     = $this->account->getDetails( $merchant_id, 'balance' );

		if ( is_wp_error( $balance ) ) {
			return sprintf(
				'<div class="lemonway-balance lemonway-balance-error">%s</div>',
				$balance->get_error_message()
			);
		}

		return sprintf(
			'
					<div class="lemonway-balance">
						<span class="lemonway-balance-label">%1$s</span>
						<strong class="lemonway-balance-amount lemonway-text-success">%2$s</strong>
					</div>
					',
			esc_html__( 'Lemonway Balance:', 'lemonway' ),
			wp_kses_post( wc_price( floatval( $balance / 100 ) ) )
		);
	}

	public function lemonway_admin_form_html( $vendor_id = null ) {
		?>
		<h3>
			<?php esc_html_e( 'Vendor Lemonway details', 'lemonway' ); ?>
		</h3>
		<table class="form-table dataviews-view-table">
			<tbody>

			<tr>
				<th><?php esc_html_e( 'Merchant Wallet ID', 'lemonway' ); ?></th>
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
				<th><?php esc_html_e( 'Merchant Account ID', 'lemonway' ); ?></th>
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
			<?php
			/*
			$lemonway_args = $this->getLemonwaySettings( $vendor_id );
			$this->setting_dokan->formStep( $lemonway_args, 'information', 'tr' );
			*/
			?>
			<!--<tr>
				<th colspan="2">
					<?php /*esc_html_e( 'Documents', 'lemonway' ); */ ?>
					<?php /*$this->getDocumentsHtml( $vendor_id ); */ ?>
				</th>
			</tr>-->
			</tbody>
		</table>
		<?php
	}

	public function display_lemonway_data( $vendor_id = null ) {

		if ( ! $vendor_id ) {
			$vendor_id = $this->vendor_id;
		}

		echo wp_kses_post( $this->lemonwayConnectionInfo( $vendor_id ) );

		/*
		$account_id = Helper::getMerchantAccountId( $vendor_id );
		$account    = $this->account->getLegalAccount( $account_id );

		if ( is_wp_error( $account ) ) {
			echo '<p>' . esc_html( $account->get_error_message() ) . '</p>';
			return;
		}
		*/
	}
}
