'use strict';

const ApplePayHandler = {
	paymentType: 'applepay',
	currentOrderId: '',
	orderSuccessRedirectUrl: '',
	isProcessing: false,

	init() {
		const button = document.getElementById('lemonway-applepay-button');
		if (!button) return;

		button.addEventListener('click', () => {
			this.startApplePaySession();
		});
	},

	startApplePaySession() {
		if (!window.ApplePaySession) {
			alert('Apple Pay not available');
			return;
		}

		const paymentRequest = {
			countryCode: 'US',
			currencyCode: 'USD',
			supportedNetworks: ['visa', 'masterCard', 'amex'],
			merchantCapabilities: ['supports3DS'],
			total: { label: 'Santerris Marketplace', amount: '0.00' },
		};

		const session = new ApplePaySession(3, paymentRequest);

		session.onvalidatemerchant = (event) => this.validateMerchant(session);
		session.onpaymentauthorized = (event) => this.completePayment(event, session);
		session.oncancel = () => {
			this.resetOrderData();
		};

		session.begin();
	},

	async validateMerchant(session) {
		try {
			const response = await jQuery.ajax({
				type: 'POST',
				url: lemonway_payment.ajaxurl,
				data: {
					action: 'lemonway_create_order',
					nonce: lemonway_payment.nonce,
					lemonway_payment_type: this.paymentType,
				},
				dataType: 'json',
			});

			if (!response.apple_session) throw new Error('Apple Pay validation failed');

			this.currentOrderId = response.order_id;
			this.orderSuccessRedirectUrl = response.success_redirect;

			session.completeMerchantValidation(response.apple_session);
		} catch (e) {
			session.abort();
			console.error(e);
		}
	},

	async completePayment(event, session) {
		try {
			const result = await jQuery.ajax({
				type: 'POST',
				url: lemonway_payment.ajaxurl,
				data: {
					action: 'lemonway_process_applepay',
					nonce: lemonway_payment.nonce,
					order_id: this.currentOrderId,
					apple_pay: event.payment,
				},
				dataType: 'json',
			});

			if (result.success) {
				session.completePayment(ApplePaySession.STATUS_SUCCESS);
				window.location.href = this.orderSuccessRedirectUrl;
			} else {
				session.completePayment(ApplePaySession.STATUS_FAILURE);
			}
		} catch {
			session.completePayment(ApplePaySession.STATUS_FAILURE);
		}
	},

	resetOrderData() {
		this.currentOrderId = '';
		this.orderSuccessRedirectUrl = '';
		this.isProcessing = false;
	},
};

// Initialize immediately after DOM ready
jQuery(function ($) {
	ApplePayHandler.init();
});

// ✅ Top-level export
export { ApplePayHandler };
