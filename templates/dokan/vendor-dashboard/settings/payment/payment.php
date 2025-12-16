<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

/**
 * Template for dokan payment option.
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 */
?>
	<div class="lemonway-dokan-settings-payment dokan-lemonway-settings-template">
		<div>
			<div class="navigation">
				<ul>
					<li>
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ); ?>"><?php esc_html_e( 'Information', 'lemonway' ); ?></a>
					</li>
					<li>
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) . '?lemonway-page=upload-document' ); ?>"><?php esc_html_e( 'Upload Document', 'lemonway' ); ?></a>
					</li>
					<li>
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) . '?lemonway-page=bank-link' ); ?>"><?php esc_html_e( 'Link Bank', 'lemonway' ); ?></a>
					</li>
				</ul>
			</div>
			<div>
				<?php
				//phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$lw_page = isset( $_GET['lemonway-page'] ) ? sanitize_text_field( wp_unslash( $_GET['lemonway-page'] ) ) : 'connect';

				lemonway()->templates()->get(
					'dokan/vendor-dashboard/settings/payment/lemonway',
					$lw_page,
					$args
				);
				?>
			</div>
		</div>
	</div>
<?php
