<?php
/**
 * Lemonway Withdraw Integration Class
 *
 * @package Lemonway
 */

declare( strict_types=1 );

namespace Lemonway\Integrations\Dokan;

use Lemonway\Integrations\Gateway\Helper;
use Lemonway\Integrations\Lemonway\Iban;
use Lemonway\Integrations\Lemonway\Payment;
use WC_Data_Exception;
use WeDevs\Dokan\Exceptions\DokanException;
use WeDevs\Dokan\Traits\RESTResponseError;
use WP_Error;

/**
 * Class Withdraw
 *
 * @package OnlinePaymentPlatformGateway\Integrations\Dokan
 */
class Withdraw extends Dokan {

	protected $iban_cache = null;

	/**
	 * Withdraw constructor.
	 *
	 * Initializes the class and hooks.
	 */
	public function init() {

		add_filter( 'dokan_get_seller_balance', array( $this, 'sellerBalance' ), PHP_INT_MAX, 1 );

		// add_filter( 'dokan_get_formatted_seller_balance', array($this, 'sellerBalance'), PHP_INT_MAX, 1 );

		// add_filter( 'dokan_withdraw_is_valid_request', array( $this, 'processWithdraw_approve' ), PHP_INT_MAX, 2 );
		add_filter( 'dokan_withdraw_manual_request_enable', array( $this, 'validateWithdrawRequest' ), PHP_INT_MAX, 1 );
		add_action( 'dokan_withdraw_content_after_balance_button', array( $this, 'renderWithdrawMessage' ), PHP_INT_MAX, 1 );
		add_action( 'dokan_withdraw_content_after_balance', array( $this, 'lemonwayBalance' ) );

		add_filter( 'dokan_after_withdraw_request', array( $this, 'processWithdraw' ), PHP_INT_MAX, 4 );
	}

	public function sellerBalance( $earning ) {
		return floor( $earning * pow( 10, wc_get_price_decimals() ) ) / pow( 10, wc_get_price_decimals() );
	}


	public function lemonwayBalance() {

		$merchant_id = Helper::getMerchantId( $this->vendor_id );
		$balance     = $this->account->getDetails( $merchant_id, 'balance' );
		if ( is_wp_error( $balance ) ) {
			esc_html_e( 'Please reload and try later.', 'lemonway' );

			return false;
		}
		?>
		<p>
			<?php esc_html_e( 'Lemonway Balance:', 'lemonway' ); ?>
			<strong
				class="lemonway-text-success"><?php echo wp_kses_post( wc_price( floatval( $balance / 100 ) ) ); ?></strong>
		</p>
		<?php
	}

	protected function getIbanStatus() {

		if ( null !== $this->iban_cache ) {
			return $this->iban_cache;
		}

		$merchant_id = Helper::getMerchantId( $this->vendor_id );
		$iban        = $this->iban->retrieve( $merchant_id );

		$this->iban_cache = $iban;

		return $iban;
	}

	public function validateWithdrawRequest( $enabled ) {

		$iban = $this->getIbanStatus();

		if ( is_wp_error( $iban ) ) {
			return false;
		}

		foreach ( $iban as $item ) {
			if ( isset( $item['status'] ) && (int) $item['status'] === 5 ) {
				return true;
			}
		}

		return false;
	}

	public function renderWithdrawMessage() {

		$iban = $this->getIbanStatus();

		if ( is_wp_error( $iban ) ) {

			if ( $iban->get_error_code() === 'lemonway_iban_retrieve_error' ) {
				$this->displayLinkBankMessage();
				return;
			}

			echo esc_html( $iban->get_error_message() );
			return;
		}

		foreach ( $iban as $item ) {
			if ( isset( $item['status'] ) && (int) $item['status'] === 5 ) {
				return; // verified → no message
			}
		}

		echo '<p class="iban-status">' .
		     esc_html__( 'IBAN has not been verified yet.', 'lemonway' ) .
		     '</p>';

		echo '<p class="iban-status">' .
		     esc_html__( 'Status: ', 'lemonway' ) .
		     esc_html( $this->lemonway_api->ibanStatus( $item['status'] ) ) .
		     '</p>';
	}

	/**
	 * Display message prompting user to link their bank account.
	 */
	public function displayLinkBankMessage() {
		esc_html_e( 'Please connect your bank account first.', 'lemonway' );

		$bank_link_url = dokan_get_navigation_url(
			                 'settings/payment-manage-lemonway-edit'
		                 ) . '?lemonway-page=bank-link';

		echo '<a href="' . esc_url( $bank_link_url ) . '" class="dokan-btn">' .
		     esc_html__( 'Link Bank', 'lemonway' ) .
		     '</a>';
	}

	public function processWithdraw( $user_id, $amount, $method, $withdraw_id ) {
		$withdraw_manager = dokan()->withdraw;
		$withdraw         = $withdraw_manager->get( $withdraw_id );

		$withdraw_charge = $withdraw->get_charge();

		$result = $this->processWithdrawApprove( $user_id, $withdraw_id, $amount, $withdraw_charge, 'Auto withdraw' );

		if ( is_wp_error( $result ) || $result !== true ) {
			$withdraw->set_status( $withdraw_manager->get_status_code( 'cancelled' ) );
			$withdraw->save();
			wp_send_json_error( $result->get_error_message() );
		}

		if ( $user_id ) {
			$withdraw->set_user_id( $user_id );
		}

		if ( $amount ) {
			$withdraw->set_amount( $amount );
		}

		if ( $method ) {
			$withdraw->set_method( $method );
		}

		if ( isset( $request['note'] ) ) {
			$withdraw->set_note( $request['note'] );
		}

		$withdraw->set_status( $withdraw_manager->get_status_code( 'approved' ) );
		$withdraw = $withdraw->save();

		if ( is_wp_error( $withdraw ) ) {
			$withdraw->set_status( $withdraw_manager->get_status_code( 'cancelled' ) );
			$withdraw->save();
			wp_send_json_error( $withdraw->get_error_message() );
		}

		wp_send_json_success( __( 'Withdraw has been successful.', 'lemonway' ) );
	}
	public function processWithdrawApprove( $seller_id, $withdraw_id, $withdraw_amount, $withdraw_charge, $withdraw_note ) {

		// check for merchant id.
		$merchant_id = Helper::getMerchantId( $seller_id );

		if ( ! $merchant_id ) {
			$message = esc_html__(
				'Withdrawal has been canceled. Reason: No Lemonway Merchant id is found',
				'lemonway'
			);

			$log_message = array(
				'Merchant ID'     => $merchant_id,
				'Withdraw ID'     => $withdraw_id,
				'Vendor ID'       => $seller_id,
				'Withdraw Amount' => $withdraw_amount,
				'Withdraw Charge' => $withdraw_charge,
				'Withdraw Note'   => $withdraw_note,
				'Message'         => $message,
			);
			$this->log( $log_message, '$merchant_id' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$iban = $this->iban->retrieve( $merchant_id );

		if ( is_wp_error( $iban ) ) {

			$message = esc_html__(
				'Withdrawal has been canceled. Reason: No Lemonway IBAN id is found.',
				'lemonway'
			);

			$log_message = array(
				'Merchant ID'     => $merchant_id,
				'Withdraw ID'     => $withdraw_id,
				'Vendor ID'       => $seller_id,
				'Withdraw Amount' => $withdraw_amount,
				'Withdraw Charge' => $withdraw_charge,
				'Withdraw Note'   => $withdraw_note,
				'Message'         => $message,
				'API Response'    => $iban,
			);
			$this->log( $log_message, '$this->iban->retrieve' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		if ( $iban[0]['status'] !== 5 ) {

			$message = esc_html__(
				'Withdrawal has been canceled. Reason: IBAN has not been verified yet.',
				'lemonway'
			);

			$log_message = array(
				'Merchant ID'     => $merchant_id,
				'Withdraw ID'     => $withdraw_id,
				'Vendor ID'       => $seller_id,
				'Withdraw Amount' => $withdraw_amount,
				'Withdraw Charge' => $withdraw_charge,
				'Withdraw Note'   => $withdraw_note,
				'Message'         => $message,
				'API Response'    => $iban,
			);
			$this->log( $log_message, '$this->iban->retrieve' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$data = array(
			'accountId'        => $merchant_id,
			'ibanId'           => $iban[0]['id'],
			'totalAmount'      => Helper::toCents( $withdraw_amount ),
			'commissionAmount' => Helper::toCents( $withdraw_charge ),
			'comment'          => "Withdraw Seller id: {$seller_id} Withdraw id: {$withdraw_id} Note: {$withdraw_note} ",
			'autoCommission'   => false,
			'reference'        => "withdraw id: {$withdraw_id}",
		);

		$lemonway_withdraw = $this->iban->withdraw( $data, $merchant_id );

		$message     = __( '$this->iban->withdraw API Data', 'lemonway' );
		$log_message = array(
			'Merchant ID'     => $merchant_id,
			'Withdraw ID'     => $withdraw_id,
			'Vendor ID'       => $seller_id,
			'Withdraw Amount' => $withdraw_amount,
			'Withdraw Charge' => $withdraw_charge,
			'Withdraw Note'   => $withdraw_note,
			'Message'         => $message,
			'API Response'    => $lemonway_withdraw,
		);
		$this->log( $log_message, '$this->iban->withdraw', 'info' );

		if ( is_wp_error( $lemonway_withdraw ) ) {
			$message  = esc_html__(
				'Withdrawal has been canceled.',
				'lemonway'
			);
			$message .= ' Reason: ';
			$message .= $this->lemonway_api->errorMessage( $lemonway_withdraw->get_error_message() );

			$log_message = array(
				'Merchant ID'     => $merchant_id,
				'Withdraw ID'     => $withdraw_id,
				'Vendor ID'       => $seller_id,
				'Withdraw Amount' => $withdraw_amount,
				'Withdraw Charge' => $withdraw_charge,
				'Withdraw Note'   => $withdraw_note,
				'Message'         => $message,
				'API Response'    => $lemonway_withdraw,
			);
			$this->log( $log_message );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );

		}

		if (
			empty( $lemonway_withdraw['transaction']['id'] ) ||
			empty( $lemonway_withdraw['transaction']['status'] ) ||
			3 !== $lemonway_withdraw['transaction']['status']
		) {

			$message  = esc_html__(
				'Withdrawal has been canceled.',
				'lemonway'
			);
			$message .= ' ';
			$message .= esc_html__( 'Reason: Withdraw status: ', 'lemonway' );
			$message .= $lemonway_withdraw['transaction']['status'];

			$log_message = array(
				'Merchant ID'     => $merchant_id,
				'Withdraw ID'     => $withdraw_id,
				'Vendor ID'       => $seller_id,
				'Withdraw Amount' => $withdraw_amount,
				'Withdraw Charge' => $withdraw_charge,
				'Withdraw Note'   => $withdraw_note,
				'Message'         => $message,
				'API Response'    => $lemonway_withdraw,
			);
			$this->log( $log_message );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$message = __( 'Withdraw has been successful.', 'lemonway' );

		$log_message = array(
			'Merchant ID'     => $merchant_id,
			'Withdraw ID'     => $withdraw_id,
			'Vendor ID'       => $seller_id,
			'Withdraw Amount' => $withdraw_amount,
			'Withdraw Charge' => $withdraw_charge,
			'Withdraw Note'   => $withdraw_note,
			'Message'         => $message,
			'API Response'    => $lemonway_withdraw,
		);
		$this->log( $log_message, 'Withdraw', 'info' );

		// Get existing transaction history from order meta.
		$existing_history = get_user_meta( $seller_id, 'lemonway_payment_withdraw_details', true );

		// Initialize history array if empty.
		if ( empty( $existing_history ) ) {
			$existing_history = array();
		}

		// Add new transaction to the history.
		$existing_history[] = $lemonway_withdraw;
		update_user_meta( $seller_id, 'lemonway_payment_withdraw_details', $existing_history );

		$seller_withdraw_ids = get_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', true ) ? get_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', true ) : array();
		if ( ! in_array( $lemonway_withdraw['transaction']['id'], $seller_withdraw_ids, true ) ) {
			$seller_withdraw_ids[] = $lemonway_withdraw['transaction']['id'];
		}
		update_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', $seller_withdraw_ids );

		return true;
	}
	public function processWithdraw_approve( $result, $args ) {
		$request = $_REQUEST;
		if ( ! isset( $request['status'] ) || $request['status'] !== 'approved' ) {
			return $result;
		}

		$seller_id            = $args['user_id'];
		$withdraw_amount      = $args['amount'];
		$withdraw_id          = $args['id'];
		$withdraw_details     = $args['id'];
		$withdraw_method      = $args['method'];
		$withdraw_charge      = $args['charge'];
		$withdraw_receivable  = $args['receivable'];
		$withdraw_charge_data = $args['charge_data'];
		$withdraw_note        = $args['note'];

		// check for merchant id.
		$merchant_id = Helper::getMerchantId( $seller_id );

		if ( ! $merchant_id ) {
			$message     = esc_html__(
				'Withdrawal has been canceled. Reason: No Lemonway Merchant id is found',
				'lemonway'
			);
			$log_message = sprintf(
				'Withdrawal ID: %s, Vendor ID: %s, Message: %s',
				absint( $withdraw_id ),
				absint( $seller_id ),
				$message
			);

			Helper::log( $log_message, 'Withdraw', 'debug', 'withdraw' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$iban = $this->iban->retrieve( $merchant_id );

		if ( is_wp_error( $iban ) ) {

			$message = esc_html__(
				'Withdrawal has been canceled. Reason: No Lemonway IBAN id is found.',
				'lemonway'
			);

			$log_message = sprintf(
				'Withdrawal ID: %s, Vendor ID: %s, Message: %s',
				absint( $withdraw_id ),
				absint( $seller_id ),
				$message
			);

			Helper::log( $log_message, 'Withdraw', 'debug', 'withdraw' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		if ( $iban[0]['status'] !== 5 ) {

			$message = esc_html__(
				'Withdrawal has been canceled. Reason: IBAN has not been verified yet.',
				'lemonway'
			);

			$log_message = sprintf(
				'Withdrawal ID: %s, Vendor ID: %s, Message: %s',
				absint( $withdraw_id ),
				absint( $seller_id ),
				$message
			);

			Helper::log( $log_message, 'Withdraw', 'debug', 'withdraw' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$data = array(
			'accountId'        => $merchant_id,
			'ibanId'           => $iban[0]['id'],
			'totalAmount'      => Helper::toCents( $withdraw_amount ),
			'commissionAmount' => Helper::toCents( $withdraw_charge ),
			'comment'          => "Withdraw Seller id: {$seller_id} Withdraw id: {$withdraw_id} Note: {$withdraw_note} ",
			'autoCommission'   => false,
			'reference'        => "withdraw id: {$withdraw_id}",
		);

		$lemonway_withdraw = $this->iban->withdraw( $data, $merchant_id );

		if ( is_wp_error( $lemonway_withdraw ) ) {

			$message  = esc_html__(
				'Withdrawal has been canceled.',
				'lemonway'
			);
			$message .= ' Reason: ';
			$message .= $this->lemonway_api->errorMessage( $lemonway_withdraw->get_error_message() );

			$log_message = sprintf(
				'Withdrawal ID: %s, Vendor ID: %s, Message: %s',
				absint( $withdraw_id ),
				absint( $seller_id ),
				$message
			);

			Helper::log( $log_message, 'Withdraw', 'debug', 'withdraw' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );

		}

		if ( ! empty( $lemonway_withdraw['id'] ) && 3 !== $lemonway_withdraw['status'] ) {

			$message  = esc_html__(
				'Withdrawal has been canceled.',
				'lemonway'
			);
			$message .= ' ';
			$message .= esc_html__( 'Reason: ', 'lemonway' );
			$message .= $lemonway_withdraw['error_message'];

			$log_message = sprintf(
				'Withdrawal ID: %s, Vendor ID: %s, Message: %s',
				absint( $withdraw_id ),
				absint( $seller_id ),
				$message
			);

			Helper::log( $log_message, 'Withdraw', 'debug', 'withdraw' );

			return new WP_Error( 'lemonway_dokan_rest_withdraw_error', wp_kses_post( $message ) );
		}

		$message = __( 'Withdraw has been successful!', 'lemonway' );

		$log_message = array(
			'Withdraw ID'  => $withdraw_id,
			'Vendor ID'    => $seller_id,
			'Message'      => $message,
			'API Response' => $lemonway_withdraw,
		);
		Helper::log( $log_message, 'Withdraw', 'info', 'withdraw' );

		// Get existing transaction history from order meta.
		$existing_history = get_user_meta( $seller_id, 'lemonway_payment_withdraw_details', true );

		// Initialize history array if empty.
		if ( empty( $existing_history ) ) {
			$existing_history = array();
		}

		// Add new transaction to the history.
		$existing_history[] = $lemonway_withdraw;
		update_user_meta( $seller_id, 'lemonway_payment_withdraw_details', $existing_history );

		$seller_withdraw_ids = get_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', true ) ? get_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', true ) : array();
		if ( ! in_array( $lemonway_withdraw['transaction']['id'], $seller_withdraw_ids, true ) ) {
			$seller_withdraw_ids[] = $lemonway_withdraw['transaction']['id'];
		}
		update_user_meta( $seller_id, 'lemonway_payment_withdraw_ids', $seller_withdraw_ids );

		return $result;
	}

	public function log( $log_message, $category = 'Withdraw', $level = 'debug' ) {
		Helper::log( $log_message, $category, $level, 'withdraw' );
	}
}
