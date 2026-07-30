<?php
/**
 * Lemonway
 *
 * @package   lemonway
 */

/**
 * Template for WC payment form.
 *
 * @see \Lemonway\App\Frontend\Templates
 * @var $args
 */

use Lemonway\Integrations\Gateway\Helper;

$available_payment_types = Helper::getSettings( 'payments' ) ?? array();
$is_subscription         = false;

// Cart checkout.
if ( class_exists( 'WC_Subscriptions_Cart' ) &&
	WC_Subscriptions_Cart::cart_contains_subscription() ) {

	$is_subscription = true;
} elseif ( is_checkout_pay_page() ) { // Pay for order / change payment method.
	global $wp;
	$order_id = absint( $wp->query_vars['order-pay'] ?? 0 );

	// Change payment method uses subscription ID.
	if ( isset( $_GET['change_payment_method'] ) ) {
		$subscription = wcs_get_subscription(
			absint( $_GET['change_payment_method'] )
		);

		if ( $subscription ) {
			$is_subscription = true;
		}
	} elseif ( $order_id ) {
		$lw_order = wc_get_order( $order_id );

		if ( $lw_order && wcs_order_contains_subscription( $lw_order ) ) {
			$is_subscription = true;
		}
	}
}

if ( $is_subscription ) {
	$available_payment_types = in_array( 'card', $available_payment_types, true ) ? array( 'card' ) : array();
}

$first_payment = ! empty( $available_payment_types ) && is_array( $available_payment_types ) ? reset( $available_payment_types ) : '';
?>
<?php if ( ! empty( $available_payment_types ) && is_array( $available_payment_types ) ) : ?>
	<div id="lemonway-payment-container">
		<?php if ( $is_subscription ) : ?>
			<div class="woocommerce-info">
				<?php esc_html_e( 'Your cart contains a subscription product. Only Card payment is available for subscription purchases.', 'lemonway' ); ?>
			</div>
		<?php endif; ?>
		<?php foreach ( $available_payment_types as $payment ) : ?>

			<?php
			switch ( $payment ) :

				case 'card':
					?>

					<div class="lemonway-payment-method-item lemonway-payment-method-card">

						<input
							type="radio"
							id="lemonway-payment-type-card"
							name="lemonway_payment_type"
							class="lemonway-payment-type card"
							value="card"
							<?php checked( $first_payment, 'card' ); ?>
						/>
						<label for="lemonway-payment-type-card">
							<?php echo esc_html__( 'Credit Card', 'lemonway' ); ?>
							<ul class="card-list">
								<li>
									<div
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/visa-classic-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'Visa', 'lemonway' ); ?>"></div>
								</li>
								<li>
									<div
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/mastercard-full-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'Mastercard', 'lemonway' ); ?>"></div>
								</li>
								<li>
									<div
										class="cross-line"
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/american-express-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'American Express', 'lemonway' ); ?>"
									></div>
								</li>
							</ul>
						</label>
						<div class="lemonway-payment-method-card-fields" id="lemonway-payment-method-card-fields">

							<label for="holder-name"><?php esc_html_e( "Holder's Name", 'lemonway' ); ?></label>
							<div class="field textbox" id="lemonway-card-holder-name"></div>

							<label for="card-number"><?php esc_html_e( 'Card Number', 'lemonway' ); ?></label>
							<div class="field textbox" id="lemonway-card-number"></div>

							<label for="expiration-date"><?php esc_html_e( 'Expiration Date', 'lemonway' ); ?></label>
							<div class="field textbox" id="lemonway-card-expiration-date"></div>

							<label for="cvv"><?php esc_html_e( 'CVV', 'lemonway' ); ?></label>
							<div class="field textbox" id="lemonway-card-cvv"></div>

							<!--<label for="register-card">< ?php esc_html_e("Register Card?", 'lemonway'); ?></label>
							<span class="field checkbox" id="register-card"></span>-->
						</div>
					</div>
					<?php
					break;

				case 'paypal':
					?>
					<div class="lemonway-payment-method-item lemonway-payment-method-paypal">
						<input
							type="radio"
							id="lemonway-payment-type-paypal"
							name="lemonway_payment_type"
							class="lemonway-payment-type paypal"
							value="paypal"
							<?php checked( $first_payment, 'paypal' ); ?>
						/>
						<label for="lemonway-payment-type-paypal"><?php echo esc_html__( 'Paypal', 'lemonway' ); ?>
							<ul class="card-list">
								<li>
									<div
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/paypal-3-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'Paypal', 'lemonway' ); ?>"
									></div>
								</li>
							</ul>
						</label>
					</div>
					<?php
					break;

				case 'paybybank':
					?>
					<div class="lemonway-payment-method-item lemonway-payment-method-paybybank">
						<input
							type="radio"
							id="lemonway-payment-type-paybybank"
							name="lemonway_payment_type"
							class="lemonway-payment-type paybybank"
							value="paybybank"
							<?php checked( $first_payment, 'paybybank' ); ?>
						/>
						<label
							for="lemonway-payment-type-paybybank"><?php echo esc_html__( 'Pay by bank', 'lemonway' ); ?>
							<ul class="card-list">
								<li>
									<div
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/tink-visa-black.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px; background-color: #fff; border-radius: 3px;"
										title="<?php esc_html_e( 'Tink visa', 'lemonway' ); ?>"
									></div>
								</li>
							</ul>
						</label>
					</div>
					<?php
					break;

				case 'applepay':
					?>
					<div class="lemonway-payment-method-item lemonway-payment-method-applepay">
						<input
							type="radio"
							id="lemonway-payment-type-applepay"
							name="lemonway_payment_type"
							class="lemonway-payment-type applepay"
							value="applepay"
							<?php checked( $first_payment, 'applepay' ); ?>
						/>
						<label for="lemonway-payment-type-applepay"><?php echo esc_html__( 'Apple Pay', 'lemonway' ); ?>
							<ul class="card-list">
								<li>
									<div
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/apple-pay-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'Apple Pay', 'lemonway' ); ?>"
									></div>
								</li>
								<li>
									<div
										class="cross-line"
										style="background: url('<?php echo esc_url( lemonway()->getData()['plugin_url'] . '/assets/public/svg/american-express-svgrepo-com.svg' ); ?>') no-repeat center / cover; width: 45px; height: 30px;"
										title="<?php esc_html_e( 'American Express', 'lemonway' ); ?>"
									></div>
								</li>
							</ul>
						</label>
					</div>
					<?php
					break;

			endswitch;
			?>
		<?php endforeach; ?>
	</div>
<?php endif; ?>