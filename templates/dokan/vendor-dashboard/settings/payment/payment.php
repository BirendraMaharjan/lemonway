<?php
/**
 * Lemonway Payment main template
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 *
 * @package   lemonway
 */

use Lemonway\Integrations\Dokan\Dokan;

//phpcs:ignore WordPress.Security.NonceVerification.Recommended
$lw_page = isset( $_GET['lemonway-page'] ) ? sanitize_text_field( wp_unslash( $_GET['lemonway-page'] ) ) : 'connect';
?>
	<div class="lemonway-dokan-vendor-dashboard-wrapper">
		<div>
			<div class="navigation">
				<ul>
					<li class="<?php echo ( $lw_page === 'connect' ) ? 'active' : ''; ?>">
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) ); ?>"><?php esc_html_e( 'Information', 'lemonway' ); ?></a>
					</li>
					<li class="<?php echo ( $lw_page === 'upload-document' ) ? 'active' : ''; ?>">
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) . '?lemonway-page=upload-document' ); ?>"><?php esc_html_e( 'Upload Document', 'lemonway' ); ?></a>
					</li>
					<li class="<?php echo ( $lw_page === 'bank-link' ) ? 'active' : ''; ?>">
						<a href="<?php echo esc_url( dokan_get_navigation_url( 'settings/payment-manage-lemonway-edit' ) . '?lemonway-page=bank-link' ); ?>"><?php esc_html_e( 'Link Bank', 'lemonway' ); ?></a>
					</li>
				</ul>
			</div>
			<div>
				<?php
				$lw_dokan         = new Dokan();
				$lw_status = $lw_dokan->lemonway_api->apiErrorMessage();
				if ( $lw_status ) {
					echo '<p>' . esc_html__( "We’re having trouble connecting right now. Please reload the page and try again.", 'lemonway' ) . '</p>';
					return;
				}

				// Prepare args for template
				$args = array(
					'lw_dokan' => $lw_dokan, // pass the object here
					// other variables you want to pass can go here
				);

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
