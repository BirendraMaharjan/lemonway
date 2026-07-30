<?php
/**
 * Lemonway Wallet linked bank
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 *
 * @package   lemonway
 * @version   1.0.0
 */

use Lemonway\Integrations\Gateway\Helper;

$lw_dokan       = $args['lw_dokan'];
$lw_wallet_id   = $lw_dokan->lemonway_wallet_id;
$lw_linked_bank = $lw_dokan->iban->retrieve( $lw_wallet_id );
?>

<h4><?php esc_html_e( 'Linked IBAN Account', 'lemonway' ); ?></h4>
<ul class="grid-list grid-list__iban">
	<?php
	foreach ( $lw_linked_bank as $key => $value ) :
		?>
		<li>
			<?php // phpcs:disable ?>
			<!-- <div class="link-account-status">
				<button class="link-account-deactivate" data-id="<?php /*echo $value['id'] */ ?>">
					<?php /*esc_html_e( 'Deactivate', 'lemonway' ); */ ?>
				</button>
			</div> -->
			<?php // phpcs:enable ?>
			<p>
				<strong><?php esc_html_e( 'Lemonway IBan Link Id: ', 'lemonway' ); ?></strong>
				<?php echo esc_html( $value['id'] ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Status: ', 'lemonway' ); ?></strong> <?php echo esc_html( $lw_dokan->lemonway_api->ibanStatus( $value['status'] ) ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Iban: ', 'lemonway' ); ?></strong> <?php echo esc_html( $value['iban'] ); ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Holder Name:', 'lemonway' ); ?></strong> <?php echo esc_html( $value['holder'] ); ?>
			</p>
			<p>
				<strong>
					<?php esc_html_e( 'Account Typ: ', 'lemonway' ); ?>
				</strong>
				<?php echo esc_html( $lw_dokan->lemonway_api->ibanAccountType( $value['type'] ) ); ?>
			</p>
		</li>
		<?php
	endforeach;
	?>
</ul>
<!-- Modal -->
<div id="lemonway-modal">
	<div class="modal-body">
		<div class="modal-content">
			<p>
				<?php esc_html_e( 'Are you sure you want to deactivate this account?', 'lemonway' ); ?>
			</p>
		</div>
		<div class="modal-footer">
			<button
				id="lemonway-iban-deactivation"
				data-id="">
				<?php esc_html_e( 'Yes, Deactivate', 'lemonway' ); ?>
			</button>
			<button
				id="lemonway-modal-close"
			>
				<?php esc_html_e( 'Cancel', 'lemonway' ); ?>
			</button>
		</div>
	</div>
</div>

