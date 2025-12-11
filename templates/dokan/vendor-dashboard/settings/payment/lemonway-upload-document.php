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
use Lemonway\Integrations\Dokan\SettingDokan;

$lemonway_dokan_setting = new SettingDokan();

?>

	<fieldset>
		<div class="dokan-lemonway-settings-form">
			<h4><?php esc_html_e( 'Information', 'lemonway' ); ?></h4>
			<?php $lemonway_dokan_setting->formStep( $args, 'upload' ); ?>
		</div>
	</fieldset>

<div class="bottom-actions">
	<button class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn" type="submit"
	        name="dokan_update_payment_settings" data-action="<?php echo esc_attr( 'upload_document' ); ?>">
		<?php esc_html_e( 'Upload', 'lemonway' ); ?>
	</button>
	<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>">
		<?php esc_html_e( 'Cancle', 'lemonway' ); ?>
	</a>
</div>
