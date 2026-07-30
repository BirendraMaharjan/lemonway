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
$lw_dokan          = $args['lw_dokan'];
$lw_wallet_id      = $lw_dokan->lemonway_wallet_id;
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
			<?php $lw_dokan->setting_dokan->formStep( $args, 'iban' ); ?>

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
			<?php $lw_dokan->setting_dokan->formStep( $args, 'iban_upload_document' ); ?>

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
	<?php
	$lw_dokan->getDocumentsHtml( $lw_dokan->vendor_id );
	?>
</div><!-- #lemonway-link-bank-section -->

<style>
	#lemonway-link-bank.hide {
		display: none;
	}

	.grid-list {
		display: grid;
		grid-template-columns: repeat(2, 1fr);
		gap: 10px;
		list-style-position: inside;
		padding-left: 0;
		margin: 0;
	}

	.grid-list__iban li {
		background-color: #f0f0f0;
		border-radius: 5px;
		text-align: left;
		padding: 15px !important;
		position: relative;
	}

	.grid-list__iban li p {
		margin: 0 0 5px 0;
	}

	.link-account-deactivate {
		display: none;
		cursor: pointer;
		position: absolute;
		top: 1rem;
		right: 1rem;
	}


	.grid-list__iban li:hover .link-account-deactivate {
		display: inline-block;
	}

	#lemonway-modal {
		position: fixed;
		top: 0;
		left: 0;
		width: 100%;
		height: 100%;
		background-color: rgba(0, 0, 0, 0.5);
		display: none;
		justify-content: center;
		align-items: center;
		z-index: 9999;
	}

	#lemonway-modal.active {
		display: flex;
	}

	.modal-body {
		background: #fff;
		padding: 20px;
		border-radius: 5px;
		text-align: center;
		min-width: 480px;
		min-height: 250px;
	}

	.loading-spinner {
		border: 4px solid #f3f3f3; /* Light grey */
		border-top: 4px solid #3498db; /* Blue */
		border-radius: 50%;
		width: 50px;
		height: 50px;
		animation: spin 2s linear infinite;
	}

	@keyframes spin {
		0% {
			transform: rotate(0deg);
		}
		100% {
			transform: rotate(360deg);
		}
	}


	@media (max-width: 900px) {
		.grid-list {
			grid-template-columns: repeat(2, 1fr);
		/
		}
	}

	@media (max-width: 500px) {
		.grid-list {
			grid-template-columns: 1fr;
		}
	}

</style>