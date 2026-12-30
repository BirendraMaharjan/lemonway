/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/*!****************************************************!*\
  !*** ./assets/src/js/lemonway-checkout-payment.js ***!
  \****************************************************/
/**
 * Lemonway Payment Gateway Handler for WooCommerce yml
 *
 * Handles all frontend payment processing for Lemonway gateway including:
 * - Credit card payments via Hosted Fields
 * - PayPal Smart Button integration
 * - Wire transfer processing
 * - Apple Pay integration (standard flow)
 *
 * Features:
 * - Robust error handling and user feedback
 * - Dynamic payment method switching
 * - Proper WooCommerce checkout integration
 * - Async payment processing with loading states
 * - Standard Apple Pay merchant validation flow
 *
 * @since 1.0.0
 * @requires jQuery, WooCommerce checkout, Lemonway Hosted Fields SDK, PayPal SDK, Apple Pay API
 */



// Import the necessary functions from wp-i18n
const {
  __
} = wp.i18n;
jQuery(function ($) {
  // Exit early if required params are missing or not on active checkout
  if (!window.wc_checkout_params || !window.lemonway_payment) {
    return;
  }

  // Only run on the active checkout page and is is_checkout_pay_page
  if (!lemonway_payment.is_checkout_pay_page && !lemonway_payment.is_checkout_page) {
    return;
  }
  const lemonwayHandler = {
    // ------ DOM Selectors ---------------------------------------------------
    checkoutForm: 'form.checkout, form#order_review',
    checkoutFormButton: '#place_order',
    loading: 'form.checkout, form#order_review',
    paypalContainerSelector: '#lemonway-paypal-button-container',
    applepayContainerSelector: '#lemonway-applepay-button-container',
    cardContainerSelector: '#lemonway-payment-method-card-fields',
    // ----- Payment state ------------------------------------------------------
    paymentType: 'card',
    //'card' | 'paypal' | 'paybybank' | applepay
    paymentMethod: '',
    orderSuccessRedirectUrl: '',
    orderCancelRedirectUrl: '',
    orderKey: '',
    hostedFields: null,
    isPaypalInitialized: false,
    isCardInitialized: false,
    currentOrderId: '',
    isProcessing: false,
    lemonwayWebkitToken: null,
    applePaySession: null,
    applePaymentRequest: null,
    appleSession: null,
    isPrefetching: false,
    // -------------------------------------------------------------------------
    // INIT
    // -------------------------------------------------------------------------

    /**
     * Entry point — called once on DOM ready.
     */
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
        doInitialize();
      });
    },
    /**
     * Initialize all payment methods and event handlers.
     */
    async initialize() {
      try {
        this.clear();
        this.showLoadingState();
        const initializers = [];
        if (lemonway_payment.lemonway_payments.includes('paypal')) {
          initializers.push(this.initializePaypalButton());
        }
        if (lemonway_payment.lemonway_payments.includes('card')) {
          initializers.push(this.initializeCardFields());
        }
        if (lemonway_payment.lemonway_payments.includes('applepay')) {
          initializers.push(this.initializeApplePay());
        }
        await Promise.allSettled(initializers);
        this.onSubmit();
        this.updatePaymentUI();
        this.setupPaymentMethodListeners();
      } catch (error) {
        this.handleError(`${wc_checkout_params.i18n_checkout_error}`);
        // eslint-disable-next-line no-console
        console.error(__('Payment initialization failed:', 'lemonway'), error);
      }
    },
    /**
     * Tear down existing instances before re-initializing.
     */
    clear() {
      // Cleanup existing instances
      if (this.isCardInitialized) {
        // Clean up hosted fields manually if needed
        $('#lemonway-card-holder-name').empty();
        $('#lemonway-card-number').empty();
        $('#lemonway-card-expiration-date').empty();
        $('#lemonway-card-cvv').empty();
        this.hostedFields = null;
        this.isCardInitialized = false;
      }
      if (this.isPaypalInitialized) {
        $(this.paypalContainerSelector).empty();
        this.isPaypalInitialized = false;
      }
    },
    // -------------------------------------------------------------------------
    // SUBMIT / ROUTING
    // -------------------------------------------------------------------------

    /**
     * Attach place-order click handler.
     */
    onSubmit() {
      // Handle card form submission
      $(document).on('click', this.checkoutFormButton, e => {
        this.selectPaymentMethod();
        if (!this.isLemonwaySelected()) {
          return;
        }
        if (this.paymentType === 'card' || this.paymentType === 'paybybank') {
          e.preventDefault();
        }
        if (this.paymentType === 'card') {
          this.processCardPayment();
        } else if (this.paymentType === 'paybybank') {
          this.processPaybybank();
        }
        // paypal / applepay handle their own submit triggers
      });
    },
    // -------------------------------------------------------------------------
    // UI HELPERS
    // -------------------------------------------------------------------------

    /**
     * Show loading/blocking overlay on the checkout form.
     *
     * @param {boolean} removeError - Remove existing notices when true.
     */
    showLoadingState(removeError = false) {
      $(this.loading).addClass('processing').block({
        message: null,
        overlayCSS: {
          background: '#fff',
          opacity: 0.6
        }
      });
      if (removeError) {
        // Safely remove existing notices.
        $('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success').remove();
      }
    },
    /**
     * Remove loading/blocking overlay from the checkout form.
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
      this.orderKey = '';
      this.isProcessing = false;
    },
    /**
     * Display an error notice at the top of the checkout form.
     *
     * @param {string} message - Error message (may contain HTML).
     */
    handleError(message) {
      if (this.isProcessing) {
        this.hideLoadingState();
        this.resetOrderData();
      }

      // Safely remove existing notices.
      $('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success').remove();

      // Safely add new error message.
      if ($(this.checkoutForm).length) {
        let content = message;

        // Create a temporary wrapper to parse the message as HTML
        const temp = $('<div>').html(message);

        // Check for woocommerce-error class
        if (temp.find('.woocommerce-error').length === 0 && !temp.is('.woocommerce-error')) {
          content = `<div class="woocommerce-error">${message}</div>`;
        }
        $(this.checkoutForm).prepend(`
					<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout">
						${content}
					</div>
				`);

        // Trigger validation.
        $(this.checkoutForm).find('.input-text, select, input:checkbox').trigger('validate').trigger('blur');
        this.scrollToError();
      }
      $(document.body).trigger('checkout_error', [message]);
    },
    /**
     * Smooth-scroll to the first visible error notice.
     */
    scrollToError() {
      const $form = $(this.checkoutForm);
      const $header = $('#site-header');
      const offset = $header.length ? $header.outerHeight() + 15 : 100;
      if ($form.length) {
        $('html, body').animate({
          scrollTop: $form.offset().top - offset
        }, 1000);
      }
    },
    /**
     * Show / hide payment-specific UI sections based on current paymentType.
     */
    updatePaymentUI() {
      // Hide all Lemonway elements initially
      $(this.paypalContainerSelector).hide();
      $(this.cardContainerSelector).hide();
      $(this.applepayContainerSelector).hide();

      // Exit if Lemonway not selected
      if (!this.isLemonwaySelected()) {
        $(this.checkoutFormButton).show();
        return;
      }
      $(this.checkoutFormButton).hide();
      // Show relevant elements based on payment type
      switch (this.paymentType) {
        case 'card':
          $(this.checkoutFormButton).show();
          $(this.cardContainerSelector).show();
          break;
        case 'paypal':
          $(this.paypalContainerSelector).show();
          break;
        case 'applepay':
          $(this.applepayContainerSelector).show();
          break;
        default:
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
      this.paymentType = $(this.checkoutForm).find('input[name="lemonway_payment_type"]:checked').val() || '';
      this.paymentMethod = $(this.checkoutForm).find('input[name="payment_method"]:checked').val();
      this.updatePaymentUI();
    },
    /**
     * Setup listeners for payment method changes
     */
    setupPaymentMethodListeners() {
      $(this.checkoutForm).on('change', 'input[name="payment_method"], input[name="lemonway_payment_type"]', () => {
        this.selectPaymentMethod();
      });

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
    // -------------------------------------------------------------------------
    // CARD (HOSTED FIELDS)
    // -------------------------------------------------------------------------

    /**
     * Initialize Lemonway Hosted Fields for card payments.
     *
     * @return {Promise<void>}
     */
    initializeCardFields() {
      return new Promise((resolve, reject) => {
        let retries = 0;
        const maxRetries = 10;
        const retryInterval = 500; // milliseconds

        const checkCardFieldsReady = () => {
          if (window.LwHostedFields && typeof window.LwHostedFields.findLabelFor === 'function') {
            this.isCardInitialized = true;
            const style = `
                            #text { color: black; }
                            #text.invalid { color: red; }
                            #text.valid { font-weight: bolder; }
                        `;
            const config = {
              server: {
                webkitToken: 'Initialize via MoneyInWebInit API'
              },
              client: {
                holderName: {
                  containerId: 'lemonway-card-holder-name',
                  placeHolder: 'Hans Müller',
                  style
                },
                cardNumber: {
                  containerId: 'lemonway-card-number',
                  placeHolder: '4111 1111 1111 1111',
                  style
                },
                expirationDate: {
                  containerId: 'lemonway-card-expiration-date',
                  placeHolder: 'MM/YY',
                  style
                },
                cvv: {
                  containerId: 'lemonway-card-cvv',
                  placeHolder: '123',
                  style
                }
              }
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
     * Handle the place-order click for card payments.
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
        this.handleError(`${error.message || wc_checkout_params.i18n_checkout_error}`);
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
        // Correct path inside the config object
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
    // -------------------------------------------------------------------------
    // PAY-BY-BANK
    // -------------------------------------------------------------------------
    /**
     * Handle the place-order click for pay-by-bank payments.
     */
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
        this.handleError(`${error.message || wc_checkout_params.i18n_checkout_error}`);
      }
    },
    // -------------------------------------------------------------------------
    // PAYPAL
    // -------------------------------------------------------------------------
    /**
     * Initialize PayPal Smart Button.
     *
     * @return {Promise<void>}
     */
    initializePaypalButton() {
      return new Promise((resolve, reject) => {
        let retries = 0;
        const maxRetries = 10;
        const retryInterval = 500;
        const checkPaypalReady = () => {
          if (window.paypal && window.paypal.Buttons) {
            this.isPaypalInitialized = true;
            window.paypal.Buttons({
              fundingSource: window.paypal.FUNDING.PAYPAL,
              createOrder: () => this.createPaypalOrder(),
              onApprove: (data, actions) => {
                this.isProcessing = true;
                this.approvePaypalPayment(actions);
              },
              onCancel: () => this.cancelPaypalPayment(),
              onError: error => this.handlePaypalError(error)
            }).render(this.paypalContainerSelector).catch(error => {
              // eslint-disable-next-line no-console
              console.error(__('PayPal button render failed:', 'lemonw'), error);
            });
            resolve();
          } else {
            retries++;
            if (retries >= maxRetries) {
              $(this.paypalContainerSelector).hide();
              reject(new Error(__('PayPal SDK not available.', 'lemonway')));
            } else {
              setTimeout(checkPaypalReady, retryInterval);
            }
          }
        };
        checkPaypalReady();
      });
    },
    /**
     * Called by PayPal SDK to create an order.
     *
     * @return {Promise<string>} PayPal order ID.
     */
    async createPaypalOrder() {
      if (!this.isLemonwaySelected()) {
        throw new Error(__('Lemonway payment method not selected', 'lemonway'));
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
     * Called by PayPal SDK after buyer approves payment.
     *
     * @param {Object} actions - PayPal actions (may include restart).
     * @return {Promise<void>}
     */
    approvePaypalPayment(actions) {
      return new Promise(resolve => {
        this.capturePayment(this.currentOrderId, this.orderSuccessRedirectUrl, actions).then(resolve).catch(error => {
          this.handleError(`${error.message}`);
          resolve();
        });
      });
    },
    /**
     * Called by PayPal SDK when buyer cancels.
     */
    cancelPaypalPayment() {
      this.handleError(` ${__('Your payment has been cancelled. Please try again or contact support if the issue persists.', 'lemonway')}`);
      this.hideLoadingState();
      this.resetOrderData();
    },
    /**
     * Called by PayPal SDK on unrecoverable errors.
     *
     * @param {Error} error
     */
    handlePaypalError(error) {
      if (!$('.woocommerce-error').length) {
        this.handleError(`${error.toString()}`);
      }
      this.hideLoadingState();
      this.resetOrderData();
    },
    // -------------------------------------------------------------------------
    // APPLE PAY  (standard flow)
    // -------------------------------------------------------------------------
    //
    // Correct sequence:
    //   1. Button click  → start session (no order yet)
    //   2. onvalidatemerchant → PHP calls Apple's validation URL → returns
    //                          Apple merchant session → completeMerchantValidation
    //   3. onpaymentauthorized → create WC order → capture payment via Lemonway
    //                            → completePayment(SUCCESS|FAILURE)
    //
    // -------------------------------------------------------------------------

    async getOrderPaymentRequestDate() {
      const response = await $.ajax({
        url: lemonway_payment.ajaxurl,
        type: 'POST',
        dataType: 'json',
        data: {
          action: 'get_order_payment_request_data',
          nonce: lemonway_payment.nonce
        }
      });
      if (!response.success) {
        throw new Error(response.data.message);
      }
      return response.data;
    },
    /**
     * Set up Apple Pay button if the browser / device supports it.
     */
    async initializeApplePay() {
      const button = document.getElementById('lemonway-applepay-button');
      if (!button || !window.ApplePaySession) {
        return;
      }
      if (!ApplePaySession.canMakePayments()) {
        button.style.display = 'none';
        return;
      }

      // Fetch initial Apple Pay payment request
      this.applePaymentRequest = await this.getOrderPaymentRequestDate();

      // Update payment request when checkout updates
      $('body').on('updated_checkout', async () => {
        this.applePaymentRequest = await this.getOrderPaymentRequestDate();
      });

      // Click handler
      button.addEventListener('click', async () => {
        if (this.applePaySession) {
          console.warn(__('Apple Pay already active', 'lemonway'));
          return;
        }
        this.isProcessing = true;
        this.showLoadingState(true);
        this.startApplePaySession();
      });
    },
    /**
     * Start Apple Pay session
     */
    startApplePaySession() {
      if (!window.ApplePaySession) {
        this.handleError('Apple Pay not supported');
        return;
      }
      const paymentRequest = this.applePaymentRequest;
      const session = new ApplePaySession(3, paymentRequest);
      this.applePaySession = session;

      // -------------------------------------------------
      // 1️⃣ Merchant validation
      // -------------------------------------------------
      session.onvalidatemerchant = async event => {
        try {
          // Step 1: Create order and get webkitToken from Lemonway
          const response = await this.submitOrderRequest();
          const result = this.processPaymentResponse(response);
          if (result && result.apple_session) {
            // Store webkitToken for later use
            this.lemonwayWebkitToken = result.webkitToken;
            session.completeMerchantValidation(result.apple_session);
          } else {
            throw new Error(__('Failed to initialize Apple Pay', 'lemwonway'));
          }
        } catch (error) {
          session.abort();
          this.resetApplePayState();
          this.handleError(error.message || __('Apple Pay Merchant Validation failed', 'lemonway'));
        }
      };

      // -------------------------------------------------
      // 2️⃣ Payment authorized → NOW create WC order
      // -------------------------------------------------
      session.onpaymentauthorized = async event => {
        const paymentData = event.payment;
        try {
          const response = await $.ajax({
            type: 'POST',
            url: lemonway_payment.ajaxurl,
            data: {
              action: 'lemonway_applepay_process',
              nonce: lemonway_payment.applepay_nonce,
              rawPaymentResponsePaymentData: paymentData,
              order_id: this.currentOrderId,
              order_key: this.orderKey || lemonway_payment.order_key || '',
              webkitToken: this.lemonwayWebkitToken
            },
            dataType: 'json'
          });
          if (!response.success) {
            throw new Error(response.data.message);
          }
          session.completePayment(ApplePaySession.STATUS_SUCCESS);
          window.location.href = response.data.redirectUrl;
        } catch (error) {
          session.completePayment(ApplePaySession.STATUS_FAILURE);
          this.resetApplePayState();
          this.handleError(error.message);
        }
      };
      session.oncancel = () => {
        this.resetApplePayState();
        this.handleError(__('Your payment has been cancelled.', 'lemwonay'));
      };
      session.begin();
    },
    resetApplePayState() {
      this.applePaySession = null;
    },
    // -------------------------------------------------------------------------
    // ORDER / CAPTURE REQUESTS
    // -------------------------------------------------------------------------

    /**
     * POST checkout form data to WooCommerce (or pay-page AJAX endpoint).
     *
     * @return {Promise<Object>} Raw AJAX response.
     */
    submitOrderRequest() {
      const isPayPage = lemonway_payment.is_checkout_pay_page;
      const requestData = isPayPage ? {
        order_id: lemonway_payment.order_id,
        order_key: lemonway_payment.order_key || '',
        action: 'lemonway_create_order',
        nonce: lemonway_payment.nonce,
        lemonway_payment_type: this.paymentType,
        form_data: $(this.checkoutForm).serialize()
      } : $(this.checkoutForm).serialize();
      return $.ajax({
        type: 'POST',
        url: isPayPage ? lemonway_payment.ajaxurl : wc_checkout_params.checkout_url,
        data: requestData,
        dataType: 'json'
      }).fail((response, status, error) => {
        this.hideLoadingState();
        this.handleError(`${error}`);
      });
    },
    /**
     * Normalise the server response and populate order-level state.
     *
     * @param {Object} response - Raw AJAX response.
     * @return {*} Payment-type-specific payload, or throws on failure.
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
        this.orderKey = response.order_key || lemonway_payment.order_key || this.orderKey || '';
        switch (response.payment_type) {
          case 'card':
            return {
              token: response.token,
              lemonway_transaction_id: response.lemonway_transaction_id
            };
          case 'paypal':
            return response.paypal_order_id;
          case 'paybybank':
            return response.redirect;
          case 'applepay':
            return response;
          default:
            // eslint-disable-next-line no-console
            console.warn(__('Unknown payment type:', 'lemonway'), response);
            this.handleError(`${__('Unknown payment type. Please try again or contact support if the issue persists.', 'lemonway')}`);
            return null;
        }
      }

      // Handle soft errors from WooCommerce
      if (response.reload) {
        window.location.reload();
      }
      if (response.refresh) {
        $(document.body).trigger('update_checkout');
      }
      throw new Error(response.messages || response.data?.message || wc_checkout_params.i18n_checkout_error);
    },
    /**
     * Capture a PayPal payment after buyer approval.
     *
     * @param {string} orderId    - WooCommerce order ID.
     * @param {string} successUrl - Redirect URL on success.
     * @param {Object} actions    - PayPal actions (may include restart).
     * @return {Promise<void>}
     */
    capturePayment(orderId, successUrl, actions) {
      this.showLoadingState();
      return $.ajax({
        type: 'POST',
        url: lemonway_payment.ajaxurl,
        data: {
          order_id: orderId,
          order_key: this.orderKey || lemonway_payment.order_key || '',
          action: 'lemonway_capture_payment',
          nonce: lemonway_payment.capture_nonce
        },
        dataType: 'json'
      }).then(response => {
        if (!response.success) {
          const details = response.data?.message?.details?.[0];
          if (details?.issue === 'INSTRUMENT_DECLINED' && actions?.restart) {
            return actions.restart();
          }
          const errorMessage = details?.description || response.data?.message?.message || response.data?.message;
          throw new Error(errorMessage);
        }
        window.location.href = successUrl;
      }).catch(error => {
        if (error.responseJSON?.reload) {
          window.location.reload();
        } else {
          error.message = error.message || error.statusText || 'An unknown error occurred.';
          throw error;
        }
      });
    }
  };

  // Boot.
  lemonwayHandler.init();
});
/******/ })()
;
//# sourceMappingURL=lemonway-checkout-payment.js.map