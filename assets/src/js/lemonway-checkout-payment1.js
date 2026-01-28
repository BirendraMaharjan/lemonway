/**
 * Lemonway Payment Gateway Handler for WooCommerce yml
 *
 * Handles all frontend payment processing for Lemonway gateway including:
 * - Credit card payments via Hosted Fields
 * - PayPal Smart Button integration
 * - Wire transfer processing
 *
 * Features:
 * - Robust error handling and user feedback
 * - Dynamic payment method switching
 * - Proper WooCommerce checkout integration
 * - Async payment processing with loading states
 *
 * @since 1.0.0
 * @requires jQuery, WooCommerce checkout, Lemonway Hosted Fields SDK, PayPal SDK
 */

// Import the necessary functions from wp-i18n
const { __ } = wp.i18n;

jQuery(function ($) {
	('use strict');

	// Exit early if required params are missing or not on active checkout
	if (!window.wc_checkout_params || !window.lemonway_payment) {
		return;
	}

	// Only run on the active checkout page and is is_checkout_pay_page
	if (
		!lemonway_payment.is_checkout_pay_page &&
		!lemonway_payment.is_checkout_page
	) {
		return;
	}

	const lemonwayHandler = {
		// DOM Selectors.
		checkoutForm: 'form.checkout, form#order_review',
		checkoutFormButton: '#place_order',
		loading: 'form.checkout, form#order_review',
		paypalContainerSelector: '#lemonway-paypal-button-container',
		cardContainerSelector: '#lemonway-payment-method-card-fields',

		// Payment state.
		paymentType: 'card', //'card' | 'paypal' | 'paybybank' | applepay
		paymentMethod: '',
		orderSuccessRedirectUrl: '',
		orderCancelRedirectUrl: '',
		hostedFields: null,
		isPaypalInitialized: false,
		isCardInitialized: false,
		currentOrderId: '',
		isProcessing: false,

		/**
		 * Initialize all payment methods and event handlers.
		 */
		async initialize() {
			try {
				this.clear();

				this.showLoadingState();

				// Initialize payment methods in parallel

				const results = await Promise.allSettled([
					this.initializePaypalButton(),
					this.initializeCardFields(),
					this.initializeApplePay(),
				]);

				// Log each result
				results.forEach((result, index) => {
					const method =
						index === 0
							? 'initializePaypalButton'
							: 'initializeCardFields';
					if (result.status !== 'fulfilled') {
						// eslint-disable-next-line no-console
						console.info(`❌ ${method} failed:`, result.reason);
					}
				});

				this.onSubmit();
				this.updatePaymentUI();
				this.setupPaymentMethodListeners();
			} catch (error) {
				this.handleError(`${wc_checkout_params.i18n_checkout_error}`);
				// eslint-disable-next-line no-console
				console.error('Payment initialization failed:', error);
			}
		},
		onSubmit() {
			// Handle card form submission
			$(document).on('click', this.checkoutFormButton, (e) => {
				this.selectPaymentMethod();

				if (
					(this.paymentType !== 'card' &&
						this.paymentType !== 'paybybank') ||
					!this.isLemonwaySelected()
				) {
					return;
				}
				e.preventDefault();
				if (this.paymentType === 'card') {
					this.processCardPayment();
				} else if (this.paymentType === 'paybybank') {
					this.processPaybybank();
				}
			});
		},
		init() {
			$(() => {
				this.showLoadingState();
				this.selectPaymentMethod();

				// Initialize immediately and on updates
				const doInitialize = async () => {
					await this.initialize();
					setTimeout(() => {
						this.hideLoadingState();
					}, 1000);
				};

				$(document.body).on('updated_checkout', doInitialize);
				doInitialize(); // Initial call
			});
		},

		clear() {
			// Cleanup existing instances
			if (this.isCardInitialized) {
				// Clean up hosted fields manually if needed
				$('#lemonway-card-holder-name').empty();
				$('#lemonway-card-number').empty();
				$('#lemonway-card-expiration-date').empty();
				$('#lemonway-card-cvv').empty();
				this.hostedFields = null;
				this.isCardInitialized = null;
			}

			if (this.isPaypalInitialized) {
				$(this.paypalContainerSelector).empty();
				this.isPaypalInitialized = false;
			}
		},

		/**
		 * Show loading state on checkout form
		 *
		 * @param {boolean} [removeError=false] - If true, removes any existing error or success messages from the checkout form.
		 */
		showLoadingState(removeError = false) {
			$(this.loading)
				.addClass('processing')
				.block({
					message: null,
					overlayCSS: {
						background: '#fff',
						opacity: 0.6,
					},
				});
			if (removeError) {
				// Safely remove existing notices.
				$(
					'.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success'
				).remove();
			}
		},

		/**
		 * Hide loading state on checkout form.
		 */
		hideLoadingState() {
			$(this.loading).removeClass('processing').unblock();
		},

		/**
		 * Reset order data after completion or failure.
		 */
		resetOrderData() {
			this.orderSuccessRedirectUrl = '';
			this.orderCancelRedirectUrl = '';
			this.currentOrderId = '';
			this.isProcessing = false;
		},

		/**
		 * Handle and display errors to the user.
		 *
		 * @param {string} message - Error message HTML.
		 */
		handleError(message) {
			if (this.isProcessing) {
				this.hideLoadingState();
				this.resetOrderData();
			}

			// Safely remove existing notices.
			$(
				'.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success'
			).remove();

			// Safely add new error message.
			if ($(this.checkoutForm).length) {
				let content = message;

				// Create a temporary wrapper to parse the message as HTML
				const temp = $('<div>').html(message);

				// Check for woocommerce-error class
				if (
					temp.find('.woocommerce-error').length === 0 &&
					!temp.is('.woocommerce-error')
				) {
					content = `<div class="woocommerce-error">${message}</div>`;
				}

				$(this.checkoutForm).prepend(`
					<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout">
						${content}
					</div>
				`);

				// Trigger validation.
				$(this.checkoutForm)
					.find('.input-text, select, input:checkbox')
					.trigger('validate')
					.trigger('blur');

				this.scrollToError();
			}

			$(document.body).trigger('checkout_error', [message]);
		},

		/**
		 * Scroll to the first error message.
		 */
		scrollToError() {
			const $form = $(this.checkoutForm);
			let offset = 100;
			const $header = $('#site-header');
			if ($header.length) {
				offset = $header.outerHeight() + 15;
			}
			if ($form.length) {
				$('html, body').animate(
					{ scrollTop: $form.offset().top - offset },
					1000
				);
			}
		},

		/**
		 * Update payment UI based on selected method.
		 */
		updatePaymentUI() {
			// Hide all Lemonway elements initially
			$(this.paypalContainerSelector).hide();
			$(this.cardContainerSelector).hide();

			// Exit if Lemonway not selected
			if (!this.isLemonwaySelected()) {
				$(this.checkoutFormButton).show();
				return;
			}
			// Show relevant elements based on payment type
			switch (this.paymentType) {
				case 'card':
					$(this.checkoutFormButton).show();
					$(this.cardContainerSelector).show();
					break;

				case 'paypal':
					$(this.checkoutFormButton).hide();
					$(this.paypalContainerSelector).show();
					break;

				case 'applepay':
					$('#lemonway-applepay-button').show();
					$(this.checkoutFormButton).hide();
					break;

				default:
					$(this.paypalContainerSelector).hide();
					//$(this.cardContainerSelector).hide();
					$(this.checkoutFormButton).show();
			}
		},

		/**
		 * Check if Lemonway is the selected payment method
		 *
		 * @return {boolean} payment method.
		 */
		isLemonwaySelected() {
			return this.paymentMethod === 'lemonway-gateway';
		},

		/**
		 * Select payment method and type
		 */
		selectPaymentMethod() {
			this.paymentType =
				$(this.checkoutForm)
					.find('input[name="lemonway_payment_type"]:checked')
					.val() || '';

			this.paymentMethod = $(this.checkoutForm)
				.find('input[name="payment_method"]:checked')
				.val();

			this.updatePaymentUI();
		},

		/**
		 * Setup listeners for payment method changes
		 */
		setupPaymentMethodListeners() {
			$(this.checkoutForm).on(
				'change',
				'input[name="payment_method"], input[name="lemonway_payment_type"]',
				() => {
					this.selectPaymentMethod();
				}
			);

			// Add country change listener
			$(this.checkoutForm).on('change', 'select#billing_country', () => {
				//this.handleCountryChange();
			});
		},

		async handleCountryChange() {
			this.showLoadingState();
			await this.initialize();
			this.hideLoadingState();
		},

		/**
		 * Initialize Lemonway Hosted Fields for card payments
		 */
		initializeCardFields() {
			return new Promise((resolve, reject) => {
				let retries = 0;
				const maxRetries = 10;
				const retryInterval = 500; // milliseconds

				const checkCardFieldsReady = () => {
					if (
						window.LwHostedFields &&
						typeof window.LwHostedFields.findLabelFor === 'function'
					) {
						this.isCardInitialized = true;

						const style = `
                            #text { color: black; }
                            #text.invalid { color: red; }
                            #text.valid { font-weight: bolder; }
                        `;

						const config = {
							server: {
								webkitToken:
									'Initialize via MoneyInWebInit API',
							},
							client: {
								holderName: {
									containerId: 'lemonway-card-holder-name',
									placeHolder: 'Hans Müller',
									style,
								},
								cardNumber: {
									containerId: 'lemonway-card-number',
									placeHolder: '4111 1111 1111 1111',
									style,
								},
								expirationDate: {
									containerId:
										'lemonway-card-expiration-date',
									placeHolder: 'MM/YY',
									style,
								},
								cvv: {
									containerId: 'lemonway-card-cvv',
									placeHolder: '123',
									style,
								},
							},
						};

						this.hostedFields = new LwHostedFields(config);
						this.hostedFields.mount();

						resolve();
					} else {
						retries++;
						if (retries >= maxRetries) {
							/*$('.lemonway-payment-method-card').hide(); // disable the input
							$('#lemonway-payment-type-paypal').trigger('click');*/
							reject(new Error('LwHostedFields not available.'));
						} else {
							setTimeout(checkCardFieldsReady, retryInterval);
						}
					}
				};

				checkCardFieldsReady();
			});
		},

		/**
		 * Process card payment when place order clicked
		 */
		async processCardPayment() {
			if (this.isProcessing) {
				return;
			}

			this.isProcessing = true;
			this.showLoadingState(true);

			try {
				const response = await this.submitOrderRequest();
				const result = this.processPaymentResponse(response);

				if (result && result.token) {
					await this.submitCardPayment(result.token);
				}
			} catch (error) {
				this.handleError(
					`${error.message || wc_checkout_params.i18n_checkout_error}`
				);
			}
		},
		async processApplePayPayment() {
			if (this.isProcessing) {
				return;
			}

			this.isProcessing = true;
			this.showLoadingState(true);

			try {
				const response = await this.submitOrderRequest();
				const result = this.processPaymentResponse(response);

				if (result) {
					const paymentRequest = response.apple_payment_requests;
					const session = new ApplePaySession(3, paymentRequest);
					session.onvalidatemerchant = (event) => {
						console.log('Merchant validation URL:', event.validationURL);

						// ✅ Pass the FULL session object you received from backend
						session.completeMerchantValidation(response);
					};

					session.onpaymentauthorized = async (event) => {
						try {
							const paymentData = event.payment;

							// Send payment token to backend
							const result = await fetch('/process-apple-pay', {
								method: 'POST',
								headers: { 'Content-Type': 'application/json' },
								body: JSON.stringify(paymentData)
							});

							const data = await result.json();

							if (data.success) {
								session.completePayment(ApplePaySession.STATUS_SUCCESS);
							} else {
								session.completePayment(ApplePaySession.STATUS_FAILURE);
							}
						} catch (e) {
							session.completePayment(ApplePaySession.STATUS_FAILURE);
						}
					};

					session.oncancel = () => {
						console.log('Apple Pay cancelled by user');
					};

					session.begin();
				}
			} catch (error) {
				console.log('error', error);
				this.handleError(
					`${error.message || wc_checkout_params.i18n_checkout_error}`
				);
			}
		},
		async processPaybybank() {
			if (this.isProcessing) {
				return;
			}

			this.isProcessing = true;
			this.showLoadingState(true);

			try {
				const response = await this.submitOrderRequest();
				const result = this.processPaymentResponse(response);

				if (result) {
					window.location.href = result;
				}
			} catch (error) {
				this.handleError(
					`${error.message || wc_checkout_params.i18n_checkout_error}`
				);
			}
		},

		/**
		 * Submit card payment to Lemonway
		 *
		 * @param {string} token - Payment token from order creation
		 */
		async submitCardPayment(token) {
			try {
				if (!this.hostedFields) {
					throw new Error('Hosted fields not initialized');
				}
				this.hostedFields.config.webkitToken = token;

				await this.hostedFields.submit();

				// Payment succeeded - redirect to success page
				/*if (this.orderSuccessRedirectUrl && result) {
					window.location.href = this.orderSuccessRedirectUrl;
				}*/
			} catch (error) {
				throw new Error(`Card payment failed: ${error.message}`);
			}
		},

		/**
		 * Initialize PayPal Smart Button
		 */
		initializePaypalButton() {
			return new Promise((resolve, reject) => {
				let retries = 0;
				const maxRetries = 10;
				const retryInterval = 500;
				const checkPaypalReady = () => {
					if (window.paypal && window.paypal.Buttons) {
						this.isPaypalInitialized = true;

						window.paypal
							.Buttons({
								createOrder: () => this.createPaypalOrder(),
								onApprove: (data, actions) => {
									this.isProcessing = true;
									this.approvePaypalPayment(actions);
								},
								onCancel: () => this.cancelPaypalPayment(),
								onError: (error) =>
									this.handlePaypalError(error),
								fundingSource: window.paypal.FUNDING.PAYPAL,
							})
							.render(this.paypalContainerSelector)
							.catch((error) => {
								// eslint-disable-next-line no-console
								console.error(
									'PayPal button render failed:',
									error
								);
							});

						resolve();
					} else {
						retries++;
						if (retries >= maxRetries) {
							$(this.paypalContainerSelector).hide();
							reject(new Error('PayPal SDK not available.'));
						} else {
							setTimeout(checkPaypalReady, retryInterval);
						}
					}
				};

				checkPaypalReady();
			});
		},

		initializeApplePay() {
			const button = document.getElementById('lemonway-applepay-button');

			button.addEventListener('click', () => {
				this.startApplePaySession(); // sync call
			});
		},
		startApplePaySession() {
			if (!window.ApplePaySession) {
				this.handleError('Apple Pay not available');
				return;
			}

			const paymentRequest = {
				countryCode: 'US',
				currencyCode: 'USD',
				supportedNetworks: ['visa', 'masterCard', 'amex'],
				merchantCapabilities: ['supports3DS'],
				total: {
					label: 'Santerris Marketplace',
					amount: '0.00', // TEMP — backend will confirm
				},
			};

			const session = new ApplePaySession(3, paymentRequest);

			session.onvalidatemerchant = (event) => {
				this.validateAppleMerchant(session);
			};

			session.onpaymentauthorized = (event) => {
				this.completeApplePayPayment(event, session);
			};

			session.oncancel = () => {
				this.resetOrderData();
			};

			session.begin();
		},
		async validateAppleMerchant(session) {
			try {
				const response = await this.submitOrderRequest();

				if (!response.apple_session) {
					throw new Error('Apple Pay validation failed');
				}

				this.currentOrderId = response.order_id;
				this.orderSuccessRedirectUrl = response.success_redirect;

				session.completeMerchantValidation(response.apple_session);
			} catch (e) {
				session.abort();
				this.handleError(e.message);
			}
		},
		async completeApplePayPayment(event, session) {
			try {
				const result = await $.ajax({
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
		/**
		 * Create PayPal order when button clicked
		 */
		async createPaypalOrder() {
			if (!this.isLemonwaySelected()) {
				throw new Error('Lemonway payment method not selected');
			}

			this.showLoadingState(true);

			try {
				const response = await this.submitOrderRequest();
				return this.processPaymentResponse(response);
			} catch (error) {
				this.handleError(`${error.message}`);
				throw error;
			}
		},

		/**
		 * Handle approved PayPal payment
		 *
		 * @param {Object} actions - The PayPal actions object used to capture payment.
		 */
		approvePaypalPayment(actions) {
			return new Promise((resolve) => {
				this.capturePayment(
					this.currentOrderId,
					this.orderSuccessRedirectUrl,
					actions
				)
					.then(resolve)
					.catch((error) => {
						this.handleError(`${error.message}`);
						resolve();
					});
			});
		},

		/**
		 * Handle canceled PayPal payment
		 */
		cancelPaypalPayment() {
			this.handleError(
				` ${__(
					'Your payment has been cancelled. Please try again or contact support if the issue persists.',
					'lemonway'
				)}`
			);
			this.hideLoadingState();
			this.resetOrderData();
		},

		/**
		 * Handle PayPal errors
		 *
		 * @param {Error|string} error - The error object or message to be displayed. This could be an instance of an `Error` or a string.
		 */
		handlePaypalError(error) {
			if (!$('.woocommerce-error').length) {
				this.handleError(`${error.toString()}`);
			}
			this.hideLoadingState();
			this.resetOrderData();
		},

		/**
		 * Submit order to WooCommerce
		 */
		submitOrderRequest() {
			const isPayPage = lemonway_payment.is_checkout_pay_page;
			const requestData = isPayPage
				? {
						order_id: lemonway_payment.order_id,
						action: 'lemonway_create_order',
						nonce: lemonway_payment.nonce,
						lemonway_payment_type: this.paymentType,
				  }
				: $(this.checkoutForm).serialize();

			return $.ajax({
				type: 'POST',
				url: isPayPage
					? lemonway_payment.ajaxurl
					: wc_checkout_params.checkout_url,
				data: requestData,
				dataType: 'json',
			}).fail((response, status, error) => {
				this.hideLoadingState();
				this.handleError(`${error}`);
			});
		},

		/**
		 * Process payment response from server.
		 *
		 * @param {Object} response - AJAX response from server
		 */
		processPaymentResponse(response) {
			// Handle pay page response format
			if (lemonway_payment.is_checkout_pay_page) {
				response = response.data?.data || response;
			}

			if (!response) {
				throw new Error('Empty server response');
			}

			if (response.result === 'success') {
				this.orderSuccessRedirectUrl = response.success_redirect;
				this.orderCancelRedirectUrl = response.cancel_redirect;
				this.currentOrderId = response.order_id;

				switch (response.payment_type) {
					case 'card':
						return {
							token: response.token,
							lemonway_transaction_id:
								response.lemonway_transaction_id,
						};

					case 'paypal':
						return response.paypal_order_id;

					case 'paybybank':
						return response.redirect;

					case 'applepay':
						return response;

					default:
						// eslint-disable-next-line no-console
						console.warn('Unknown payment type:', response);
						this.handleError(
							`${__(
								'Unknown payment type. Please try again or contact support if the issue persists.',
								'lemonway'
							)}`
						);
						return null;
				}
			}

			// Handle error responses
			if (response.reload) {
				window.location.reload();
			}

			if (response.refresh) {
				$(document.body).trigger('update_checkout');
			}

			throw new Error(
				response.messages ||
					response.data?.message ||
					wc_checkout_params.i18n_checkout_error
			);
		},

		/**
		 * Capture payment for PayPal orders.
		 *
		 * @param {string} orderId - The ID of the order being processed.
		 *  @param {string} successUrl - The URL to redirect to after a successful payment.
		 *   @param {Object} actions - The actions object for handling PayPal actions. It may include a restart function in case of a declined instrument.
		 */
		capturePayment(orderId, successUrl, actions) {
			this.showLoadingState();

			return $.ajax({
				type: 'POST',
				url: lemonway_payment.ajaxurl,
				data: {
					order_id: orderId,
					action: 'lemonway_capture_payment',
					nonce: lemonway_payment.nonce,
				},
				dataType: 'json',
			})
				.then((response) => {
					if (!response.success) {
						const details = response.data?.message?.details?.[0];

						if (
							details?.issue === 'INSTRUMENT_DECLINED' &&
							actions?.restart
						) {
							return actions.restart();
						}

						const errorMessage =
							details?.description ||
							response.data?.message?.message ||
							response.data?.message;
						throw new Error(errorMessage);
					}

					window.location.href = successUrl;
				})
				.catch((error) => {
					if (error.responseJSON?.reload) {
						window.location.reload();
					} else {
						error.message =
							error.message ||
							error.statusText ||
							'An unknown error occurred.';
						throw error;
					}
				});
		},
	};

	// Call it at the end.
	lemonwayHandler.init();
});
