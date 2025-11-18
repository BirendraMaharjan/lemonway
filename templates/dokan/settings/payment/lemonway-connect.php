<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

/**
 * Template for dokan payment form.
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 */

use Lemonway\Integrations\Dokan\Dokan;
use Lemonway\Integrations\Dokan\SettingDokan;
use Lemonway\Integrations\Gateway\Helper;

$lemonway_dokan_setting = new SettingDokan();
$lemonway_dokan         = new Dokan();

$lemonway_is_seller_connected = $lemonway_dokan->isSellerConnected();

$lemonway_btn_text   = esc_html__( 'Continue', 'lemonway' );

?>

	<fieldset>
		<div class="dokan-lemonway-settings-form">
			<h4><?php esc_html_e( 'Information', 'lemonway' ); ?></h4>
			<?php $lemonway_dokan_setting->formStep( $args, 'information' ); ?>
		</div>
	</fieldset>

<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( ! isset( $_GET['page'] ) || 'dokan-seller-setup' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) :
	?>
	<div class="bottom-actions">

		<button class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn" type="submit"
				name="dokan_update_payment_settings" data-action="information">
			<?php echo esc_html( $lemonway_btn_text ); ?>
		</button>
		<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>">
			<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
		</a>
		<input type="hidden" name="dokan_update_payment_settings">
		<?php if ( isset( $args['connected1'] ) ) : ?>
			<button class="ajax_prev disconnect lemonway-disconnect-dokan-btn dokan-btn dokan-btn-danger"
					type="button" name="settings[lemonway][disconnect]">
				<?php esc_html_e( 'Disconnect', 'lemonway' ); ?>
			</button>
		<?php endif; ?>
	</div>
	<?php
endif;
