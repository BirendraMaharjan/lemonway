<?php
/**
 * Lemonway Wallet link to Bank
 *
 * @version   1.0.0
 * @var $args
 *
 * @package   lemonway
 * @see       \Lemonway\App\Frontend\Templates
 */

// Initialize Lemonway Dokan integration classes.
$lw_dokan          = $args;
$lw_wallet_id      = $lw_dokan->lemonway_wallet_id;
$lw_setting_data = $lw_dokan->getLemonwaySettings();
$lw_linked_bank    = $lw_dokan->iban->isLinkedIban( $lw_wallet_id );
$lw_documents      = $lw_dokan->account->retrieveUploadDocument( $lw_wallet_id );
$lw_iban_documents = array();
if ( ! empty( $lw_documents ) && is_array( $lw_documents ) ) {
	foreach ( $lw_documents['documents'] as $document ) {
		if ( 2 === (int) $document['type'] ) {
			$lw_iban_documents = $document;
			break;
		}
	}
}
?>
<div id="lemonway-link-bank-section">


	<?php if ( $lw_linked_bank ) : ?>
		<div id="lemonway-link-bank-list">
			<?php
			lemonway()->templates()->get(
				'dokan/vendor-dashboard/settings/payment/linked-banks',
				'',
				$args
			);
			?>
		</div><!-- #lemonway-link-bank-list -->
	<?php else : ?>
		<div id="lemonway-link-bank">
			<h4><?php esc_html_e( 'Add New Account', 'lemonway' ); ?></h4>
			<?php $lw_dokan->setting_dokan->formStep( $lw_setting_data, 'iban' ); ?>

			<div class="bottom-actions">

				<!-- Connect Button -->
				<button
					class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
					type="submit"
					name="dokan_update_payment_settings"
					data-action="<?php echo esc_attr( 'bank_link' ); ?>"
				>
					<?php esc_html_e( 'Add New Bank', 'lemonway' ); ?>
				</button>

				<!-- Cancel Link -->
				<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>">
					<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
				</a>

			</div>
		</div><!-- #lemonway-link-bank -->
	<?php endif; ?>
	<?php if ( empty( $lw_iban_documents ) && ! empty( $lw_linked_bank ) ) : ?>
		<br>
		<div id="lemonway-link-bank">
			<h4><?php esc_html_e( 'Please upload your proof of IBAN for verification', 'lemonway' ); ?></h4>
			<?php $lw_dokan->setting_dokan->formStep( $lw_setting_data, 'iban_upload_document' ); ?>

			<div class="bottom-actions">

				<!-- Connect Button -->
				<button
					class="ajax_prev save dokan-btn dokan-btn-theme lemonway-save-dokan-btn"
					type="submit"
					name="dokan_update_payment_settings"
					data-action="<?php echo esc_attr( 'iban_upload_document' ); ?>"
				>
					<?php esc_html_e( 'Upload Document', 'lemonway' ); ?>
				</button>

				<!-- Cancel Link -->
				<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment' ) ); ?>">
					<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
				</a>

			</div>
		</div>
	<?php endif; ?>
</div><!-- #lemonway-link-bank-section -->