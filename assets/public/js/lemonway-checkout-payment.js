/******/ (() => { // webpackBootstrap
/*!****************************************************!*\
  !*** ./assets/src/js/lemonway-checkout-payment.js ***!
  \****************************************************/
function _regenerator() { /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/babel/babel/blob/main/packages/babel-helpers/LICENSE */ var e, t, r = "function" == typeof Symbol ? Symbol : {}, n = r.iterator || "@@iterator", o = r.toStringTag || "@@toStringTag"; function i(r, n, o, i) { var c = n && n.prototype instanceof Generator ? n : Generator, u = Object.create(c.prototype); return _regeneratorDefine2(u, "_invoke", function (r, n, o) { var i, c, u, f = 0, p = o || [], y = !1, G = { p: 0, n: 0, v: e, a: d, f: d.bind(e, 4), d: function d(t, r) { return i = t, c = 0, u = e, G.n = r, a; } }; function d(r, n) { for (c = r, u = n, t = 0; !y && f && !o && t < p.length; t++) { var o, i = p[t], d = G.p, l = i[2]; r > 3 ? (o = l === n) && (u = i[(c = i[4]) ? 5 : (c = 3, 3)], i[4] = i[5] = e) : i[0] <= d && ((o = r < 2 && d < i[1]) ? (c = 0, G.v = n, G.n = i[1]) : d < l && (o = r < 3 || i[0] > n || n > l) && (i[4] = r, i[5] = n, G.n = l, c = 0)); } if (o || r > 1) return a; throw y = !0, n; } return function (o, p, l) { if (f > 1) throw TypeError("Generator is already running"); for (y && 1 === p && d(p, l), c = p, u = l; (t = c < 2 ? e : u) || !y;) { i || (c ? c < 3 ? (c > 1 && (G.n = -1), d(c, u)) : G.n = u : G.v = u); try { if (f = 2, i) { if (c || (o = "next"), t = i[o]) { if (!(t = t.call(i, u))) throw TypeError("iterator result is not an object"); if (!t.done) return t; u = t.value, c < 2 && (c = 0); } else 1 === c && (t = i.return) && t.call(i), c < 2 && (u = TypeError("The iterator does not provide a '" + o + "' method"), c = 1); i = e; } else if ((t = (y = G.n < 0) ? u : r.call(n, G)) !== a) break; } catch (t) { i = e, c = 1, u = t; } finally { f = 1; } } return { value: t, done: y }; }; }(r, o, i), !0), u; } var a = {}; function Generator() {} function GeneratorFunction() {} function GeneratorFunctionPrototype() {} t = Object.getPrototypeOf; var c = [][n] ? t(t([][n]())) : (_regeneratorDefine2(t = {}, n, function () { return this; }), t), u = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(c); function f(e) { return Object.setPrototypeOf ? Object.setPrototypeOf(e, GeneratorFunctionPrototype) : (e.__proto__ = GeneratorFunctionPrototype, _regeneratorDefine2(e, o, "GeneratorFunction")), e.prototype = Object.create(u), e; } return GeneratorFunction.prototype = GeneratorFunctionPrototype, _regeneratorDefine2(u, "constructor", GeneratorFunctionPrototype), _regeneratorDefine2(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = "GeneratorFunction", _regeneratorDefine2(GeneratorFunctionPrototype, o, "GeneratorFunction"), _regeneratorDefine2(u), _regeneratorDefine2(u, o, "Generator"), _regeneratorDefine2(u, n, function () { return this; }), _regeneratorDefine2(u, "toString", function () { return "[object Generator]"; }), (_regenerator = function _regenerator() { return { w: i, m: f }; })(); }
function _regeneratorDefine2(e, r, n, t) { var i = Object.defineProperty; try { i({}, "", {}); } catch (e) { i = 0; } _regeneratorDefine2 = function _regeneratorDefine(e, r, n, t) { function o(r, n) { _regeneratorDefine2(e, r, function (e) { return this._invoke(r, n, e); }); } r ? i ? i(e, r, { value: n, enumerable: !t, configurable: !t, writable: !t }) : e[r] = n : (o("next", 0), o("throw", 1), o("return", 2)); }, _regeneratorDefine2(e, r, n, t); }
function asyncGeneratorStep(n, t, e, r, o, a, c) { try { var i = n[a](c), u = i.value; } catch (n) { return void e(n); } i.done ? t(u) : Promise.resolve(u).then(r, o); }
function _asyncToGenerator(n) { return function () { var t = this, e = arguments; return new Promise(function (r, o) { var a = n.apply(t, e); function _next(n) { asyncGeneratorStep(a, r, o, _next, _throw, "next", n); } function _throw(n) { asyncGeneratorStep(a, r, o, _next, _throw, "throw", n); } _next(void 0); }); }; }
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
 * @requires jQuery, WooCommerce checkout, Lemonway Hosted Fields SDK, PayPal SDK, Apple Pay API
 */

// Import the necessary functions from wp-i18n
var __ = wp.i18n.__;
jQuery(function ($) {
  'use strict';

  // Exit early if required params are missing or not on active checkout
  if (!window.wc_checkout_params || !window.lemonway_payment) {
    return;
  }

  // Only run on the active checkout page and is is_checkout_pay_page
  if (!lemonway_payment.is_checkout_pay_page && !lemonway_payment.is_checkout_page) {
    return;
  }
  var lemonwayHandler = {
    // DOM Selectors.
    checkoutForm: 'form.checkout, form#order_review',
    checkoutFormButton: '#place_order',
    loading: 'form.checkout, form#order_review',
    paypalContainerSelector: '#lemonway-paypal-button-container',
    cardContainerSelector: '#lemonway-payment-method-card-fields',
    // Payment state.
    paymentType: 'card',
    //'card' | 'paypal' | 'paybybank' | applepay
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
    initialize: function initialize() {
      var _this = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee() {
        var results, _t;
        return _regenerator().w(function (_context) {
          while (1) switch (_context.p = _context.n) {
            case 0:
              _context.p = 0;
              _this.clear();
              _this.showLoadingState();

              // Initialize payment methods in parallel
              _context.n = 1;
              return Promise.allSettled([_this.initializePaypalButton(), _this.initializeCardFields(), _this.initializeApplePay()]);
            case 1:
              results = _context.v;
              // Log each result
              results.forEach(function (result, index) {
                var method = index === 0 ? 'initializePaypalButton' : 'initializeCardFields';
                if (result.status !== 'fulfilled') {
                  // eslint-disable-next-line no-console
                  console.info("\u274C ".concat(method, " failed:"), result.reason);
                }
              });
              _this.onSubmit();
              _this.updatePaymentUI();
              _this.setupPaymentMethodListeners();
              _context.n = 3;
              break;
            case 2:
              _context.p = 2;
              _t = _context.v;
              _this.handleError("".concat(wc_checkout_params.i18n_checkout_error));
              // eslint-disable-next-line no-console
              console.error('Payment initialization failed:', _t);
            case 3:
              return _context.a(2);
          }
        }, _callee, null, [[0, 2]]);
      }))();
    },
    onSubmit: function onSubmit() {
      var _this2 = this;
      // Handle card form submission
      $(document).on('click', this.checkoutFormButton, function (e) {
        _this2.selectPaymentMethod();
        if (_this2.paymentType !== 'card' && _this2.paymentType !== 'paybybank' || !_this2.isLemonwaySelected()) {
          return;
        }
        e.preventDefault();
        if (_this2.paymentType === 'card') {
          _this2.processCardPayment();
        } else if (_this2.paymentType === 'paybybank') {
          _this2.processPaybybank();
        }
      });
    },
    init: function init() {
      var _this3 = this;
      $(function () {
        _this3.showLoadingState();
        _this3.selectPaymentMethod();

        // Initialize immediately and on updates
        var doInitialize = /*#__PURE__*/function () {
          var _ref = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee2() {
            return _regenerator().w(function (_context2) {
              while (1) switch (_context2.n) {
                case 0:
                  _context2.n = 1;
                  return _this3.initialize();
                case 1:
                  setTimeout(function () {
                    _this3.hideLoadingState();
                  }, 1000);
                case 2:
                  return _context2.a(2);
              }
            }, _callee2);
          }));
          return function doInitialize() {
            return _ref.apply(this, arguments);
          };
        }();
        $(document.body).on('updated_checkout', doInitialize);
        doInitialize(); // Initial call
      });
    },
    clear: function clear() {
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
    showLoadingState: function showLoadingState() {
      var removeError = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : false;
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
     * Hide loading state on checkout form.
     */
    hideLoadingState: function hideLoadingState() {
      $(this.loading).removeClass('processing').unblock();
    },
    /**
     * Reset order data after completion or failure.
     */
    resetOrderData: function resetOrderData() {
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
    handleError: function handleError(message) {
      if (this.isProcessing) {
        this.hideLoadingState();
        this.resetOrderData();
      }

      // Safely remove existing notices.
      $('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message, .is-error, .is-success').remove();

      // Safely add new error message.
      if ($(this.checkoutForm).length) {
        var content = message;

        // Create a temporary wrapper to parse the message as HTML
        var temp = $('<div>').html(message);

        // Check for woocommerce-error class
        if (temp.find('.woocommerce-error').length === 0 && !temp.is('.woocommerce-error')) {
          content = "<div class=\"woocommerce-error\">".concat(message, "</div>");
        }
        $(this.checkoutForm).prepend("\n\t\t\t\t\t<div class=\"woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout\">\n\t\t\t\t\t\t".concat(content, "\n\t\t\t\t\t</div>\n\t\t\t\t"));

        // Trigger validation.
        $(this.checkoutForm).find('.input-text, select, input:checkbox').trigger('validate').trigger('blur');
        this.scrollToError();
      }
      $(document.body).trigger('checkout_error', [message]);
    },
    /**
     * Scroll to the first error message.
     */
    scrollToError: function scrollToError() {
      var $form = $(this.checkoutForm);
      var offset = 100;
      var $header = $('#site-header');
      if ($header.length) {
        offset = $header.outerHeight() + 15;
      }
      if ($form.length) {
        $('html, body').animate({
          scrollTop: $form.offset().top - offset
        }, 1000);
      }
    },
    /**
     * Update payment UI based on selected method.
     */
    updatePaymentUI: function updatePaymentUI() {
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
    isLemonwaySelected: function isLemonwaySelected() {
      return this.paymentMethod === 'lemonway-gateway';
    },
    /**
     * Select payment method and type
     */
    selectPaymentMethod: function selectPaymentMethod() {
      this.paymentType = $(this.checkoutForm).find('input[name="lemonway_payment_type"]:checked').val() || '';
      this.paymentMethod = $(this.checkoutForm).find('input[name="payment_method"]:checked').val();
      this.updatePaymentUI();
    },
    /**
     * Setup listeners for payment method changes
     */
    setupPaymentMethodListeners: function setupPaymentMethodListeners() {
      var _this4 = this;
      $(this.checkoutForm).on('change', 'input[name="payment_method"], input[name="lemonway_payment_type"]', function () {
        _this4.selectPaymentMethod();
      });

      // Add country change listener
      $(this.checkoutForm).on('change', 'select#billing_country', function () {
        //this.handleCountryChange();
      });
    },
    handleCountryChange: function handleCountryChange() {
      var _this5 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee3() {
        return _regenerator().w(function (_context3) {
          while (1) switch (_context3.n) {
            case 0:
              _this5.showLoadingState();
              _context3.n = 1;
              return _this5.initialize();
            case 1:
              _this5.hideLoadingState();
            case 2:
              return _context3.a(2);
          }
        }, _callee3);
      }))();
    },
    /**
     * Initialize Lemonway Hosted Fields for card payments
     */
    initializeCardFields: function initializeCardFields() {
      var _this6 = this;
      return new Promise(function (resolve, reject) {
        var retries = 0;
        var maxRetries = 10;
        var retryInterval = 500; // milliseconds

        var _checkCardFieldsReady = function checkCardFieldsReady() {
          if (window.LwHostedFields && typeof window.LwHostedFields.findLabelFor === 'function') {
            _this6.isCardInitialized = true;
            var style = "\n                            #text { color: black; }\n                            #text.invalid { color: red; }\n                            #text.valid { font-weight: bolder; }\n                        ";
            var config = {
              server: {
                webkitToken: 'Initialize via MoneyInWebInit API'
              },
              client: {
                holderName: {
                  containerId: 'lemonway-card-holder-name',
                  placeHolder: 'Hans Müller',
                  style: style
                },
                cardNumber: {
                  containerId: 'lemonway-card-number',
                  placeHolder: '4111 1111 1111 1111',
                  style: style
                },
                expirationDate: {
                  containerId: 'lemonway-card-expiration-date',
                  placeHolder: 'MM/YY',
                  style: style
                },
                cvv: {
                  containerId: 'lemonway-card-cvv',
                  placeHolder: '123',
                  style: style
                }
              }
            };
            _this6.hostedFields = new LwHostedFields(config);
            _this6.hostedFields.mount();
            resolve();
          } else {
            retries++;
            if (retries >= maxRetries) {
              /*$('.lemonway-payment-method-card').hide(); // disable the input
              $('#lemonway-payment-type-paypal').trigger('click');*/
              reject(new Error('LwHostedFields not available.'));
            } else {
              setTimeout(_checkCardFieldsReady, retryInterval);
            }
          }
        };
        _checkCardFieldsReady();
      });
    },
    /**
     * Process card payment when place order clicked
     */
    processCardPayment: function processCardPayment() {
      var _this7 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee4() {
        var _response, result, _t2;
        return _regenerator().w(function (_context4) {
          while (1) switch (_context4.p = _context4.n) {
            case 0:
              if (!_this7.isProcessing) {
                _context4.n = 1;
                break;
              }
              return _context4.a(2);
            case 1:
              _this7.isProcessing = true;
              _this7.showLoadingState(true);
              _context4.p = 2;
              _context4.n = 3;
              return _this7.submitOrderRequest();
            case 3:
              _response = _context4.v;
              result = _this7.processPaymentResponse(_response);
              if (!(result && result.token)) {
                _context4.n = 4;
                break;
              }
              _context4.n = 4;
              return _this7.submitCardPayment(result.token);
            case 4:
              _context4.n = 6;
              break;
            case 5:
              _context4.p = 5;
              _t2 = _context4.v;
              _this7.handleError("".concat(_t2.message || wc_checkout_params.i18n_checkout_error));
            case 6:
              return _context4.a(2);
          }
        }, _callee4, null, [[2, 5]]);
      }))();
    },
    processPaybybank: function processPaybybank() {
      var _this8 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee5() {
        var _response2, result, _t3;
        return _regenerator().w(function (_context5) {
          while (1) switch (_context5.p = _context5.n) {
            case 0:
              if (!_this8.isProcessing) {
                _context5.n = 1;
                break;
              }
              return _context5.a(2);
            case 1:
              _this8.isProcessing = true;
              _this8.showLoadingState(true);
              _context5.p = 2;
              _context5.n = 3;
              return _this8.submitOrderRequest();
            case 3:
              _response2 = _context5.v;
              result = _this8.processPaymentResponse(_response2);
              if (result) {
                window.location.href = result;
              }
              _context5.n = 5;
              break;
            case 4:
              _context5.p = 4;
              _t3 = _context5.v;
              _this8.handleError("".concat(_t3.message || wc_checkout_params.i18n_checkout_error));
            case 5:
              return _context5.a(2);
          }
        }, _callee5, null, [[2, 4]]);
      }))();
    },
    /**
     * Submit card payment to Lemonway
     *
     * @param {string} token - Payment token from order creation
     */
    submitCardPayment: function submitCardPayment(token) {
      var _this9 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee6() {
        var _t4;
        return _regenerator().w(function (_context6) {
          while (1) switch (_context6.p = _context6.n) {
            case 0:
              _context6.p = 0;
              if (_this9.hostedFields) {
                _context6.n = 1;
                break;
              }
              throw new Error('Hosted fields not initialized');
            case 1:
              _this9.hostedFields.config.webkitToken = token;
              _context6.n = 2;
              return _this9.hostedFields.submit();
            case 2:
              _context6.n = 4;
              break;
            case 3:
              _context6.p = 3;
              _t4 = _context6.v;
              throw new Error("Card payment failed: ".concat(_t4.message));
            case 4:
              return _context6.a(2);
          }
        }, _callee6, null, [[0, 3]]);
      }))();
    },
    /**
     * Initialize PayPal Smart Button
     */
    initializePaypalButton: function initializePaypalButton() {
      var _this0 = this;
      return new Promise(function (resolve, reject) {
        var retries = 0;
        var maxRetries = 10;
        var retryInterval = 500;
        var _checkPaypalReady = function checkPaypalReady() {
          if (window.paypal && window.paypal.Buttons) {
            _this0.isPaypalInitialized = true;
            window.paypal.Buttons({
              createOrder: function createOrder() {
                return _this0.createPaypalOrder();
              },
              onApprove: function onApprove(data, actions) {
                _this0.isProcessing = true;
                _this0.approvePaypalPayment(actions);
              },
              onCancel: function onCancel() {
                return _this0.cancelPaypalPayment();
              },
              onError: function onError(error) {
                return _this0.handlePaypalError(error);
              },
              fundingSource: window.paypal.FUNDING.PAYPAL
            }).render(_this0.paypalContainerSelector).catch(function (error) {
              // eslint-disable-next-line no-console
              console.error('PayPal button render failed:', error);
            });
            resolve();
          } else {
            retries++;
            if (retries >= maxRetries) {
              $(_this0.paypalContainerSelector).hide();
              reject(new Error('PayPal SDK not available.'));
            } else {
              setTimeout(_checkPaypalReady, retryInterval);
            }
          }
        };
        _checkPaypalReady();
      });
    },
    /**
     * Create PayPal order when button clicked
     */
    createPaypalOrder: function createPaypalOrder() {
      var _this1 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee7() {
        var _response3, _t5;
        return _regenerator().w(function (_context7) {
          while (1) switch (_context7.p = _context7.n) {
            case 0:
              if (_this1.isLemonwaySelected()) {
                _context7.n = 1;
                break;
              }
              throw new Error('Lemonway payment method not selected');
            case 1:
              _this1.showLoadingState(true);
              _context7.p = 2;
              _context7.n = 3;
              return _this1.submitOrderRequest();
            case 3:
              _response3 = _context7.v;
              return _context7.a(2, _this1.processPaymentResponse(_response3));
            case 4:
              _context7.p = 4;
              _t5 = _context7.v;
              _this1.handleError("".concat(_t5.message));
              throw _t5;
            case 5:
              return _context7.a(2);
          }
        }, _callee7, null, [[2, 4]]);
      }))();
    },
    /**
     * Handle approved PayPal payment
     *
     * @param {Object} actions - The PayPal actions object used to capture payment.
     */
    approvePaypalPayment: function approvePaypalPayment(actions) {
      var _this10 = this;
      return new Promise(function (resolve) {
        _this10.capturePayment(_this10.currentOrderId, _this10.orderSuccessRedirectUrl, actions).then(resolve).catch(function (error) {
          _this10.handleError("".concat(error.message));
          resolve();
        });
      });
    },
    /**
     * Handle canceled PayPal payment
     */
    cancelPaypalPayment: function cancelPaypalPayment() {
      this.handleError(" ".concat(__('Your payment has been cancelled. Please try again or contact support if the issue persists.', 'lemonway')));
      this.hideLoadingState();
      this.resetOrderData();
    },
    /**
     * Handle PayPal errors
     *
     * @param {Error|string} error - The error object or message to be displayed. This could be an instance of an `Error` or a string.
     */
    handlePaypalError: function handlePaypalError(error) {
      if (!$('.woocommerce-error').length) {
        this.handleError("".concat(error.toString()));
      }
      this.hideLoadingState();
      this.resetOrderData();
    },
    /**
     * Initialize Apple Pay
     */
    initializeApplePay: function initializeApplePay() {
      var _this11 = this;
      var applePayButton = document.getElementById('lemonway-applepay-button');
      applePayButton.addEventListener('click', function () {
        _this11.startApplePaySession();
      });
    },
    startApplePaySession: function startApplePaySession() {
      var _this12 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee0() {
        var paymentRequest, session;
        return _regenerator().w(function (_context0) {
          while (1) switch (_context0.n) {
            case 0:
              // https://chatgpt.com/c/6979ce32-ab74-8322-b612-5afefd6affa3
              // 1️⃣ Call backend (still counts as user gesture)
              paymentRequest = {
                countryCode: 'DE',
                currencyCode: 'EUR',
                supportedNetworks: ['visa', 'masterCard', 'amex', 'discover'],
                // ✅ MUST be an ARRAY
                merchantCapabilities: ['supports3DS'],
                total: {
                  label: 'Santerris Marketplace',
                  amount: '00.00'
                }
              }; // 2️⃣ Create session
              session = new ApplePaySession(3, paymentRequest); // 3️⃣ Merchant validation
              session.onvalidatemerchant = /*#__PURE__*/_asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee8() {
                var response, apple_payment_requests, apple_session;
                return _regenerator().w(function (_context8) {
                  while (1) switch (_context8.n) {
                    case 0:
                      _context8.n = 1;
                      return _this12.submitOrderRequest();
                    case 1:
                      response = _context8.v;
                      apple_payment_requests = response.apple_payment_requests, apple_session = response.apple_session;
                      session.completeMerchantValidation(apple_session);
                    case 2:
                      return _context8.a(2);
                  }
                }, _callee8);
              }));

              // 4️⃣ Payment authorized
              session.onpaymentauthorized = /*#__PURE__*/function () {
                var _ref3 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee9(event) {
                  var payment, res, result, _t6;
                  return _regenerator().w(function (_context9) {
                    while (1) switch (_context9.p = _context9.n) {
                      case 0:
                        _context9.p = 0;
                        payment = event.payment;
                        console.log(payment);
                        _context9.n = 1;
                        return fetch('/confirm-applepay-payment', {
                          method: 'POST',
                          headers: {
                            'Content-Type': 'application/json'
                          },
                          body: JSON.stringify({
                            token: payment.token,
                            order_id: response.order_id
                          })
                        });
                      case 1:
                        res = _context9.v;
                        _context9.n = 2;
                        return res.json();
                      case 2:
                        result = _context9.v;
                        session.completePayment(result.success ? ApplePaySession.STATUS_SUCCESS : ApplePaySession.STATUS_FAILURE);
                        _context9.n = 4;
                        break;
                      case 3:
                        _context9.p = 3;
                        _t6 = _context9.v;
                        session.completePayment(ApplePaySession.STATUS_FAILURE);
                      case 4:
                        return _context9.a(2);
                    }
                  }, _callee9, null, [[0, 3]]);
                }));
                return function (_x) {
                  return _ref3.apply(this, arguments);
                };
              }();
              session.begin();
            case 1:
              return _context0.a(2);
          }
        }, _callee0);
      }))();
    },
    validateAppleMerchant: function validateAppleMerchant(session) {
      var _this13 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee1() {
        var _response4, _t7;
        return _regenerator().w(function (_context1) {
          while (1) switch (_context1.p = _context1.n) {
            case 0:
              _context1.p = 0;
              _context1.n = 1;
              return _this13.submitOrderRequest();
            case 1:
              _response4 = _context1.v;
              if (_response4.apple_session) {
                _context1.n = 2;
                break;
              }
              throw new Error('Apple Pay validation failed');
            case 2:
              _this13.currentOrderId = _response4.order_id;
              _this13.orderSuccessRedirectUrl = _response4.success_redirect;
              session.completeMerchantValidation(_response4.apple_session);
              _context1.n = 4;
              break;
            case 3:
              _context1.p = 3;
              _t7 = _context1.v;
              session.abort();
              _this13.handleError(_t7.message);
            case 4:
              return _context1.a(2);
          }
        }, _callee1, null, [[0, 3]]);
      }))();
    },
    completeApplePayPayment: function completeApplePayPayment(event, session) {
      var _this14 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee10() {
        var result, _t8;
        return _regenerator().w(function (_context10) {
          while (1) switch (_context10.p = _context10.n) {
            case 0:
              _context10.p = 0;
              _context10.n = 1;
              return $.ajax({
                type: 'POST',
                url: lemonway_payment.ajaxurl,
                data: {
                  action: 'lemonway_process_applepay',
                  nonce: lemonway_payment.nonce,
                  order_id: _this14.currentOrderId,
                  apple_pay: event.payment
                },
                dataType: 'json'
              });
            case 1:
              result = _context10.v;
              if (result.success) {
                session.completePayment(ApplePaySession.STATUS_SUCCESS);
                window.location.href = _this14.orderSuccessRedirectUrl;
              } else {
                session.completePayment(ApplePaySession.STATUS_FAILURE);
              }
              _context10.n = 3;
              break;
            case 2:
              _context10.p = 2;
              _t8 = _context10.v;
              session.completePayment(ApplePaySession.STATUS_FAILURE);
            case 3:
              return _context10.a(2);
          }
        }, _callee10, null, [[0, 2]]);
      }))();
    },
    /**
     * Submit order to WooCommerce
     */
    submitOrderRequest: function submitOrderRequest() {
      var _this15 = this;
      var isPayPage = lemonway_payment.is_checkout_pay_page;
      var requestData = isPayPage ? {
        order_id: lemonway_payment.order_id,
        action: 'lemonway_create_order',
        nonce: lemonway_payment.nonce,
        lemonway_payment_type: this.paymentType
      } : $(this.checkoutForm).serialize();
      return $.ajax({
        type: 'POST',
        url: isPayPage ? lemonway_payment.ajaxurl : wc_checkout_params.checkout_url,
        data: requestData,
        dataType: 'json'
      }).fail(function (response, status, error) {
        _this15.hideLoadingState();
        _this15.handleError("".concat(error));
      });
    },
    /**
     * Process payment response from server.
     *
     * @param {Object} response - AJAX response from server
     */
    processPaymentResponse: function processPaymentResponse(response) {
      var _response$data2;
      // Handle pay page response format
      if (lemonway_payment.is_checkout_pay_page) {
        var _response$data;
        response = ((_response$data = response.data) === null || _response$data === void 0 ? void 0 : _response$data.data) || response;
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
            console.warn('Unknown payment type:', response);
            this.handleError("".concat(__('Unknown payment type. Please try again or contact support if the issue persists.', 'lemonway')));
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
      throw new Error(response.messages || ((_response$data2 = response.data) === null || _response$data2 === void 0 ? void 0 : _response$data2.message) || wc_checkout_params.i18n_checkout_error);
    },
    /**
     * Capture payment for PayPal orders.
     *
     * @param {string} orderId - The ID of the order being processed.
     *  @param {string} successUrl - The URL to redirect to after a successful payment.
     *   @param {Object} actions - The actions object for handling PayPal actions. It may include a restart function in case of a declined instrument.
     */
    capturePayment: function capturePayment(orderId, successUrl, actions) {
      this.showLoadingState();
      return $.ajax({
        type: 'POST',
        url: lemonway_payment.ajaxurl,
        data: {
          order_id: orderId,
          action: 'lemonway_capture_payment',
          nonce: lemonway_payment.nonce
        },
        dataType: 'json'
      }).then(function (response) {
        if (!response.success) {
          var _response$data3, _response$data4, _response$data5;
          var details = (_response$data3 = response.data) === null || _response$data3 === void 0 || (_response$data3 = _response$data3.message) === null || _response$data3 === void 0 || (_response$data3 = _response$data3.details) === null || _response$data3 === void 0 ? void 0 : _response$data3[0];
          if ((details === null || details === void 0 ? void 0 : details.issue) === 'INSTRUMENT_DECLINED' && actions !== null && actions !== void 0 && actions.restart) {
            return actions.restart();
          }
          var errorMessage = (details === null || details === void 0 ? void 0 : details.description) || ((_response$data4 = response.data) === null || _response$data4 === void 0 || (_response$data4 = _response$data4.message) === null || _response$data4 === void 0 ? void 0 : _response$data4.message) || ((_response$data5 = response.data) === null || _response$data5 === void 0 ? void 0 : _response$data5.message);
          throw new Error(errorMessage);
        }
        window.location.href = successUrl;
      }).catch(function (error) {
        var _error$responseJSON;
        if ((_error$responseJSON = error.responseJSON) !== null && _error$responseJSON !== void 0 && _error$responseJSON.reload) {
          window.location.reload();
        } else {
          error.message = error.message || error.statusText || 'An unknown error occurred.';
          throw error;
        }
      });
    }
  };

  // Call it at the end.
  lemonwayHandler.init();
});
/******/ })()
;
//# sourceMappingURL=lemonway-checkout-payment.js.map