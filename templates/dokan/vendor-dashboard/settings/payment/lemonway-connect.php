<?php
/**
 * Dokan Payment connect to Lemonway Account
 *
 * @package   lemonway
 * @version   1.0.0
 */

use Lemonway\Integrations\Dokan\Dokan;
use Lemonway\Integrations\Dokan\SettingDokan;
use Lemonway\Integrations\Gateway\Helper;

// Initialize Lemonway Dokan integration classes.
$lw_dokan         = new Dokan();
$lw_dokan_setting = new SettingDokan();

// Get merchant account details
$merchant_id         = Helper::getMerchantId();
$merchant_account_id = Helper::getMerchantAccountId();
$account_status      = $lw_dokan->account->getAccountStatus( $merchant_account_id );
$is_connected        = isset( $args['connected1'] ) && $args['connected1'];

?>

<?php if ( $account_status === 'ACCEPTED' ) : ?>
	<!-- Account Status Section -->
	<div class="lemonway-account-info">
		<div class="lemonway-status-badge lemonway-status-accepted">
			<span class="dashicons dashicons-yes-alt"></span>
			<?php esc_html_e( 'Account Connected', 'lemonway' ); ?>
		</div>

		<div class="lemonway-account-details">
			<div class="lemonway-detail-item">
				<strong><?php esc_html_e( 'Wallet ID:', 'lemonway' ); ?></strong>
				<span><?php echo esc_html( $merchant_id ); ?></span>
			</div>
			<div class="lemonway-detail-item">
				<strong><?php esc_html_e( 'Account ID:', 'lemonway' ); ?></strong>
				<span><?php echo esc_html( $merchant_account_id ); ?></span>
			</div>
		</div>
	</div>
<?php else: ?>

	<div class="lemonway-connecct-form">
		<h4><?php esc_html_e( 'Information', 'lemonway' ); ?></h4>
		<?php $lw_dokan_setting->formStep( $args, 'information' ); ?>
	</div>

	<div class="bottom-actions">

		<!-- Connect Button -->
		<button
			class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
			type="submit"
			name="dokan_update_payment_settings"
			data-action="information"
		>
			<?php esc_html_e( 'Connect', 'lemonway' ); ?>
		</button>

		<!-- Cancel Link -->
		<a
			href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>"
		>
			<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
		</a>

		<!-- Disconnect Button -->
		<?php if ( isset( $args['connected1'] ) ) : ?>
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
