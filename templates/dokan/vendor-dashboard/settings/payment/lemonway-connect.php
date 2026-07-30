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
$lw_dokan         = $args['lw_dokan'];
$lw_dokan_setting = $lw_dokan->setting_dokan;

// Normalize args first.
$args = is_array( $args ) &&
		isset( $args['payment']['lemonway'][ Helper::getPaymentMode() ] ) ?
		$args['payment']['lemonway'][ Helper::getPaymentMode() ] : array();

// Get merchant account details.
$lw_wallet_id      = $lw_dokan->lemonway_wallet_id;
$lw_account_id     = $lw_dokan->lemonway_account_id;
$lw_account_status = $lw_dokan->account->getAccountStatus( $lw_account_id );

$lw_button_text = empty( $lw_account_id ) ?
	__( 'Connect &amp; Start Lemonway Onboarding', 'lemonway' ) :
	__( 'Continue Lemonway Onboarding', 'lemonway' );

$is_connected = isset( $args['connected'] ) && $args['connected'];

?>

<?php
if ( $lw_account_status === 'ACCEPTED' ) :
	?>
	<!-- Account Status Section -->
	<div class="lemonway-account-info">
		<div class="lemonway-status-badge lemonway-status-accepted">
			<span class="dashicons dashicons-yes-alt"></span>
			<?php esc_html_e( 'Account Connected', 'lemonway' ); ?>
		</div>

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
<?php else : ?>


		<div class="lemonway-connecct-form" style="<?php echo ! empty( $lw_account_id ) ? ' display: none' : ''; ?>">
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
			<?php echo esc_html( $lw_button_text ); ?>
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

<?php
$lw_dokan->getDocumentsHtml( $lw_dokan->vendor_id );
?>