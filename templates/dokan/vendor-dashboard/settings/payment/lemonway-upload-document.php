<?php
/**
 * Lemonway Wallet upload documents
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 *
 * @package   lemonway
 * @version   1.0.0
 */

use Lemonway\Integrations\Dokan\Dokan;
use Lemonway\Integrations\Gateway\Helper;


$lw_dokan         = new Dokan();
$lw_dokan_setting = $lw_dokan->setting_dokan;

?>

<fieldset>
	<div class="dokan-lemonway-settings-form">
		<h4><?php esc_html_e( 'Information', 'lemonway' ); ?></h4>
		<?php $lw_dokan_setting->formStep( $args, 'upload' ); ?>
	</div>
</fieldset>

<div class="bottom-actions">
	<button
		class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
		type="submit"
		name="dokan_update_payment_settings"
		data-action="<?php echo esc_attr( 'upload_document' ); ?>"
	>
		<?php esc_html_e( 'Upload', 'lemonway' ); ?>
	</button>
	<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>">
		<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
	</a>
</div>

<div>
	<?php
	$lw_dokan->getDocumentsHtml( $lw_dokan->vendor_id );
	?>
