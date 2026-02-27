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
function _regenerator() { /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/babel/babel/blob/main/packages/babel-helpers/LICENSE */ var e, t, r = "function" == typeof Symbol ? Symbol : {}, n = r.iterator || "@@iterator", o = r.toStringTag || "@@toStringTag"; function i(r, n, o, i) { var c = n && n.prototype instanceof Generator ? n : Generator, u = Object.create(c.prototype); return _regeneratorDefine2(u, "_invoke", function (r, n, o) { var i, c, u, f = 0, p = o || [], y = !1, G = { p: 0, n: 0, v: e, a: d, f: d.bind(e, 4), d: function d(t, r) { return i = t, c = 0, u = e, G.n = r, a; } }; function d(r, n) { for (c = r, u = n, t = 0; !y && f && !o && t < p.length; t++) { var o, i = p[t], d = G.p, l = i[2]; r > 3 ? (o = l === n) && (u = i[(c = i[4]) ? 5 : (c = 3, 3)], i[4] = i[5] = e) : i[0] <= d && ((o = r < 2 && d < i[1]) ? (c = 0, G.v = n, G.n = i[1]) : d < l && (o = r < 3 || i[0] > n || n > l) && (i[4] = r, i[5] = n, G.n = l, c = 0)); } if (o || r > 1) return a; throw y = !0, n; } return function (o, p, l) { if (f > 1) throw TypeError("Generator is already running"); for (y && 1 === p && d(p, l), c = p, u = l; (t = c < 2 ? e : u) || !y;) { i || (c ? c < 3 ? (c > 1 && (G.n = -1), d(c, u)) : G.n = u : G.v = u); try { if (f = 2, i) { if (c || (o = "next"), t = i[o]) { if (!(t = t.call(i, u))) throw TypeError("iterator result is not an object"); if (!t.done) return t; u = t.value, c < 2 && (c = 0); } else 1 === c && (t = i.return) && t.call(i), c < 2 && (u = TypeError("The iterator does not provide a '" + o + "' method"), c = 1); i = e; } else if ((t = (y = G.n < 0) ? u : r.call(n, G)) !== a) break; } catch (t) { i = e, c = 1, u = t; } finally { f = 1; } } return { value: t, done: y }; }; }(r, o, i), !0), u; } var a = {}; function Generator() {} function GeneratorFunction() {} function GeneratorFunctionPrototype() {} t = Object.getPrototypeOf; var c = [][n] ? t(t([][n]())) : (_regeneratorDefine2(t = {}, n, function () { return this; }), t), u = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(c); function f(e) { return Object.setPrototypeOf ? Object.setPrototypeOf(e, GeneratorFunctionPrototype) : (e.__proto__ = GeneratorFunctionPrototype, _regeneratorDefine2(e, o, "GeneratorFunction")), e.prototype = Object.create(u), e; } return GeneratorFunction.prototype = GeneratorFunctionPrototype, _regeneratorDefine2(u, "constructor", GeneratorFunctionPrototype), _regeneratorDefine2(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = "GeneratorFunction", _regeneratorDefine2(GeneratorFunctionPrototype, o, "GeneratorFunction"), _regeneratorDefine2(u), _regeneratorDefine2(u, o, "Generator"), _regeneratorDefine2(u, n, function () { return this; }), _regeneratorDefine2(u, "toString", function () { return "[object Generator]"; }), (_regenerator = function _regenerator() { return { w: i, m: f }; })(); }
function _regeneratorDefine2(e, r, n, t) { var i = Object.defineProperty; try { i({}, "", {}); } catch (e) { i = 0; } _regeneratorDefine2 = function _regeneratorDefine(e, r, n, t) { function o(r, n) { _regeneratorDefine2(e, r, function (e) { return this._invoke(r, n, e); }); } r ? i ? i(e, r, { value: n, enumerable: !t, configurable: !t, writable: !t }) : e[r] = n : (o("next", 0), o("throw", 1), o("return", 2)); }, _regeneratorDefine2(e, r, n, t); }
function asyncGeneratorStep(n, t, e, r, o, a, c) { try { var i = n[a](c), u = i.value; } catch (n) { return void e(n); } i.done ? t(u) : Promise.resolve(u).then(r, o); }
function _asyncToGenerator(n) { return function () { var t = this, e = arguments; return new Promise(function (r, o) { var a = n.apply(t, e); function _next(n) { asyncGeneratorStep(a, r, o, _next, _throw, "next", n); } function _throw(n) { asyncGeneratorStep(a, r, o, _next, _throw, "throw", n); } _next(void 0); }); }; }
var __ = wp.i18n.__;
jQuery(function ($) {
  // Exit early if required params are missing or not on active checkout
  if (!window.wc_checkout_params || !window.lemonway_payment) {
    return;
  }

  // Only run on the active checkout page and is is_checkout_pay_page
  if (!lemonway_payment.is_checkout_pay_page && !lemonway_payment.is_checkout_page) {
    return;
  }
  var lemonwayHandler = {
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
    init: function init() {
      var _this = this;
      $(function () {
        _this.showLoadingState();
        _this.selectPaymentMethod();

        // Initialize immediately and on updates
        var doInitialize = /*#__PURE__*/function () {
          var _ref = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee() {
            return _regenerator().w(function (_context) {
              while (1) switch (_context.n) {
                case 0:
                  _context.n = 1;
                  return _this.initialize();
                case 1:
                  setTimeout(function () {
                    _this.hideLoadingState();
                  }, 1000);
                case 2:
                  return _context.a(2);
              }
            }, _callee);
          }));
          return function doInitialize() {
            return _ref.apply(this, arguments);
          };
        }();
        $(document.body).on('updated_checkout', doInitialize);
        doInitialize();
      });
    },
    /**
     * Initialize all payment methods and event handlers.
     */
    initialize: function initialize() {
      var _this2 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee2() {
        var results, labels, _t;
        return _regenerator().w(function (_context2) {
          while (1) switch (_context2.p = _context2.n) {
            case 0:
              _context2.p = 0;
              _this2.clear();
              _this2.showLoadingState();

              // Initialize payment methods in parallel
              _context2.n = 1;
              return Promise.allSettled([_this2.initializePaypalButton(), _this2.initializeCardFields(), _this2.initializeApplePay()]);
            case 1:
              results = _context2.v;
              // Log each result
              labels = ['initializeCardFields', 'initializePaypalButton', 'initializeApplePay'];
              results.forEach(function (result, index) {
                if (result.status !== 'fulfilled') {
                  // eslint-disable-next-line no-console
                  console.info("\u274C ".concat(labels[index], " failed:"), result.reason);
                }
              });
              _this2.onSubmit();
              _this2.updatePaymentUI();
              _this2.setupPaymentMethodListeners();
              _context2.n = 3;
              break;
            case 2:
              _context2.p = 2;
              _t = _context2.v;
              _this2.handleError("".concat(wc_checkout_params.i18n_checkout_error));
              // eslint-disable-next-line no-console
              console.error(__('Payment initialization failed:', 'lemonway'), _t);
            case 3:
              return _context2.a(2);
          }
        }, _callee2, null, [[0, 2]]);
      }))();
    },
    /**
     * Tear down existing instances before re-initializing.
     */
    clear: function clear() {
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
    onSubmit: function onSubmit() {
      var _this3 = this;
      // Handle card form submission
      $(document).on('click', this.checkoutFormButton, function (e) {
        _this3.selectPaymentMethod();
        if (!_this3.isLemonwaySelected()) {
          return;
        }
        if (_this3.paymentType === 'card' || _this3.paymentType === 'paybybank') {
          e.preventDefault();
        }
        if (_this3.paymentType === 'card') {
          _this3.processCardPayment();
        } else if (_this3.paymentType === 'paybybank') {
          _this3.processPaybybank();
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
     * Remove loading/blocking overlay from the checkout form.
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
     * Display an error notice at the top of the checkout form.
     *
     * @param {string} message - Error message (may contain HTML).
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
     * Smooth-scroll to the first visible error notice.
     */
    scrollToError: function scrollToError() {
      var $form = $(this.checkoutForm);
      var $header = $('#site-header');
      var offset = $header.length ? $header.outerHeight() + 15 : 100;
      if ($form.length) {
        $('html, body').animate({
          scrollTop: $form.offset().top - offset
        }, 1000);
      }
    },
    /**
     * Show / hide payment-specific UI sections based on current paymentType.
     */
    updatePaymentUI: function updatePaymentUI() {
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
    // -------------------------------------------------------------------------
    // CARD (HOSTED FIELDS)
    // -------------------------------------------------------------------------
    /**
     * Initialize Lemonway Hosted Fields for card payments.
     *
     * @return {Promise<void>}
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
     * Handle the place-order click for card payments.
     */
    processCardPayment: function processCardPayment() {
      var _this7 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee4() {
        var response, result, _t2;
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
              response = _context4.v;
              result = _this7.processPaymentResponse(response);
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
    /**
     * Submit card payment to Lemonway
     *
     * @param {string} token - Payment token from order creation
     */
    submitCardPayment: function submitCardPayment(token) {
      var _this8 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee5() {
        var _t3;
        return _regenerator().w(function (_context5) {
          while (1) switch (_context5.p = _context5.n) {
            case 0:
              _context5.p = 0;
              if (_this8.hostedFields) {
                _context5.n = 1;
                break;
              }
              throw new Error('Hosted fields not initialized');
            case 1:
              // Correct path inside the config object
              _this8.hostedFields.config.webkitToken = token;
              _context5.n = 2;
              return _this8.hostedFields.submit();
            case 2:
              _context5.n = 4;
              break;
            case 3:
              _context5.p = 3;
              _t3 = _context5.v;
              throw new Error("Card payment failed: ".concat(_t3.message));
            case 4:
              return _context5.a(2);
          }
        }, _callee5, null, [[0, 3]]);
      }))();
    },
    // -------------------------------------------------------------------------
    // PAY-BY-BANK
    // -------------------------------------------------------------------------
    /**
     * Handle the place-order click for pay-by-bank payments.
     */
    processPaybybank: function processPaybybank() {
      var _this9 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee6() {
        var response, result, _t4;
        return _regenerator().w(function (_context6) {
          while (1) switch (_context6.p = _context6.n) {
            case 0:
              if (!_this9.isProcessing) {
                _context6.n = 1;
                break;
              }
              return _context6.a(2);
            case 1:
              _this9.isProcessing = true;
              _this9.showLoadingState(true);
              _context6.p = 2;
              _context6.n = 3;
              return _this9.submitOrderRequest();
            case 3:
              response = _context6.v;
              result = _this9.processPaymentResponse(response);
              if (result) {
                window.location.href = result;
              }
              _context6.n = 5;
              break;
            case 4:
              _context6.p = 4;
              _t4 = _context6.v;
              _this9.handleError("".concat(_t4.message || wc_checkout_params.i18n_checkout_error));
            case 5:
              return _context6.a(2);
          }
        }, _callee6, null, [[2, 4]]);
      }))();
    },
    // -------------------------------------------------------------------------
    // PAYPAL
    // -------------------------------------------------------------------------
    /**
     * Initialize PayPal Smart Button.
     *
     * @return {Promise<void>}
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
              fundingSource: window.paypal.FUNDING.PAYPAL,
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
              }
            }).render(_this0.paypalContainerSelector).catch(function (error) {
              // eslint-disable-next-line no-console
              console.error(__('PayPal button render failed:', 'lemonw'), error);
            });
            resolve();
          } else {
            retries++;
            if (retries >= maxRetries) {
              $(_this0.paypalContainerSelector).hide();
              reject(new Error(__('PayPal SDK not available.', 'lemonway')));
            } else {
              setTimeout(_checkPaypalReady, retryInterval);
            }
          }
        };
        _checkPaypalReady();
      });
    },
    /**
     * Called by PayPal SDK to create an order.
     *
     * @return {Promise<string>} PayPal order ID.
     */
    createPaypalOrder: function createPaypalOrder() {
      var _this1 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee7() {
        var response, _t5;
        return _regenerator().w(function (_context7) {
          while (1) switch (_context7.p = _context7.n) {
            case 0:
              if (_this1.isLemonwaySelected()) {
                _context7.n = 1;
                break;
              }
              throw new Error(__('Lemonway payment method not selected', 'lemonway'));
            case 1:
              _this1.showLoadingState(true);
              _context7.p = 2;
              _context7.n = 3;
              return _this1.submitOrderRequest();
            case 3:
              response = _context7.v;
              return _context7.a(2, _this1.processPaymentResponse(response));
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
     * Called by PayPal SDK after buyer approves payment.
     *
     * @param {Object} actions - PayPal actions (may include restart).
     * @return {Promise<void>}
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
     * Called by PayPal SDK when buyer cancels.
     */
    cancelPaypalPayment: function cancelPaypalPayment() {
      this.handleError(" ".concat(__('Your payment has been cancelled. Please try again or contact support if the issue persists.', 'lemonway')));
      this.hideLoadingState();
      this.resetOrderData();
    },
    /**
     * Called by PayPal SDK on unrecoverable errors.
     *
     * @param {Error} error
     */
    handlePaypalError: function handlePaypalError(error) {
      if (!$('.woocommerce-error').length) {
        this.handleError("".concat(error.toString()));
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
    getOrderPaymentRequestDate: function getOrderPaymentRequestDate() {
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee8() {
        var response;
        return _regenerator().w(function (_context8) {
          while (1) switch (_context8.n) {
            case 0:
              _context8.n = 1;
              return $.ajax({
                url: lemonway_payment.ajaxurl,
                type: 'POST',
                dataType: 'json',
                data: {
                  action: 'get_order_payment_request_data',
                  nonce: lemonway_payment.nonce
                }
              });
            case 1:
              response = _context8.v;
              if (response.success) {
                _context8.n = 2;
                break;
              }
              throw new Error(response.data.message);
            case 2:
              return _context8.a(2, response.data);
          }
        }, _callee8);
      }))();
    },
    /**
     * Set up Apple Pay button if the browser / device supports it.
     */
    initializeApplePay: function initializeApplePay() {
      var _this11 = this;
      return _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee1() {
        var button;
        return _regenerator().w(function (_context1) {
          while (1) switch (_context1.n) {
            case 0:
              button = document.getElementById('lemonway-applepay-button');
              if (!(!button || !window.ApplePaySession)) {
                _context1.n = 1;
                break;
              }
              return _context1.a(2);
            case 1:
              if (ApplePaySession.canMakePayments()) {
                _context1.n = 2;
                break;
              }
              button.style.display = 'none';
              return _context1.a(2);
            case 2:
              _context1.n = 3;
              return _this11.getOrderPaymentRequestDate();
            case 3:
              _this11.applePaymentRequest = _context1.v;
              // Update payment request when checkout updates
              $('body').on('updated_checkout', /*#__PURE__*/_asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee9() {
                return _regenerator().w(function (_context9) {
                  while (1) switch (_context9.n) {
                    case 0:
                      _context9.n = 1;
                      return _this11.getOrderPaymentRequestDate();
                    case 1:
                      _this11.applePaymentRequest = _context9.v;
                    case 2:
                      return _context9.a(2);
                  }
                }, _callee9);
              })));
              console.log('this.applePaymentRequest', _this11.applePaymentRequest);

              // Click handler
              button.addEventListener('click', /*#__PURE__*/_asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee0() {
                return _regenerator().w(function (_context0) {
                  while (1) switch (_context0.n) {
                    case 0:
                      if (!_this11.applePaySession) {
                        _context0.n = 1;
                        break;
                      }
                      console.warn(__('Apple Pay already active', 'lemonway'));
                      return _context0.a(2);
                    case 1:
                      _this11.isProcessing = true;
                      _this11.showLoadingState(true);
                      _this11.startApplePaySession();
                    case 2:
                      return _context0.a(2);
                  }
                }, _callee0);
              })));
            case 4:
              return _context1.a(2);
          }
        }, _callee1);
      }))();
    },
    /**
     * Start Apple Pay session
     */
    startApplePaySession: function startApplePaySession() {
      var _this12 = this;
      if (!window.ApplePaySession) {
        this.handleError('Apple Pay not supported');
        return;
      }
      var paymentRequest = this.applePaymentRequest;
      var session = new ApplePaySession(3, paymentRequest);
      this.applePaySession = session;

      // -------------------------------------------------
      // 1️⃣ Merchant validation
      // -------------------------------------------------
      session.onvalidatemerchant = /*#__PURE__*/function () {
        var _ref4 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee10(event) {
          var response, result, _t6;
          return _regenerator().w(function (_context10) {
            while (1) switch (_context10.p = _context10.n) {
              case 0:
                _context10.p = 0;
                _context10.n = 1;
                return _this12.submitOrderRequest();
              case 1:
                response = _context10.v;
                result = _this12.processPaymentResponse(response);
                if (!(result && result.apple_session)) {
                  _context10.n = 2;
                  break;
                }
                // Store webkitToken for later use
                _this12.lemonwayWebkitToken = result.webkitToken;
                session.completeMerchantValidation(result.apple_session);
                _context10.n = 3;
                break;
              case 2:
                throw new Error(__('Failed to initialize Apple Pay', 'lemwonway'));
              case 3:
                _context10.n = 5;
                break;
              case 4:
                _context10.p = 4;
                _t6 = _context10.v;
                session.abort();
                _this12.resetApplePayState();
                _this12.handleError(_t6.message || __('Apple Pay Merchant Validation failed', 'lemonway'));
              case 5:
                return _context10.a(2);
            }
          }, _callee10, null, [[0, 4]]);
        }));
        return function (_x) {
          return _ref4.apply(this, arguments);
        };
      }();

      // -------------------------------------------------
      // 2️⃣ Payment authorized → NOW create WC order
      // -------------------------------------------------
      session.onpaymentauthorized = /*#__PURE__*/function () {
        var _ref5 = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee11(event) {
          var paymentData, response, _t7;
          return _regenerator().w(function (_context11) {
            while (1) switch (_context11.p = _context11.n) {
              case 0:
                paymentData = event.payment;
                _context11.p = 1;
                _context11.n = 2;
                return $.ajax({
                  type: 'POST',
                  url: lemonway_payment.ajaxurl,
                  data: {
                    action: 'lemonway_applepay_process',
                    nonce: lemonway_payment.nonce,
                    rawPaymentResponsePaymentData: paymentData,
                    order_id: _this12.currentOrderId,
                    orderSuccessRedirectUrl: _this12.orderSuccessRedirectUrl,
                    webkitToken: _this12.lemonwayWebkitToken
                  },
                  dataType: 'json'
                });
              case 2:
                response = _context11.v;
                if (response.success) {
                  _context11.n = 3;
                  break;
                }
                throw new Error(response.data.message);
              case 3:
                session.completePayment(ApplePaySession.STATUS_SUCCESS);
                window.location.href = response.data.redirectUrl;
                _context11.n = 5;
                break;
              case 4:
                _context11.p = 4;
                _t7 = _context11.v;
                session.completePayment(ApplePaySession.STATUS_FAILURE);
                _this12.resetApplePayState();
                _this12.handleError(_t7.message);
              case 5:
                return _context11.a(2);
            }
          }, _callee11, null, [[1, 4]]);
        }));
        return function (_x2) {
          return _ref5.apply(this, arguments);
        };
      }();
      session.oncancel = function () {
        _this12.resetApplePayState();
        _this12.handleError(__('Payment cancelled by user.', 'lemwonay'));
      };
      session.begin();
    },
    resetApplePayState: function resetApplePayState() {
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
    submitOrderRequest: function submitOrderRequest() {
      var _this13 = this;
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
        _this13.hideLoadingState();
        _this13.handleError("".concat(error));
      });
    },
    /**
     * Normalise the server response and populate order-level state.
     *
     * @param {Object} response - Raw AJAX response.
     * @return {*} Payment-type-specific payload, or throws on failure.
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
            console.warn(__('Unknown payment type:', 'lemonway'), response);
            this.handleError("".concat(__('Unknown payment type. Please try again or contact support if the issue persists.', 'lemonway')));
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
      throw new Error(response.messages || ((_response$data2 = response.data) === null || _response$data2 === void 0 ? void 0 : _response$data2.message) || wc_checkout_params.i18n_checkout_error);
    },
    /**
     * Capture a PayPal payment after buyer approval.
     *
     * @param {string} orderId    - WooCommerce order ID.
     * @param {string} successUrl - Redirect URL on success.
     * @param {Object} actions    - PayPal actions (may include restart).
     * @return {Promise<void>}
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

  // Boot.
  lemonwayHandler.init();
});
/******/ })()
;
//# sourceMappingURL=lemonway-checkout-payment.js.map