<?php
/**
 * Dokan Payment connect to Lemonway Account
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 *
 * @package   lemonway
 * @version   1.0.0
 */

use Lemonway\Integrations\Gateway\Helper;

// Initialize Lemonway Dokan integration classes.
$lw_dokan         = $args;
$lw_dokan_setting = $lw_dokan->setting_dokan;
$lw_setting_data  = $lw_dokan->getLemonwaySettings();

// Get merchant account details (fresh values, the constructor may have synced them).
$lw_wallet_id  = Helper::getMerchantId( $lw_dokan->vendor_id );
$lw_account_id = Helper::getMerchantAccountId( $lw_dokan->vendor_id );

// Allow the vendor to bypass the 5 minute status cache.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$lw_force_refresh = isset( $_GET['lemonway-refresh'] );

// Normalized onboarding status (single source of truth for the display).
$lw_onboarding = $lw_dokan->getOnboardingStatus( $lw_dokan->vendor_id, $lw_force_refresh );

$lw_button_text = empty( $lw_account_id ) ?
	__( 'Connect &amp; Start Lemonway Onboarding', 'lemonway' ) :
	__( 'Continue Lemonway Onboarding', 'lemonway' );

$lw_refresh_url = add_query_arg(
	'lemonway-refresh',
	'1',
	dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' )
);
?>

<!-- Onboarding Status Section -->
<div class="lemonway-onboarding-status lemonway-onboarding-status--<?php echo esc_attr( $lw_onboarding['tone'] ); ?>">
	<span class="dashicons <?php echo esc_attr( $lw_onboarding['icon'] ); ?>" aria-hidden="true"></span>
	<div class="lemonway-onboarding-status__content">
		<strong class="lemonway-onboarding-status__label"><?php echo esc_html( $lw_onboarding['label'] ); ?></strong>
		<p class="lemonway-onboarding-status__description"><?php echo esc_html( $lw_onboarding['description'] ); ?></p>
		<a href="<?php echo esc_url( $lw_refresh_url ); ?>" class="lemonway-onboarding-status__refresh">
			<?php esc_html_e( 'Refresh status', 'lemonway' ); ?>
		</a>
	</div>
</div>

<?php
if ( $lw_onboarding['can_accept_payments'] ) :
	?>
	<!-- Account Status Section -->
	<div class="lemonway-account-info">
		<div class="lemonway-account-details">
			<div class="lemonway-detail-item">
				<strong><?php esc_html_e( 'Lemonway Wallet ID:', 'lemonway' ); ?></strong>
				<span><?php echo esc_html( $lw_wallet_id ); ?></span>
			</div>
			<div class="lemonway-detail-item">
				<strong><?php esc_html_e( 'Lemonway Account ID:', 'lemonway' ); ?></strong>
				<span><?php echo esc_html( $lw_account_id ); ?></span>
			</div>
			<?php
			echo wp_kses_post( $lw_dokan->lemonwayConnectionInfo( $lw_dokan->vendor_id ) );
			?>
		</div>
	</div>
<?php elseif ( 'not_started' === $lw_onboarding['state'] ) : ?>
	<div class="lemonway-connecct-form">
		<h4><?php esc_html_e( 'Information', 'lemonway' ); ?></h4>
		<?php $lw_dokan_setting->formStep( $lw_setting_data, 'information' ); ?>
	</div>

	<div class="bottom-actions">

		<!-- Connect / Continue Button -->
		<button
			class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
			type="submit"
			name="dokan_update_payment_settings"
			data-action="information"
		>
			<?php echo esc_html( $lw_button_text ); ?>
		</button>

		<!-- Cancel Link -->
		<a
			href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>"
		>
			<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
		</a>

		<!-- Disconnect Button -->
		<?php if ( isset( $lw_setting_data['connected1'] ) ) : ?>
			<button
				class="ajax_prev disconnect lemonway-disconnect-dokan-btn dokan-btn dokan-btn-danger"
				type="button"
				name="settings[lemonway][disconnect]"
			>
				<?php esc_html_e( 'Disconnect', 'lemonway' ); ?>
			</button>
		<?php endif; ?>
	</div>
<?php elseif ( ! empty( $lw_onboarding['can_continue_onboarding'] ) ) : ?>
	<p class="lemonway-onboarding-hint">
		<?php if ( 'rejected' === $lw_onboarding['state'] ) : ?>
			<?php esc_html_e( 'Your previous verification was not accepted. Continue to the secure Lemonway form to try again, or contact support if you are unable to continue.', 'lemonway' ); ?>
		<?php elseif ( 'under_review' === $lw_onboarding['state'] ) : ?>
			<?php esc_html_e( 'Your onboarding is not complete yet. Continue to the secure Lemonway form to finish providing your information, or pick up where you left off.', 'lemonway' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Continue to the secure Lemonway form to update your information or re-upload the required documents.', 'lemonway' ); ?>
		<?php endif; ?>
	</p>

	<div class="bottom-actions">

		<!-- Resume Onboarding Button -->
		<button
			class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
			type="submit"
			name="dokan_update_payment_settings"
			data-action="resume_onboarding"
		>
			<?php echo esc_html( $lw_button_text ); ?>
		</button>

		<!-- Cancel Link -->
		<a
			href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>"
		>
			<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
		</a>

		<!-- Disconnect Button -->
		<?php if ( isset( $lw_setting_data['connected1'] ) ) : ?>
			<button
				class="ajax_prev disconnect lemonway-disconnect-dokan-btn dokan-btn dokan-btn-danger"
				type="button"
				name="settings[lemonway][disconnect]"
			>
				<?php esc_html_e( 'Disconnect', 'lemonway' ); ?>
			</button>
		<?php endif; ?>
	</div>
<?php else : ?>
	<div class="bottom-actions">
		<!-- Cancel Link -->
		<a
			href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>"
		>
			<?php esc_html_e( 'Back to payment settings', 'lemonway' ); ?>
		</a>

		<!-- Disconnect Button -->
		<?php if ( isset( $lw_setting_data['connected1'] ) ) : ?>
			<button
				class="ajax_prev disconnect lemonway-disconnect-dokan-btn dokan-btn dokan-btn-danger"
				type="button"
				name="settings[lemonway][disconnect]"
			>
				<?php esc_html_e( 'Disconnect', 'lemonway' ); ?>
			</button>
		<?php endif; ?>
	</div>
<?php endif; ?>
