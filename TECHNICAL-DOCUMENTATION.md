# Lemonway Payment Gateway for WooCommerce + Dokan — Technical Documentation

> **Scope:** This document describes only functionality that exists in the
> current source code of this plugin (version `1.0.0` in `lemonway.php`;
> `composer.json` says `1.0.1`). Where the code contains a stub, a disabled
> hook, dead code, or a contradiction with `readme.txt`, that is stated
> explicitly instead of being smoothed over. Pair it with §14
> ("Missing information / clarification needed") before relying on it for
> production changes.

| Item | Value (from source) |
|---|---|
| Plugin file | `lemonway.php` |
| Text domain / slug | `lemonway` |
| WooCommerce gateway ID | `lemonway-gateway` (`Helper::getGatewayId()`) |
| PHP namespace | `Lemonway\` → `src/` (PSR-4, Composer) |
| Entry point | `lemonway.php` → `Lemonway\Bootstrap` on `init` |
| External helper | `lemonway()` → `Lemonway\Common\Functions` |
| Custom DB tables | **None.** Data lives in options, user meta, order/subscription meta, attachment meta, transients and WP-Cron. |
| Intended site | `santerris.market` (per `readme.txt`; Lemonway dashboard URLs in `Settings.php` are hard-coded to the `santerris` workspace) |

### How to read the status labels used below

| Label | Meaning |
|---|---|
| **Implemented** | Reachable code path that performs the described action. |
| **Partial / stub** | Code exists but does not complete the real-world operation (e.g. WooCommerce-level refund). |
| **Dead / unreachable** | Method exists but its hook registration is commented out, or nothing calls it. |
| **Missing in code** | Not present at all; must be configured externally (usually in the Lemonway dashboard) or is genuinely unimplemented. |

---

## 1. Plugin Overview

### 1.1 Purpose

A private, single-site plugin that connects three systems:

1. **WooCommerce** — a checkout payment gateway (one gateway ID,
   `lemonway-gateway`, offering four selectable tender types behind
   radio buttons) plus WC Subscriptions renewal support for cards.
2. **Lemonway (marketplace API)** — money-in (customer payments into a
   *technical/marketplace wallet*), P2P transfers (technical wallet →
   vendor wallet), vendor onboarding/KYC, IBAN registration and
   money-out withdrawals to the vendor's bank.
3. **Dokan (Lite + Pro)** — vendor onboarding into Lemonway, vendor
   payment settings in the vendor dashboard, Dokan withdrawals routed
   through Lemonway, Dokan Pro refund requests routed through Lemonway,
   and two unrelated site customisations (Germany commission *template*
   override and RMA/warranty relabelling — see §6.7, §6.8).

Money flow in one sentence: the customer pays the **technical account**
(marketplace wallet, default `MKP`), the plugin verifies the transaction
against the Lemonway API, then settles the **vendor's Dokan earning**
(minus Dokan commission) from the technical wallet to the **vendor's
Lemonway wallet** with a P2P transfer; the vendor later withdraws from
that wallet to a verified IBAN via a normal Dokan withdrawal.

### 1.2 Main features (as implemented)

- WooCommerce gateway with tender types: **Card** (Lemonway Hosted
  Fields SDK), **PayPal** (Lemonway `moneyins/paypal/init` + PayPal JS
  Smart Buttons for approval), **Pay By Bank** (Lemonway
  `moneyins/paybybank/transfer/init`, countries FR/ES/IT/DE/PT,
  defaults to DE), **Apple Pay** (Lemonway webkit session +
  `direct-payment/xpay/apple/` resume). See §5.2.
- Server-side payment verification: after hosted payment, the plugin
  re-fetches the transaction from Lemonway and only marks the order
  paid if the credited amount equals the order total (`Handler::lemonwayPaymentHandle()`).
- Automatic vendor settlement (P2P) per Dokan sub-order, scheduled
  120 s after successful verification, with 24 h retry back-off.
- Vendor onboarding into Lemonway from the Dokan vendor dashboard
  ("Information" tab): company/legal-representative data → Lemonway
  hosted onboarding session → normalized status (`approved`,
  `action_required`, `under_review`, `rejected`, `blocked`, `error`,
  `not_started`) shown to the vendor and used as the settlement gate.
- IBAN linking on the vendor wallet + proof-of-IBAN document upload
  (document type `2`), and Dokan withdrawals executed as Lemonway
  money-outs once an IBAN has status `5` (Activated).
- Dokan Pro refund handling: reverse P2P (vendor → technical) on the
  vendor-refund-amount filter, then a Lemonway money-in refund, then
  Dokan approval. Manual refunds are passed through untouched.
- Public REST webhook endpoint that **only triggers a fresh API
  re-check** (never trusts the payload), with shared-secret auth,
  de-duplication and per-IP rate limiting (§7.4).
- WP-Cron safety nets: daily re-check of pending payments, daily P2P
  settlement sweep, daily vendor account/wallet sync.
- WC Subscriptions: card-only purchases, registration of the Lemonway
  card (`registerCard`), off-session rebills on renewal.
- Admin order meta boxes (transaction / settlement / refund JSON,
  Lemonway dashboard deep-links), WP-Admin user-profile fields for
  wallet/account IDs, and a Dokan-Admin vendor-settings block + REST
  endpoint.

### 1.3 Supported platforms (code evidence)

| Platform | Evidence in code | Notes |
|---|---|---|
| WordPress | Header `Requires WP: 5.5.0`; `readme.txt` says ≥ 5.8, tested to 6.8 | Runtime gate in `Requirements.php` uses the **header** values. |
| PHP | Header `Requires PHP: 7.1`; `readme.txt` says 7.4 | Code uses PHP 7.4+ syntax in places (typed properties in `Gateway\Lemonway`); treat 7.4 as the practical floor. CI builds on PHP 8.2. |
| WooCommerce | `Requires Plugins: woocommerce,…`; classic checkout JS (`form.checkout`, `wc_checkout_params`, jQuery BlockUI) | **No WooCommerce Blocks integration** — no `woocommerce_blocks_payment_method_type_*` registration exists. Assume the classic shortcode checkout. |
| WC Subscriptions | `function_exists('wcs_order_contains_subscription')` guards; `Subscriptions` class | Optional; only fully enabled when `card` is in the gateway's `payments` setting. |
| Dokan Lite + Pro | Header `Requires Plugins: dokan-lite, dokan-pro`; `WeDevs_Dokan`, `dokan_pro()->refund`, `Dokan_RMA_*` classes | Refund/RMA paths require Dokan Pro. No minimum-version check for any of these exists in code. |
| Lemonway | OAuth2 `client_credentials`, APIs v2 + Onboarding API + Webkit API | Base v2 endpoint is **not** hard-coded (settings field, no default) — see §4. |

### 1.4 Architecture overview

```mermaid
flowchart TB
    subgraph WP["WordPress"]
        BOOT["lemonway.php<br/>→ Bootstrap (init)"]
        GW["Gateway\\Lemonway<br/>WC_Payment_Gateway"]
        HAND["Gateway\\Handler<br/>verification + AJAX + return handling"]
        WH["Gateway\\Webhook<br/>REST lemonway/v1/webhook"]
        BG["Gateway\\BackgroundProcess<br/>cron + P2P settlement"]
        SUB["Gateway\\Subscriptions<br/>rebill renewals"]
        DOK["Dokan\\Dokan + VendorProfile<br/>Withdraw · Refund"]
        META["Settings meta boxes<br/>Gateway\\Settings"]
    end
    subgraph LW["Lemonway"]
        AUTH["auth.lemonway.com<br/>OAuth token"]
        V2["API v2 (configured endpoint)<br/>moneyins · p2p · moneyouts · refund"]
        OB["Onboarding API<br/>legal-entity · onboardings · accounts"]
        WK["Webkit<br/>Apple Pay session/resume"]
    end
    CUST["Customer browser<br/>Hosted Fields / PayPal SDK / Apple Pay"]
    VEND["Vendor browser<br/>Dokan dashboard"]
    CRON["WP-Cron"]
    BOOT --> GW & HAND & WH & BG & SUB & DOK & META
    GW -->|webinit / paypal / paybybank / apple init| V2
    GW -->|apple session| WK
    CUST -->|card fields / PayPal approval| LW
    HAND -->|retrieve transaction, amount check| V2
    BG -->|p2p settlement| V2
    DOK -->|onboarding, IBAN, moneyout, refund| OB & V2
    WH -->|trigger only: re-fetch| HAND & BG & DOK
    CRON --> BG
    VEND --> DOK
```

Bootstrap loads classes by *request type* (`Config\Classes::get()`):
all of `Lemonway\Integrations\*` on every request, `App\Frontend\*` on
frontend requests, `App\Backend\*` on logged-in admin requests
(`Common\Traits\Requester`). Every discovered class is instantiated
and its `init()` called — which is why e.g. `Gateway\Lemonway` exists
twice at runtime (once from Bootstrap, once as the WooCommerce
gateway instance) and why `Settings::init()` (webhook-secret
generation) runs on every request. `Bootstrap::getClasses()` prefers
the Composer optimized classmap and falls back to scanning/parsing
every PHP file under `src/` if the autoloader is not optimized
(`composer dumpautoload -o`).

---

## 2. Requirements and Dependencies

### 2.1 Runtime requirements

| Requirement | Declared value | Source | Effective behaviour |
|---|---|---|---|
| PHP | ≥ 7.1 (header) / 7.4 (`readme.txt`) | `lemonway.php`, `readme.txt` | `Config\Requirements::check()` kills the plugin with `wp_die` below the **header** value. |
| WordPress | ≥ 5.5.0 (header) / ≥ 5.8 (`readme.txt`) | same | same |
| WooCommerce | required plugin (no min. version) | header `Requires Plugins` | Gateway methods used: `WC_Payment_Gateway`, `wc_get_orders`, HPOS-aware meta-box screen logic. |
| Dokan Lite | required plugin (no min. version) | header | `Dokan` base class early-returns from constructor if `WeDevs_Dokan` class is absent, but most Dokan paths assume it. |
| Dokan Pro | required plugin (no min. version) | header | `Refund` needs `WeDevs\DokanPro\Refund\Refund` + `dokan_pro()`; RMA overrides reference `Dokan_RMA_*` classes. |
| WC Subscriptions | optional | guards in code | Renewals/card features only run when present. |
| Lemonway contract | API login/key, technical account, PSU IP, dashboard workspace `santerris` | settings fields | Obtained from Lemonway directly; nothing in code provisions it. |

### 2.2 External services / SDKs loaded in the browser

Registered in `App\Frontend\Enqueue::enqueueScripts()` /
`Handler::getCardHostedFieldsSdkUrl()` / `Handler::getPaypalSdkUrl()`:

| SDK | URL pattern | When loaded |
|---|---|---|
| Lemonway Hosted Fields | `https://webkit.lemonway.fr/hosted-fields/sdk/@lw/hosted-fields-sdk-2.0.0.iife.js` (sandbox: `sandbox-webkit.lemonway.fr`) | checkout/pay-page only, if `card` enabled in settings |
| PayPal JS SDK | `https://www.paypal.com/sdk/js?client-id=…&merchant-id=…&currency=…&intent=capture` (sandbox host in test mode) | checkout/pay-page only, if `paypal` enabled; **merchant ID is hard-coded** (`KCTDS29WU63AG` live, `LR8FJ9ETQ5YC6` sandbox) — confirm these belong to the merchant in production |
| Apple Pay JS | `https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js` | checkout/pay-page only, if `applepay` enabled |

Build-time (not runtime) dependencies: `@wordpress/scripts` (webpack)
for `assets/src/js|scss` → `assets/public`, Composer dev tools
(PHPCS/WPCS, PHPStan, PHPUnit, WP-CLI i18n) — see `composer.json`,
`package.json`, `.github/workflows/build.yml` (builds assets on
Node 22 / PHP 8.2 and regenerates the POT file). There is **no test
suite in the repository** despite the `phpunit` script in
`composer.json`.

---

## 3. Installation and Setup

1. **Install prerequisites first:** WooCommerce, Dokan Lite, Dokan Pro
   (WC Subscriptions only if subscriptions should be sold by card).
2. Upload/copy the plugin to `wp-content/plugins/lemonway/` including
   `vendor/` (or run `composer install --no-dev --optimize-autoloader`
   in the plugin directory). Without an optimized classmap the plugin
   still works via its file-extraction fallback, but slower.
3. If JS/CSS sources were changed, run `npm ci && npm run build`
   (output goes to `assets/public/`). The committed `assets/public/*`
   files are what actually run.
4. Activate **Lemonway** in *Plugins*. Activation
   (`Config\Setup::activation()`) only checks the `activate_plugins`
   capability and flushes rewrite rules — **no tables, options or cron
   events are created at activation** (cron events are registered on
   `init` by `BackgroundProcess::schedule_event()`).
5. Configure the gateway (§4): *WooCommerce → Settings → Payments →
   Lemonway* (a *Settings* link is also added on the plugins list via
   `App\Backend\Settings::addSettingsLink()`).
6. Configure the webhook URL + secret in Lemonway (§7.4), and verify
   WP-Cron is firing (settlement/pending sweeps depend on it).
7. Smoke-test in sandbox: place an order while a vendor without a
   connected wallet is in the cart — checkout must block it (§5.4);
   then complete vendor onboarding (§6.1) and a sandbox payment.

> ⚠️ The plugin `wp_die`s during `init` if PHP/WP requirements fail or
> a class fails to initialise (`Bootstrap::initClasses()` →
> `Errors::wpDie()`, action `lemonway_class_initialize_failed`). Keep
> a sandbox copy before updating.

---

## 4. Payment Gateway Configuration

Settings live in the WooCommerce option
`woocommerce_lemonway-gateway_settings` and are defined by
`Gateway\Settings::fields()`; accessors are in `Gateway\Helper`
(`getSettings()`, `getApiKey()`, `getApiEndpoint()`, …). Every
credential exists twice: live keys unprefixed, sandbox keys prefixed
`test_`. The active pair is selected by the **Sandbox (`test_mode`)
checkbox**.

### 4.1 General fields

| Setting key | Type | Purpose / default |
|---|---|---|
| `enabled` | checkbox | Master enable/disable. Default `no`. |
| `title` | text | Checkout title. Default "Lemonway Payment". |
| `description` | textarea | Shown above the payment form. |
| `instructions` | textarea | Thank-you page / email instructions (standard WC field; not custom-rendered by this plugin). |
| `payments` | multiselect | Tender types offered at checkout. Options built by `Gateway\Lemonway::getPayments()`: `card`, `paypal`, `paybybank`, `applepay`. Default `['card']`. Order in the saved option controls display order. |
| `test_mode` | checkbox | Sandbox on/off. All `test_*` credentials below are used while it is on. |

### 4.2 Lemonway credential fields (live and `test_` variants)

| Setting key | Purpose |
|---|---|
| `psu_ip_address` / `test_psu_ip_address` | Sent as `PSU-IP-Address` header on Bearer-token API calls (`Api::getHeader()`). Value assigned by Lemonway to the integrating server/IP. |
| `api_endpoint` / `test_api_endpoint` | Base URL of the Lemonway **v2 API**. **No default in code** — `Api::makeUrl()` appends `/v2/…` to it. Must be filled with the endpoint Lemonway issued for the contract, per environment. |
| `api_key` / `test_api_key` | The Lemonway API secret used as HTTP Basic password when requesting the OAuth bearer token (`Authorization: Basic <api_key>`, `Api::getHeader(false)` path). Stored **in clear text** in `wp_options`. |
| `technical_account_id` / `test_technical_account_id` | Marketplace/technical wallet that receives money-ins and is debited for P2P settlements. Default `MKP`. |
| `paypal_client_id` / `test_paypal_client_id` | PayPal client ID injected into the PayPal JS SDK URL. |
| `site_title` / `test_site_title` | Display name sent to Lemonway's Apple Pay session endpoint (`displayName`); falls back to blog name. |
| `site_url` / `test_site_url` | Domain sent as Apple Pay `domainName`; falls back to `site_url()` host. |

Hard-coded per environment (not settings): OAuth token URLs
(`https://auth.lemonway.com/oauth/api/v1/oauth/token` live,
`https://sandbox-api.lemonway.fr/oauth/api/v1/oauth/token` sandbox),
Onboarding API bases (`https://onboarding-api.lemonway.com` /
`…sandbox.lemonway.com`), Webkit bases
(`https://webkit.lemonway.fr` / `https://sandbox-webkit.lemonway.fr`)
— `Helper::getOnboardingApiEndpoint()`, `getWebkitApiEndpoint()`.

### 4.3 Webhook fields

| Setting key | Purpose |
|---|---|
| `webhook_title` (display only) | Shows the webhook URL and instructs the admin to enable, in *Lemonway Dashboard → Developers → Notifications*: profile-status (49, 50), wallet-status (8, 13, 52) and payment notifications. |
| `webhook_secret` | Shared secret. `Helper::getWebhookSecret()` prefers the `LEMONWAY_WEBHOOK_SECRET` constant in `wp-config.php` over this option; `Helper::ensureWebhookSecret()` **auto-generates a 48-char secret** (and copies it to `onboarding_webhook_secret`) whenever it is empty. The URL shown to paste into Lemonway is `rest_url('lemonway/v1/webhook')` plus `?token=<secret>`. |

### 4.4 Environments, currencies, amounts

- **Sandbox vs live** is a single global switch (`test_mode`), not
  per-vendor. Switching it changes which user-meta keys are read
  (all vendor/order keys exist in `lemonway_…` and
  `lemonway_test_…` variants, `Helper::getMerchantKey()` etc.), which
  OAuth/onboarding/webkit hosts are used, and the value stored in
  order meta `lemonway_payment_mode` (`sandbox`|`live`).
- **Currencies:** no allow-list exists in code. Amounts are converted
  with `Helper::toCents()` = `round(wc_format_decimal($v,2)*100)`,
  i.e. the code assumes a 2-decimal currency and sends integer minor
  units with **no currency field** in v2 money-in payloads (currency
  is implied by the Lemonway account). The Apple Pay payment request
  and PayPal SDK use `get_woocommerce_currency()`. Zero-decimal
  currencies would be converted incorrectly — confirm with Lemonway.
- **Payment methods:** only the four tender types in §4.1 can be
  selected. `readme.txt` also claims bank-wire support; in code a
  `wire-transfer` branch exists in `process_payment()` but it is not
  selectable in settings, not rendered by `templates/payment-form.php`,
  and falls into the broken error path described in §14 — **treat
  bank wire as not implemented**.

---

## 5. WooCommerce Integration

### 5.1 Gateway registration and capabilities

`RegisterGateway` adds `Lemonway\Integrations\Gateway\Lemonway` via
the `woocommerce_payment_gateways` filter. The gateway
(`Gateway\Lemonway extends WC_Payment_Gateway`) declares
`supports = ['products', 'refunds']`, plus — only when `card` is among
the enabled `payments` — the full subscription set (`subscriptions`,
cancellation/suspension/reactivation/amount+date changes,
payment-method change ×3, `multiple_subscriptions`, `tokenization`,
`add_payment_method`). It has fields (`has_fields = true`) rendered by
`payment_fields()` → `templates/payment-form.php`.

### 5.2 Checkout tender types and dispatch

`process_payment($order_id)` reads `$_POST['lemonway_payment_type']`
(sanitized) and dispatches:

| `lemonway_payment_type` | Server method | Lemonway call | Then the browser… |
|---|---|---|---|
| `card` | `cardProcess()` | `POST v2/moneyins/card/webinit` (`Payment::webinit`), `registerCard` = order contains subscription | feeds `webKitToken` to Hosted Fields and submits; Lemonway redirects back to the WC return URL |
| `paypal` | `paypalProcess()` | `POST v2/moneyins/paypal/init` with `amountBreakdown`, line items (incl. per-item `merchantAccountId` = vendor wallet) and billing delivery address | redirects to `redirectionUrl`; after PayPal approval JS calls AJAX `lemonway_capture_payment` |
| `applepay` (also `applepay_session`) | `applePayProcess()` | `webinit` (with `threeDS.challengeMode = Force_threeDS`) **then** Webkit `POST direct-payment/xpay/apple/session` | completes Apple merchant validation with the session, then AJAX `lemonway_applepay_process` with the Apple payment token |
| `paybybank` | `paybybankProcess()` | `POST v2/moneyins/paybybank/transfer/init` with `countryCode` ← sanitized `billing_country`, whitelisted to FR/ES/IT/DE/PT else DE | redirects to `redirectUrl` (bank redirect) |
| `wire-transfer` | — (returns `true`) | none | **broken**: `true` has no `['id']`, so `process_payment` enters its error branch and calls a method on a bool. Not selectable in settings; do not use. |
| *(anything else / empty)* | — | — | same broken error branch (`$process_result->get_error_message()` on `false`) |

Common behaviour for the working types:

- Subscriptions are rejected unless the tender is `card`
  ("Subscriptions can only be purchased using Card.").
- On API success the order is set to `pending` with a note,
  `lemonway_payment_return_data`, the mode-specific transaction-id
  meta, `lemonway_payment_type`, `lemonway_payment_mode`, and a
  "Lemonway transaction ID: …" order note are saved. For card
  subscriptions the returned `cardId` is stored as
  `lemonway_card_registration_id` on the order **and** subscription.
- The gateway returns a custom array (`result`, `order_id`,
  `payment_type`, `success_redirect`, `cancel_redirect`,
  `lemonway_transaction_id`, plus per-tender `token` /
  `paypal_order_id`+`redirect` / `redirect` / `apple_session`+
  `webkitToken`) which `assets/src/js/lemonway-checkout-payment.js`
  interprets. Return URLs are the WC thank-you URL with
  `lemonway-payment=1`, `payment=success|error|cancel` and `_wpnonce`
  (`wp_create_nonce('lemonway_payment_<order_id>')`) added by
  `getPaymentReturnUrl()`.

### 5.3 Classic-checkout JavaScript (`lemonway-checkout-payment.js`)

One handler object drives everything on the classic checkout and the
order-pay page: initializes Hosted Fields / PayPal Buttons / Apple
Pay button according to the localized `lemonway_payment` object
(produced by `App\Frontend\Enqueue::paymentScripts()`, only enqueued
on cart/checkout/pay pages when the gateway is available), shows/hides
the per-tender UI blocks and the Place-Order button, intercepts
Place-Order for `card`/`paybybank`, creates the WC order via the
normal checkout POST (or AJAX `lemonway_create_order` on the pay
page), then executes the tender-specific browser step. PayPal
`onApprove` calls AJAX `lemonway_capture_payment`; Apple Pay uses
`ApplePaySession(3, …)` with `onvalidatemerchant` /
`onpaymentauthorized` and AJAX actions
`get_order_payment_request_data` (payment-request payload: base
country, store currency, `visa`/`masterCard`, `supports3DS`, cart
total) and `lemonway_applepay_process`.

### 5.4 Vendor-eligibility validation at purchase time

`Handler` protects both ends so money is never taken for a vendor who
cannot be settled to:

- `woocommerce_after_checkout_validation` (`checkoutVendorValidation`):
  groups cart items by product author (the Dokan seller); for each
  seller, `Helper::isSellerEnableForReceivePayment()` must find a
  Lemonway wallet ID, otherwise a checkout error names the offending
  products. (Known quirk: the helper's second check,
  `getMerchantKey()`, returns the meta-*key name* and is always
  truthy — see §13.3.)
- `woocommerce_add_to_cart_validation` (`addToCardVendorValidation`):
  blocks adding the product only when Lemonway is the **sole**
  available gateway (`count(get_available_payment_gateways()) === 1`)
  and the seller has no wallet ID.

### 5.5 Verification, order statuses and the thank-you page

`Handler::lemonwayPaymentHandle($order, $transaction_id = null)` is
the single verification routine (used by the AJAX capture, the
template-redirect return handler, cron, webhooks and subscription
renewals):

1. For PayPal first calls `paypalResume` (`POST v2/moneyins/paypal/{id}/resume`).
2. Re-fetches `GET v2/moneyins?transactionId=…` (`Transaction::retrieve`).
3. Requires `creditAmount === Helper::toCents($order->get_total())`;
   **if the amount does not match, no status branch runs** and the
   order keeps its previous status while meta records `cancelled`.
4. Maps Lemonway transaction status → store:

| Lemonway status (`transactions.value[0].status`) | Internal status | WC order status | Side effect |
|---|---|---|---|
| `0` Success | `completed` | `payment_complete()` | schedules `lemonway_payment_p2p_transaction` in **+120 s** |
| `3` Lemonway error | `failed` | `failed` | — |
| `4` Pending | `pending` | `on-hold` | — |
| `6` PSP error | `failed` | `failed` | PSP message surfaced |
| `7` Cancelled | `cancelled` | `cancelled` | — |
| `16` Authorized / validation pending | `pending` | `on-hold` | — |
| other | `failed` | `failed` | — |

It stores `lemonway_transaction_payment_status`,
`lemonway_transaction_payment_psp_message`, appends to
`lemonway_transaction_lemonway_payment_status`, and appends the full
API response to the `lemonway_payment_transactions_details` history
(`Helper::orderLog()`).

Return handling (`Handler::lemonwayPaymentResponse()` on
`template_redirect`) only acts on the order-received page with a
matching order key, a not-yet-final order and no
`lemonway_transaction_payment_status` meta yet; it then requires
`lemonway-payment` + `payment` params and
`intval($_GET['response_wkToken']) === $order_id` (the value Lemonway
appends to hosted-field returns — confirm semantics with Lemonway),
runs verification, and either stays (success/pending) or redirects
back to the pay URL with an error notice. The `_wpnonce` generated by
`getPaymentReturnUrl()` is **not verified** by this handler.

Thank-you page / email: while meta status is `pending`, the thank-you
text gains a "payment is still pending" warning plus the mapped PSP
message (`woocommerce_thankyou_order_received_text`,
`woocommerce_thankyou_lemonway-gateway`,
`woocommerce_email_after_order_table`). The payment-method title in
admin/emails is suffixed with the tender label via
`woocommerce_order_get_payment_method_title`.

### 5.6 Refunds from WooCommerce admin — stub

`Gateway\Lemonway::process_refund()` declares `refunds` support but
only checks `can_refund_order()` and returns `true` **without calling
Lemonway**. A refund issued from the WC order screen will therefore
look successful in WooCommerce while no money moves in Lemonway.
The real refund implementation is Dokan-only (§6.5). Decide on one
policy (block WC refunds, or implement Lemonway calls) — see §14.

### 5.7 Subscriptions

`Gateway\Subscriptions extends Gateway\Lemonway`, instantiated by
Bootstrap like every `Integrations` class:

- Removes the "change payment method" action for Lemonway
  subscriptions (`wcs_view_subscription_actions`,
  `woocommerce_subscription_payment_method_changeable` → `false`).
- On `woocommerce_scheduled_subscription_payment_lemonway-gateway`
  (`process_renewal`): validates renewal total > 0 and the stored
  `lemonway_card_registration_id` shape, calls
  `POST v2/moneyins/card/{cardId}/rebill` with
  `reference = "<renewal_order_id>-<timestamp>"`, stores the new
  transaction ID on the renewal order, then runs the same
  `lemonwayPaymentHandle()` verification (its `0` → `payment_complete()`
  path also triggers settlement scheduling). Failures set the renewal
  order to `failed` and log to WC (`lemonway-subscription-status` source).

---

## 6. Dokan Multivendor Integration

Namespace `Lemonway\Integrations\Dokan`. Base class `Dokan` registers
Lemonway as a Dokan **withdraw method** (slug `lemonway`) and provides
the settings accessors used everywhere:
`getDokanSettings()` (`dokan_profile_settings` user meta),
`getLemonwaySettings()` (`…['payment']['lemonway'][<mode>]`),
`lemonwayProfileKey()` / `lemonwayDocumentKey()` / `lemonwayIbanKey()`
(mode-suffixed user-meta keys), `isSellerConnected()`,
`lemonwayConnectionInfo()` (admin/vendor status display),
`lemonwayBalance()` (wallet balance / 100 via `wc_price()`), and
`dokanWithdrawMethodCustom()` which renders
`templates/dokan/vendor-dashboard/settings/payment/payment.php`.

Hooks registered by `Dokan::init()`: `dokan_withdraw_methods` (+99),
`dokan_withdraw_method_icon`, `dokan_withdraw_method_settings_title`,
`dokan_payment_settings_required_fields` (required field = current
mode key), `dokan_withdraw_method_additional_info`,
`dokan_get_seller_active_withdraw_methods` (method becomes "active"
when `dokan_profile_settings…['connected']` is true),
`dokan_withdraw_withdrawable_payment_methods`, and
`dokan_get_dashboard_nav` (hides the default Payment submenu for
non-enabled sellers). If Dokan is inactive the constructor returns
early after doing nothing.

### 6.1 Vendor onboarding (hosted by Lemonway)

Vendor-facing flow in *Dokan dashboard → Settings → Payment →
Lemonway* (`lemonway-connect.php` template, AJAX action
`lemonway_dokan_settings`, handler `VendorProfile::profile()`):

```mermaid
sequenceDiagram
    participant V as Vendor
    participant D as Dokan dashboard (this plugin)
    participant LW as Lemonway Onboarding API
    V->>D: submit "information" form
    D->>D: nonce (dokan_payment_settings_nonce) + seller-enabled check
    D->>D: validateKycData (company reg no/date, DOB ≥18 & ≥1920, countries)
    D->>LW: POST onboardings/company (legal-entity) OR resume existing
    LW-->>D: {id (accountId), url}
    D->>D: persist account ID immediately (lemonway_merchant_account_id[_test]) + submitted data, connected=false
    D-->>V: redirect to hosted onboarding url
    V->>LW: complete KYC in Lemonway hosted flow
    LW->>D: webhook 49/50/53/54 (optional, trigger only)
    D->>LW: GET accounts/{id} overview (fresh)
    D->>D: normalize state; store connected = can_accept_payments
    Note over D: also synced daily by cron + on Dokan class construction
```

Details that matter:

- **Form fields** (`SettingDokan::fields()['information']`, all
  required): email, first/last name, company name, nationality,
  company registration number/date/country, representative birth
  date/country, and two consent checkboxes (site terms — page ID
  `2243` hard-coded — and Lemonway DE terms). Country lists come from
  `Form\Countries` (static ISO list, ~2,300 lines).
- **`validateKycData()`** rejects: empty registration number,
  registration date in the future/unparseable, DOB after −18 years or
  year < 1920. Country codes normalized to alpha-2 upper-case,
  `UK → GB`.
- **`Account::createLegalAccount()`** builds the
  `legalEntity` payload with `type` **hard-coded to `COMPANY`** (the
  collected `account_type` is not used for this), profile `MERCHANT`,
  and `redirectUrl` back to the vendor's Lemonway settings page with
  `?lemonway-refresh=1`. For an existing account it first reads the
  overview and either resumes `onboardingId`
  (`GET onboardings/{id}/resume`) or starts a new session for
  resumable profile statuses (`AWAITING_INFORMATION`,
  `INFORMATION_COLLECTION_IN_PROGRESS`, `CREATION_IN_PROGRESS`,
  `IDENTITY_VERIFICATION_*`, `REJECTED`) — never for
  `UNDER_ANALYSIS`/`ACCEPTED`/`DENIED`. A 409-style failure with an
  existing `onboardingId` falls back to resuming it.
  `Account::resumeOnboarding()` (AJAX step `resume_onboarding`)
  implements the same logic for the vendor's "Continue onboarding"
  button without re-submitting the form.
- The returned account ID is persisted **before** following the
  onboarding URL, so a reload/retry cannot create a duplicate
  Lemonway account; `connected` stays `false` until the normalized
  status says `approved`.
- **Normalized states** (`Account::resolveOnboardingState()` →
  `onboardingState()`): `approved` iff account `ACCEPTED` + profile
  `ACCEPTED` + wallet status `6`; `blocked` if account `BLOCKED` or
  wallet `10`/`12`; `rejected` if account/profile `DENIED|REJECTED`;
  `error` if `IDENTITY_VERIFICATION_ERROR` or the API call failed;
  `action_required` if profile awaits information or wallet in
  `2,3,8,13`; otherwise `under_review`. Only `approved` has
  `can_accept_payments = true`. `getOnboardingStatus()` caches 5 min
  (transient); `?lemonway-refresh=1` on the settings page bypasses it.
- **Disconnect** (AJAX step `disconnect`): sets `connected=false` in
  Dokan profile settings and deletes the current-mode wallet-ID user
  meta. It does **not** close anything in Lemonway and does not
  delete the account ID, IBAN or documents — the vendor can reconnect
  to the same Lemonway account.
- Legacy paths kept in code but **not reachable from the current UI**:
  `VendorProfile::checkEmail()` / `verification()` (email + DOB
  lookup against `Account::retrieve()`) and `Account::userAccount()`
  (`POST accounts/legal`, the pre-onboarding-API account creation).
  The `upload_document` and `step1…step3` JS steps in
  `lemonway-dokan-payment.js` likewise belong to the older wizard.

### 6.2 Vendor wallets and account sync

Two-level identity, both in user meta, in live and test variants:

| Concept | Live key | Test key | Written by |
|---|---|---|---|
| Lemonway **legal account ID** | `lemonway_merchant_account_id` | `lemonway_test_merchant_account_id` | onboarding (§6.1), admin screens |
| Lemonway **wallet ID** (= "merchant ID") | `lemonway_merchant_id` | `lemonway_test_merchant_id` | `BackgroundProcess::account_status_checking()` once the overview shows `ACCEPTED` + a wallet; webhook refresh; admin screens |

`account_status_checking()` runs from cron (daily), from the webhook
pipeline, from the `Dokan` constructor (when an account ID exists but
no wallet), and — ⚠️ — from a **nopriv AJAX action**
`wp_ajax_nopriv_lemonway_account_status_checking` (see §13.2). It
skips vendors who already have a wallet, and vendors whose account is
not yet `ACCEPTED` get `lemonway_account_blocked_until` = +1 day so
the daily sweep stops hammering the API for them.

Admin maintenance of the two IDs:

- WP user profile (`Admin\UserProfile`, capability
  `manage_woocommerce`, only for `dokandar` users): fields
  `lemonway_wallet_id` / `lemonway_account_id` saved on
  profile update, plus the KYC fields into `dokan_profile_settings`.
- Dokan Admin vendor page (`Admin\VendorProfile`): registers block
  `lemonway-dokan-admin-lemonway-details/vendor-settings`, a vendor
  tab (`dokan-admin-vendor-tabs`, position 30), REST
  `GET lemonway-dokan-admin-lemonway-details/v1/vendor-block`
  (permission: `manage_woocommerce`) returning the rendered block,
  and AJAX `lemonway_dokan_admin_lemonway_details`
  (`check_ajax_referer` + capability) saving the same fields. The
  block also renders `Dokan::lemonwayConnectionInfo()` (onboarding /
  account / profile / wallet statuses and both IDs).

### 6.3 KYC document upload

`VendorProfile::uploadDocument()` (AJAX step `upload_document`) and
`ibanUploadDocument()` (step `iban_upload_document`, document type
`2` = proof of IBAN) share `validateAndUploadFile()`:

- extensions JPG/JPEG/PNG/PDF only, real MIME check via
  `wp_check_filetype_and_ext()`, size **10 KB – 4 MB** (the code's
  `$min_file_size = 10 * 1024` despite a "100 KB" message);
- file stored via `wp_handle_upload()` into
  `uploads/lemonway/<Y>/<m>/` with a randomized `lw-…` filename; the
  folder gets a deny-all `.htaccess` + `index.php`
  (`protectUploadDirectory()`, Apache only — configure equivalent
  protection on nginx);
- then base64-uploaded to Lemonway
  (`POST accounts/{wallet}/documents/upload`, `Account::uploadDocument()`);
  on API failure the local attachment is deleted; on success the
  attachment gets post meta `lemonway[_test]_upload_document_id` =
  Lemonway document ID; a `DUPLICATED_DOCUMENT_FOUND` API error is
  mapped to a friendly message;
- results merged into user meta
  `lemonway_profile_document_settings_<mode>`; the dashboard lists
  documents via `Dokan::getDocumentsHtml()` (type/status labels from
  `Api::documentTypes()` / `documentStatus()`).

Note: the "Upload Document" tab is **commented out** in
`templates/payment.php`; the endpoint and template
(`lemonway-upload-document.php`, which expects `$args['lw_dokan']`)
still exist but are not linked from the current UI. IBAN proof upload
*is* linked from the Bank Link tab (§6.4).

### 6.4 Bank account (IBAN) linking

`VendorProfile::bankLink()` (AJAX step `bank_link`) validates the
`iban` field set (holder name, BIC/SWIFT, IBAN number, bank address
line 1 — from `SettingDokan::fields()['iban']`) and calls
`Iban::iban()` → `POST v2/moneyouts/iban/` with the vendor wallet ID.
The result (`ibanId`, `status`) is stored in
`lemonway_profile_iban_settings_<mode>`.

- The Bank Link tab (`lemonway-bank-link.php`) shows the linked-IBAN
  list (`linked-banks.php`, status/type labels via
  `Api::ibanStatus()` / `ibanAccountType()`) when
  `Iban::isLinkedIban()` succeeds, otherwise the add-bank form; if no
  type-2 document exists yet it then shows the proof-of-IBAN upload.
- `Iban::retrieve()` = `GET v2/moneyouts/{wallet}/iban`; IBAN status
  `5` = Activated (the only status that unlocks withdrawals).
- Deactivation endpoint exists (`lemonway_deactivate_link_bank_account`
  AJAX → `Iban::unregister()` `PUT v2/moneyouts/iban/{id}/unregister`)
  with nonce `lemonway-ajax-nonce`, but its button is commented out in
  `linked-banks.php`.
- `Iban::bank()` (`POST v2/moneyouts/iban/extended/`) is dead code
  (nothing calls it; its first `$args` array even contains hard-coded
  sample bank data before being overwritten).

### 6.5 Marketplace payment, commission and settlement

- **Money-in:** all tender payloads use
  `accountId = technical_account_id`, `autoCommission = false`,
  `reference = <order_id>` (renewal rebills: `<order_id>-<timestamp>`),
  `totalAmount` in cents. PayPal additionally sends the amount
  breakdown and per-line-item `merchantAccountId` (vendor wallet from
  the product author). Lemonway therefore credits the technical
  wallet, not the vendor.
- **Commission:** the plugin does not compute Dokan commission — it
  reads the vendor earning with
  `dokan()->commission->get_earning_by_order($sub_order, 'seller')`
  at settlement time. Whatever commission Dokan calculates (vendor
  settings, category rules, admin overrides) is what leaves the
  technical wallet; the remainder stays with the marketplace.
- **Settlement (P2P):** `BackgroundProcess::schedule_p2p_transaction()`,
  triggered per order 120 s after verification, by webhook, and by
  the daily cron sweep. For the order (and each Dokan sub-order if
  meta `has_sub_order` is set — `Helper::getAllOrdersToProcessed()`):

```mermaid
flowchart TD
    A["Order payment verified<br/>(status 0, amount matched)"] --> B["schedule +120s / cron / webhook"]
    B --> C{"lemonway_p2p_transaction_status<br/>= completed?"}
    C -->|yes| Z["skip"]
    C -->|no| D{"Transaction still<br/>status 0 in Lemonway?"}
    D -->|no| Z
    D -->|yes| E{"Vendor approved?<br/>Account::hasPaymentAccept (fresh API read)"}
    E -->|no| R["lemonway_p2p_retry_after = +24h, log, skip"]
    E -->|yes| F["POST v2/p2p<br/>technical → vendor wallet<br/>(seller earning, cents)"]
    F --> G{"transaction.status === 3?"}
    G -->|no/error| R
    G -->|yes| H["store lemonway_p2p_transaction_id/status<br/>+ history + order note"]
    H --> I{"all sub-orders done?"}
    I -->|yes| J["parent: lemonway_p2p_transaction_status = completed<br/>+ lemonway_payment_settlement_details history"]
```

  Idempotency guards: existing `lemonway_p2p_transaction_id` on a
  sub-order, parent status `completed`, and `lemonway_p2p_retry_after`
  deferral. The daily sweep selects orders with
  `lemonway_transaction_payment_status = completed`, status in
  processing/on-hold/completed, parent = 0, not yet settled — via
  `WP_Query` on `shop_order` posts with `posts_per_page = -1`
  (**unbounded; HPOS caveat §13.4**).
- **Pending-payment sweep** (`payment_status_checking()`): daily, and
  on demand via `lemonway_payment_status_checking` action — finds
  orders with meta status `pending` (limit −1), re-verifies each via
  `Handler::lemonwayPaymentHandle()`.

### 6.6 Vendor payouts / withdrawals

Dokan withdrawals with method `lemonway` are executed against
Lemonway instead of paid manually:

- `Withdraw::validateWithdrawRequest()` (filter
  `dokan_withdraw_manual_request_enable`): manual withdrawal UI is
  enabled only if the vendor wallet has an IBAN with status `5`.
- `Withdraw::processWithdraw()` (filter `dokan_after_withdraw_request`,
  priority `PHP_INT_MAX`): calls `processWithdrawApprove()`, which
  requires (a) a wallet ID, (b) a retrieved IBAN whose first entry has
  status **strictly int `5`**, then calls
  `Iban::withdraw()` → `POST v2/moneyouts` with
  `{accountId: wallet, ibanId, totalAmount: cents(amount),
  commissionAmount: cents(Dokan charge), autoCommission: false,
  reference: "withdraw id: …"}`. Success requires
  `transaction.status === 3` (strict int). On any failure the Dokan
  withdrawal is set to `cancelled` and an error JSON is returned; on
  success the withdrawal is set to `approved`, and the raw API
  response + transaction ID are appended to user meta
  `lemonway_payment_withdraw_details` / `lemonway_payment_withdraw_ids`.
- `Withdraw::sellerBalance()` truncates the Dokan-displayed balance
  to store precision (`dokan_get_seller_balance`, `PHP_INT_MAX`); the
  Lemonway wallet balance is displayed separately on the withdraw
  screen (`dokan_withdraw_content_after_balance` →
  `Dokan::lemonwayBalance()`). The two balances (Dokan ledger vs
  Lemonway wallet) are **not reconciled by this plugin** beyond the
  P2P credits and money-out debits above.
- `processWithdraw_approve()` is a duplicate implementation whose
  filter (`dokan_withdraw_is_valid_request`) is commented out — dead.

### 6.7 Dokan refunds (Pro)

`Dokan\Refund` (all paths require the gateway to be the order's
payment method and `Helper::isReady()`):

1. `dokan_excluded_gateways_from_auto_process_api_refund` adds
   `lemonway-gateway`, opting out of Dokan's generic API refund so
   this class drives the flow.
2. `dokan_refund_approve_vendor_refund_amount` filter
   (`vendor_refund_amount()`, priority 100): **before** approval it
   moves the vendor-refund amount vendor-wallet → technical wallet
   (`POST v2/p2p`, comment truncated to 140 chars). On failure it
   logs and returns the amount unchanged (it never blocks the refund
   by itself). Success stores
   `lemonway_refund_p2p_status_<refund_id> = completed` and appends
   to `lemonway_payment_refund_settlement_details`.
3. `dokan_refund_request_created` action (`processRefund()`):
   type-checks `WeDevs\DokanPro\Refund\Refund`, checks approvable,
   finds the parent order's Lemonway transaction ID and the vendor
   wallet ID (cancels + throws `DokanException` if missing), skips
   manual refunds, checks the wallet balance
   (`Account::getDetails(wallet,'balance')`; ⚠️ compared directly
   against `get_refund_amount()` although `lemonwayBalance()` treats
   the API value as cents — see §13.3), then calls
   `Refund::refund()` → `PUT v2/refund/{transaction_id}` with
   `{amountToRefund: cents, comment}`. Requires
   `transaction.status === 0`. On success: order note, meta
   `lemonway_payment_refund_details` history,
   `lemonway[_test]_order_refund_id[]` list, then
   `$refund->approve([...lemonway args...])`.
4. `add_vendor_withdraw_entry()` (direct insert into Dokan's
   `dokan_vendor_balance` table) is **never called** — dead code; the
   active flow relies on Dokan's own ledger handling during
   `$refund->approve()`.

### 6.8 Other Dokan customisations bundled in this plugin

These are site-specific and unrelated to payments; support staff
should know they ship in the same plugin:

- **Germany commission** (`GermanyCommission`): the active part only
  overrides the Dokan admin template
  `orders/commission-meta-box-html` with
  `templates/dokan/templates/orders/commission-meta-box-html.php`
  (which reads `_santerris_germany_vendor_commission_data` order-item
  meta). The logic that would multiply DE vendors' commission
  percentage/flat by 1.19 (`addExtraCommissionGorGermany()`) has its
  filter registration **commented out** — DE commission is *not*
  currently uplifted by this plugin.
- **RMA / warranty** (`ReturnWarranty`, requires Dokan RMA): removes
  Dokan's product-page warranty block and vendor RMA settings,
  replaces warranty types (`addon_warranty` removed,
  `no_warranty` → "No Refund", `included_warranty` → "Refund"),
  removes the `limited` length option, relabels the My-Account action
  to "Request Refund" (only when the order status matches the
  `rma_order_status` Dokan option), and overrides the
  `rma/request-warranty` template with
  `templates/dokan/templates/rma/request-warranty.php`.
  `set_rma_on_new_vendor()` / `set_rma_on_vendor_login()` exist but
  are never hooked — dead.

---

## 7. Lemonway API Integration

All calls go through `Integrations\Lemonway\Api` (subclasses:
`Payment`, `Account`, `Iban`, `Refund`, `Transaction`).

### 7.1 Authentication

- **Token request:** `POST` the environment's OAuth URL with
  `grant_type=client_credentials`, header
  `Authorization: Basic <api_key>` + `Content-Type: application/x-www-form-urlencoded`
  (`Api::createBearerToken()`).
- **Token cache:** stored in a transient
  (`_lemonway_bearer_access_token` / `_lemonway_test_bearer_access_token`)
  for the API-provided `expires_in`. `getBearerToken()` reuses it.
- **Authenticated calls:** `Authorization: Bearer <token>` +
  `PSU-IP-Address: <setting>` + `Ignorecache: true` on the Basic
  variant. There is no retry/refresh-on-401 logic.
- No user passwords are involved; vendors never see API credentials.

### 7.2 Transport (`Api::makeRequest()` / `getRequest()`)

- WordPress HTTP API, HTTP/1.0, blocking; timeout 30 s for
  `getRequest()` (GET only, requires exact 200), 120 s for
  `makeRequest()` (methods `GET|POST|PUT|DELETE|PATCH`, JSON body via
  `wp_json_encode` unless `content_type_json=false`).
- Success = HTTP 200/201/202/204. Lemonway error envelopes are mapped
  to `WP_Error('lemonway_request_error', …)` from `body.Error.Message`,
  `body.code/body.message`, or `body.error.message`; the `cf-ray`
  response header is kept as `lemonway_debug_id` and attached to
  errors/results. `Api::errorMessage()` translates a small fixed set
  of messages (e.g. `Forbidden`, `Amount higher than your account balance`)
  into friendlier text — everything else passes through raw.
- URL building (`Api::makeUrl()`): default = configured
  `api_endpoint` + **`v2`**; type `onboarding` = onboarding base;
  type `webkit` = webkit base; type `base` = configured endpoint
  without version (unused by current callers).

### 7.3 Endpoint inventory (only endpoints actually called)

| Client method | HTTP | Path (relative to shown base) | Called from |
|---|---|---|---|
| `Payment::webinit` | POST | `v2/moneyins/card/webinit` | card checkout |
| `Payment::rebill` | POST | `v2/moneyins/card/{cardId}/rebill` | subscription renewal |
| `Payment::paypal` | POST | `v2/moneyins/paypal/init` | PayPal checkout |
| `Payment::paypalResume` | POST | `v2/moneyins/paypal/{id}/resume` | verification (PayPal) |
| `Payment::applePayInit` | POST | webkit `direct-payment/xpay/apple/session` (after `webinit`) | Apple Pay checkout |
| `Payment::applePayResume` | POST | webkit `direct-payment/xpay/apple/` | Apple Pay AJAX |
| `Payment::paybybankinit` | POST | `v2/moneyins/paybybank/transfer/init` | Pay-by-Bank checkout |
| `Payment::p2p` | POST | `v2/p2p` | settlement; refund reverse-leg |
| `Transaction::retrieve` | GET | `v2/moneyins?transactionId={id}` | verification, cron, settlement checks |
| `Refund::refund` | PUT | `v2/refund/{transaction_id}` | Dokan Pro refund |
| `Account::createLegalAccount` | POST | onboarding `legal-entity` (new) | vendor onboarding |
| `Account::onboarding` | POST / GET | onboarding `onboardings/company`; `onboardings/{id}/resume` | onboarding create/resume |
| `Account::getLegalAccount` / `getOverview` | GET | onboarding `accounts/{id}` | status reads (overview trimmed + cached 2 min) |
| `Account::getDetails` | GET | `v2/accounts/{wallet_id}` | wallet status/balance |
| `Account::retrieve` | POST | `v2/accounts/retrieve` (by email) | legacy verification flow only |
| `Account::uploadDocument` | POST | `v2/accounts/{wallet}/documents/upload` | KYC / IBAN-proof upload |
| `Account::retrieveUploadDocument` | GET | `v2/accounts/{id}/documents` | dashboard document lists |
| `Iban::iban` | POST | `v2/moneyouts/iban/` | bank linking |
| `Iban::retrieve` | GET | `v2/moneyouts/{id}/iban` | linked-bank display, withdraw gate |
| `Iban::unregister` | PUT | `v2/moneyouts/iban/{id}/unregister` | IBAN deactivation (UI disabled) |
| `Iban::withdraw` | POST | `v2/moneyouts` | vendor payout |

Defined but **unused**: `Account::userAccount`,
`Account::kycstatus`, `Transaction::retrieveAll*`,
`Refund::refundTransaction`, `Iban::bank`, `Api::checkApi` is used
only for the admin API-health notice / vendor dashboard error banner
(`GET v2/accounts/<technical_account_id>` on every admin page load —
see §13.4).

Status vocabularies are labelled in `Api`: payment (`0` Success,
`4` Pending, `6` Error PSP, `7` Cancelled, `16` Authorized — Handler
additionally handles `3`), document types `0,1,2,3,4,5,6,7,11,12,13,21`,
document statuses, IBAN types/statuses (`5` Activated), bank-account
statuses, wallet statuses (`6` Active-payment, `16` Active-technical,
`10` Blocked, `12` Closed, …), account statuses
(`ACCEPTED|CREATED|DENIED|BLOCKED`) and profile statuses
(`ACCEPTED`, `UNDER_ANALYSIS`, `AWAITING_INFORMATION`,
`IDENTITY_VERIFICATION_*`, `REJECTED`, …). Unknown values fall back
to displaying the raw value.

### 7.4 Webhooks and callbacks

- **Endpoint:** `POST /wp-json/lemonway/v1/webhook`
  (`register_rest_route`, `permission_callback => __return_true`),
  URL shown in gateway settings and built by `Helper::getWebhookUrl()`.
- **Auth:** the shared secret must arrive as `?token=…`, header
  `x-lemonway-token`, or `Authorization: Bearer …`; compared with
  `hash_equals()`. Missing secret → `503`, wrong token → `401`,
  >120 req/5 min/IP → `429`, empty payload → `400`
  (`Webhook::receive()`).
- **De-duplication:** identical JSON payloads within 5 min
  (transient keyed by `md5(payload)`) return `200 {duplicate:true}`.
- **Async trigger-only processing:** the request is acknowledged in
  ~1 s; `lemonway_process_webhook` is scheduled +1 s and
  `Webhook::process()` dispatches by `NotifCategory`:
  - Onboarding/wallet (`8,9,13,49,50,52,53,54`):
    `refreshVendorOnboarding()` — resolves the vendor by account ID
    (fallback: wallet ID in `WalletID/WalletId/AccountID/…`),
    re-reads the overview fresh (`Account::getOnboardingStatus(...,true)`),
    persists a newly discovered wallet ID, updates
    `dokan_profile_settings…connected` (never on `error` state),
    appends to `lemonway_onboarding_history_<mode>` (last 20),
    emails the vendor on state change to
    `action_required|rejected|blocked|approved`
    (`Webhook::notifyVendor()` via `wp_mail`), then fires
    `lemonway_account_status_checking`.
  - Payment (`10,11,12,14,15,17,19,20,21,22,37,42,45,47`):
    `refreshPayment()` — resolves orders by candidate transaction IDs
    (live+test meta keys) or by numeric `Reference` prefix, then
    fires `lemonway_payment_status_checking` +
    `lemonway_payment_p2p_transaction` (both idempotent re-reads).
  - Anything else: logged as ignored.
- Redemption-loop requirement: WP-Cron must run for the scheduled
  processing to happen; the webhook itself changes **nothing** until
  the API re-check completes. Category meanings beyond the groupings
  above are Lemonway-dashboard configuration, not defined in code.

---

## 8. Custom Plugin Architecture

### 8.1 Directory layout

```
lemonway.php                  Bootstrap hookup, lemonway() helper, header meta
src/
  Bootstrap.php               request-type loader (see §1.4)
  Config/    Plugin·Classes·Requirements·Setup·I18n
  Common/    Abstracts/Base · Traits/Singleton,Requester · Utils/Errors · Functions
  App/Frontend/  Enqueue · Templates (theme-override loader)
  App/Backend/   Enqueue · Settings (plugins-list link) · Notices (API health)
  Integrations/
    Gateway/   Lemonway · RegisterGateway · Settings · Helper · Handler
               Webhook · BackgroundProcess · Subscriptions
    Lemonway/  Api · Payment · Account · Iban · Transaction · Refund
    Dokan/     Dokan · VendorProfile · Withdraw · Refund · SettingDokan
               GermanyCommission · ReturnWarranty
               Admin/ UserProfile · VendorProfile block
    Form/      Fields (HTML renderer) · Countries (static ISO data)
templates/
  payment-form.php
  dokan/vendor-dashboard/settings/payment/  payment · lemonway-connect
                                          · lemonway-bank-link · linked-banks
                                          · lemonway-upload-document
  dokan/templates/orders/commission-meta-box-html.php   (GermanyCommission override)
  dokan/templates/rma/request-warranty.php              (ReturnWarranty override)
assets/src/{js,sass} → assets/public/{js,css}   (wp-scripts/webpack)
languages/lemonway.pot
```

### 8.2 Important classes and methods

| Class (file) | Role | Key methods |
|---|---|---|
| `Bootstrap` (`src/Bootstrap.php`) | checks requirements, loads i18n, instantiates request-appropriate classes | `loadClasses`, `initClasses`, `getClasses` |
| `Config\Plugin` | header meta + paths via `get_file_data`; filters `lemonway_plugin_data`, `lemonway_plugin_meta_data` | `data()`, `templatePath()`, … |
| `Config\Requirements` | PHP/WP version gate | `check()` (filter `lemonway_plugin_requirements`) |
| `Gateway\Lemonway` | the WC gateway | `process_payment`, `cardProcess`, `paypalProcess`, `applePayProcess`, `paybybankProcess`, `process_refund` (stub), `getPaymentReturnUrl`, `add_lemonway_transaction_note`, AJAX `getOrderPaymentRequestData`, `handleLemonwayApplepay` |
| `Gateway\Settings` | form fields + admin order meta boxes | `fields($payments)`, `metaBox`, `lemonwayDetails` (dashboard links, capability-checked) |
| `Gateway\Helper` | settings/meta accessors, `toCents`, `orderLog`, `log` (WC logger, source `lemonway-<source>`), mode-aware meta keys | `isEnabled/isTestMode/isReady/getPaymentMode`, `getApiKey/getTechnicalAccountId/getPsuIpAddress/getPaypalClientId`, `ensureWebhookSecret`, `getMerchantId/getMerchantAccountId`, `getAllOrdersToProcessed` |
| `Gateway\Handler` | return-URL handling, verification, checkout validation, pay-page AJAX | `lemonwayPaymentHandle`, `lemonwayPaymentResponse`, `createOrder`, `capturePayment`, `do_validation`, `checkoutVendorValidation`, `addToCardVendorValidation`, SDK URL builders |
| `Gateway\Webhook` | REST receiver + async processors | `receive`, `process`, `refreshVendorOnboarding`, `refreshPayment` |
| `Gateway\BackgroundProcess` | cron events + settlement/status/account sweeps | `schedule_event`, `schedule_p2p_transaction`, `payment_status_checking`, `account_status_checking` |
| `Gateway\Subscriptions` | renewal rebills | `process_renewal` |
| `Lemonway\Api` → `Payment/Account/Iban/Refund/Transaction` | §7.3 | `makeRequest/getRequest/getBearerToken/makeUrl`, status label maps |
| `Dokan\Dokan` | withdraw-method registration, settings accessors, status/balance display | `registerLemonwayWithdrawMethod`, `getLemonwaySettings`, `lemonwayConnectionInfo`, `lemonwayBalance` |
| `Dokan\VendorProfile extends Dokan` | vendor dashboard AJAX (`lemonway_dokan_settings`) | `information`, `resumeOnboarding`, `disconnect`, `uploadDocument`, `bankLink`, `ibanUploadDocument`, `DeactivateLinkBankAccount` |
| `Dokan\Withdraw extends Dokan` | payout execution | `processWithdraw`, `processWithdrawApprove`, `validateWithdrawRequest` |
| `Dokan\Refund extends Dokan` | Dokan Pro refunds | `processRefund`, `vendor_refund_amount` |
| `Dokan\SettingDokan` | field definitions per step + rendering via `Form\Fields` | `fields()`, `formStep()` |
| `App\Frontend\Templates` | template location (child theme `lemonway-templates/` → parent → plugin), filters `lemonway_get_template_part`, `lemonway_template_paths`; action `lemonway_get_template_part_<slug>` | `get()`, `locate()` |
| `Common\Functions` (`lemonway()`) | public API for themes/other plugins | `getData()`, `templates()`, `getPostIdByMeta()` |

`Helper::log()` is the central logger: `wc_get_logger()` with source
`lemonway` optionally suffixed (`-webhook`, `-payment-handler`,
`-withdraw`, `-refund`, `-account-status-checking`,
`-payment-status-checking`, `-settlement-p2p-status-checking`,
`-subscription-status`, `-resume-onboarding`). There is no debug
toggle in the settings UI (`Helper::isDebugEnabled()` reads a `debug`
key that no form field sets); logging is effectively always on.

### 8.3 WordPress hooks defined by this plugin

Filters (consumed by WP/Dokan/WC): `woocommerce_payment_gateways`,
`woocommerce_add_to_cart_validation`, `woocommerce_thankyou_order_received_text`,
`woocommerce_order_get_payment_method_title`,
`wcs_view_subscription_actions`,
`woocommerce_subscription_payment_method_changeable`,
`dokan_withdraw_methods`, `dokan_withdraw_method_icon`,
`dokan_withdraw_method_settings_title`,
`dokan_payment_settings_required_fields`,
`dokan_withdraw_method_additional_info`,
`dokan_get_seller_active_withdraw_methods`,
`dokan_withdraw_withdrawable_payment_methods`,
`dokan_get_seller_balance`, `dokan_withdraw_manual_request_enable`,
`dokan_after_withdraw_request`,
`dokan_excluded_gateways_from_auto_process_api_refund`,
`dokan_refund_approve_vendor_refund_amount`,
`dokan_pro_refund_ajax_refund_request_message`,
`dokan_rma_warranty_type`, `dokan_rma_warranty_length`,
`woocommerce_my_account_my_orders_actions`,
`dokan_my_account_my_sub_orders_actions`,
`dokan_get_template_part` (×2 classes), `dokan-admin-vendor-tabs`,
`dokan_get_dashboard_nav`, `plugin_action_links_<plugin>`, plus the
plugin's own filters in §12.

Actions consumed: `init`, `rest_api_init`, `admin_enqueue_scripts`,
`wp_enqueue_scripts`, `admin_notices`, `add_meta_boxes`,
`woocommerce_update_options_payment_gateways_lemonway-gateway`,
`woocommerce_pay_order_after_submit`,
`woocommerce_review_order_after_submit`,
`woocommerce_after_checkout_validation`, `template_redirect`,
`woocommerce_thankyou_lemonway-gateway`,
`woocommerce_email_after_order_table`,
`woocommerce_scheduled_subscription_payment_lemonway-gateway`,
`dokan_withdraw_content_after_balance[_button]`,
`dokan_refund_request_created`, `show_user_profile`,
`edit_user_profile`, `personal_options_update`,
`edit_user_profile_update`, activation/deactivation/uninstall
registration in `lemonway.php`.

### 8.4 AJAX and REST endpoints

| Endpoint | Auth in code | Handler | Purpose |
|---|---|---|---|
| `admin-ajax` `lemonway_create_order` | priv + **nopriv**, nonce sent by JS but **not verified** (see §13.2) | `Handler::createOrder` | pay-page: run `process_payment` for an existing order |
| `admin-ajax` `lemonway_capture_payment` | priv + **nopriv**, nonce not verified | `Handler::capturePayment` | after PayPal approval / manual verify: `lemonwayPaymentHandle` |
| `admin-ajax` `get_order_payment_request_data` | priv + **nopriv** | `Lemonway::getOrderPaymentRequestData` | Apple Pay payment-request payload from current cart |
| `admin-ajax` `lemonway_applepay_process` | priv + **nopriv** | `Lemonway::handleLemonwayApplepay` | submit Apple token to Lemonway resume |
| `admin-ajax` `lemonway_account_status_checking` | priv + **nopriv** ⚠️ | `BackgroundProcess::account_status_checking` | wallet-ID sync for one/all vendors |
| `admin-ajax` `lemonway_dokan_settings` | logged-in only; `dokan_payment_settings_nonce` verified; seller-enabled check | `VendorProfile::profile` | all vendor onboarding/bank/document steps |
| `admin-ajax` `lemonway_deactivate_link_bank_account` | logged-in; nonce `lemonway-ajax-nonce` verified | `VendorProfile::DeactivateLinkBankAccount` | unregister IBAN |
| `admin-ajax` `lemonway_dokan_admin_lemonway_details` | logged-in; `check_ajax_referer` + `manage_woocommerce` | `Admin\VendorProfile::save_vendor_form` | admin edits wallet/account IDs |
| REST `POST lemonway/v1/webhook` | public + shared secret (§7.4) | `Webhook::receive` | Lemonway notifications |
| REST `GET lemonway-dokan-admin-lemonway-details/v1/vendor-block` | `manage_woocommerce` | `Admin\VendorProfile::get_vendor_block_rest` | Dokan-Admin block HTML |

### 8.5 Cron events

Registered in `BackgroundProcess::schedule_event()` (on every
request, guarded by `wp_next_scheduled`):

| Hook | Schedule | Args | Handler behaviour |
|---|---|---|---|
| `lemonway_payment_p2p_transaction` | daily **and** single +120 s after payment | optional order_id | settle one order, or sweep all unsettled completed orders |
| `lemonway_payment_status_checking` | daily (+ webhook/on-demand) | optional order_id | re-verify `pending` orders |
| `lemonway_account_status_checking` | daily (+ webhook/on-demand) | optional user_id | sync wallet IDs |
| `lemonway_process_webhook` | single +1 s | payload array | §7.4 dispatch |

⚠️ The same hook names are used for recurring (arg-less) and
single (with-args) events; `wp_next_scheduled()` checks in
`Handler`/`BackgroundProcess` do not pass args, which can suppress a
needed single event when an arg-less one exists (and vice-versa).
Also, because `schedule_event()` runs at `init` with
`wp_schedule_event(time(), 'daily', …)` whenever the event is absent,
deleting/rescheduling is manual (`wp clear scheduled-events`).

### 8.6 Data inventory (no custom tables)

**Options** (`wp_options`):

| Key | Contents |
|---|---|
| `woocommerce_lemonway-gateway_settings` | all §4 settings incl. clear-text API keys and `webhook_secret` (+ generated `onboarding_webhook_secret`) |
| `lemonway-settings` | read in `Config\Plugin::data()` (`'settings'`) but **never written** anywhere in `src/` — legacy; `Plugin::settings(): string` would `TypeError` on the `false` return if called |

**Transients** (object-cache backed if configured): bearer tokens,
`lemonway_overview_md5(…)` (2 min, trimmed), `lemonway_onboarding_md5(…)`
(5 min), webhook dedupe + rate-limit counters (5 min), plus WP-Cron
events themselves.

**User meta** (per vendor): `lemonway[_test]_merchant_id`,
`lemonway[_test]_merchant_account_id`, `dokan_profile_settings`
(shared with Dokan; Lemonway stores
`payment.lemonway.<mode>.{connected, lemonway_account_id, …submitted KYC}`),
`lemonway_profile_settings_<mode>` (accessor exists; no writer in
current code), `lemonway_profile_document_settings_<mode>`,
`lemonway_profile_iban_settings_<mode>`, `lemonway_onboarding_last_state_<mode>`,
`lemonway_onboarding_history_<mode>` (≤20 entries),
`lemonway_account_blocked_until`, `lemonway_payment_withdraw_details`,
`lemonway_payment_withdraw_ids`, `_dokan_rma_settings` (dead writers).

**Order / subscription meta:** `lemonway_payment_return_data`,
`lemonway[_test]_order_transaction_id`, `lemonway_payment_type`,
`lemonway_payment_mode`, `lemonway_card_registration_id` (also on
subscriptions), `lemonway_transaction_payment_status`,
`lemonway_transaction_payment_psp_message`,
`lemonway_transaction_lemonway_payment_status`,
`lemonway_payment_transactions_details` (history arrays),
`lemonway_p2p_transaction_id`, `lemonway_p2p_transaction_status`,
`lemonway_p2p_transaction_details`, `lemonway_p2p_retry_after`,
`lemonway_payment_settlement_details`,
`lemonway_payment_refund_details`,
`lemonway_payment_refund_settlement_details`,
`lemonway_refund_p2p_status_<refund_id>`,
`lemonway[_test]_order_refund_id` (array),
`lemonway[_test]_order_transfer_id` (accessor only, no writer found),
`lemonway_payment_transactions_pending_details` /
`…_error_details` (read by Settings callbacks that are never
registered as meta boxes — dead), `has_sub_order` (read; set by
Dokan), `_santerris_germany_vendor_commission_*` (dead code path).

**Attachment meta:** `lemonway[_test]_upload_document_id` on KYC
attachments. Files live under `wp-content/uploads/lemonway/<Y>/<m>/`.

**Dokan/WooCommerce tables:** only read via Dokan APIs
(`dokan()->commission`, `dokan()->withdraw`) — the sole direct table
write (`$wpdb->dokan_vendor_balance`) is in dead code
`Refund::add_vendor_withdraw_entry()`.

Uninstall (`Config\Setup::uninstall()`) deletes **nothing**: options,
meta, cron events and uploaded documents all survive uninstall.

---

## 9. Payment Flow (complete lifecycle)

```mermaid
sequenceDiagram
    participant C as Customer
    participant WC as WooCommerce
    participant JS as checkout JS
    participant LW as Lemonway
    participant DB as WP-Cron / webhook
    participant V as Vendor wallet

    C->>WC: cart contains product(s)
    WC->>WC: add-to-cart / checkout validation (§5.4)
    Note over WC: blocked unless every seller has a wallet ID
    C->>JS: place order (tender selected)
    JS->>WC: checkout POST / lemonway_create_order
    WC->>LW: money-in init (technical account, autoCommission=false)
    LW-->>WC: {id, webKitToken / redirectionUrl / session}
    WC->>WC: order → pending, store txn id + tender + mode
    JS->>LW: Hosted Fields submit / PayPal approval / Apple Pay / bank redirect
    LW-->>C: redirect to thank-you URL (lemonway-payment=1…)
    C->>WC: order-received page
    WC->>LW: GET moneyins?transactionId (Handler verification)
    alt amount matches & status 0
        WC->>WC: payment_complete()
        WC->>DB: schedule lemonway_payment_p2p_transaction +120s
    else pending (4/16)
        WC->>WC: on-hold; daily cron + webhook re-check (§5.5)
    else failed/cancelled
        WC->>WC: failed / cancelled
    end
    DB->>LW: verify vendor approved (fresh overview) — retry in 24h if not
    DB->>LW: POST /p2p technical → vendor wallet (Dokan seller earning)
    LW-->>DB: transaction {status:3}
    DB->>WC: store p2p id/status/history on order + sub-order
    Note over V: vendor earning now withdrawable in Dokan;
    Note over V: withdraw → POST /moneyouts to verified IBAN (§6.6)
```

Key invariants to preserve when modifying:

1. **The webhook and the browser redirect are untrusted input.** Only
   the API re-read + amount equality check (`Handler`) may complete an
   order; only a fresh `getOnboardingStatus(..., $force=true)`
   `approved` state may release a P2P settlement
   (`Account::hasPaymentAccept()`).
2. **Technical wallet is the hub.** Money-in credits it, P2P debits
   it per sub-order, refunds credit it back from the vendor first.
   Its `accountId` comes from settings (`technical_account_id`,
   default `MKP`) in every payload — a wrong value silently settles
   against the wrong wallet.
3. **References:** money-ins use the WC order ID as `reference`
   (renewals append `-<time>`); P2P comments embed order/sub-order
   IDs; withdrawals use `withdraw id: …`. Webhook order resolution
   by reference relies on the numeric prefix.

---

## 10. Troubleshooting

Start from *WooCommerce → Status → Logs* (sources `lemonway-*`),
the order's meta boxes (§8.2 `Gateway\Settings`), and
*Tools → Site Health* / WP-Cron status. The wp-admin API notice
(`App\Backend\Notices` → `Api::apiErrorMessage()`) shows the last
`GET accounts/<technical>` failure.

| Symptom | Likely cause (code path) | Check / fix |
|---|---|---|
| Gateway missing at checkout | `enabled=no`, or API key empty for the active mode (`Helper::isReady`), or JS not enqueued because gateway unavailable / not classic checkout | Settings §4; confirm classic checkout; check `lemonway_payment` object exists |
| "product/vendor is not eligible to be paid with Lemonway" | seller has no `lemonway_merchant_id` in the **active mode** (§5.4) | vendor onboarding state; complete §6.1; admin can set IDs manually (§6.2) |
| Order stuck `pending` after paying | verification never ran or status 4/16; WP-Cron down; `response_wkToken` check failed in `lemonwayPaymentResponse` | logs `lemonway-payment-status-checking`; order meta `lemonway_transaction_payment_status`; test cron; then trigger `lemonway_payment_status_checking` with the order ID |
| Order paid in Lemonway but WC not completed | amount mismatch (`creditAmount ≠ toCents(total)`) — no status branch runs, internal status stays `cancelled` | compare order total vs tx `creditAmount`; currency/decimals (§4.4); refund/reconcile manually |
| Paid order never settles to vendor | settlement skipped: vendor not `approved`, retry timestamp in future, P2P status ≠ 3, or daily sweep missed it (HPOS §13.4) | meta `lemonway_p2p_retry_after`, logs `lemonway-settlement-p2p-status-checking`; fire `lemonway_payment_p2p_transaction` with order ID |
| Vendor appears "Not connected" after onboarding | overview cached (5 min) or account not `ACCEPTED`/wallet ≠ 6 | `?lemonway-refresh=1`; check raw statuses in `lemonwayConnectionInfo`; webhook categories enabled (§7.4) |
| Withdrawal button missing / manual withdraw disabled | no IBAN with status `5` on the wallet (`Withdraw::validateWithdrawRequest`) | Bank Link tab; upload proof of IBAN (type 2); wait for Lemonway IBAN verification |
| Withdrawal cancelled with error | no wallet ID, IBAN not activated, or money-out rejected (`processWithdrawApprove`) | logs `lemonway-withdraw`; error mapping in `Api::errorMessage()`; Lemonway balance ≥ amount + charge |
| Dokan refund throws / cancels | missing transaction ID or wallet ID; balance check (§6.7 ⚠️); Lemonway refund status ≠ 0 | logs `lemonway-refund`; parent-order transaction meta; vendor wallet balance |
| WC-admin refund "succeeds" but customer got nothing | **expected with current code** — `process_refund()` is a stub (§5.6) | use the Dokan refund flow, or implement §14 item 5 |
| Webhook returns 401/503/429 | wrong/absent `token`, secret rotated in one place only, or >120 req/5 min/IP | settings vs dashboard URL §4.3; logs `lemonway-webhook`; `LEMONWAY_WEBHOOK_SECRET` must match the dashboard |
| Webhook accepted (200) but nothing changed | category not in the handled lists (§7.4), vendor/order not found by IDs, or cron not running the +1 s event | logs `lemonway-webhook` ("No vendor found…", "Ignoring unknown webhook category"); enable categories 49/50/8/13/52 + payment ones in dashboard |
| Apple Pay button absent / session fails | `applepay` not in `payments`, device/browser without Apple Pay, or wrong `site_title/site_url` (domain) for the environment | §4.2 Apple fields; `get_order_payment_request_data` response; Lemonway domain registration |
| PayPal button errors / wrong merchant | `paypal_client_id` empty for the mode, or hard-coded merchant ID (§2.2) mismatch | settings; `Handler::getPaypalSdkUrl()` |
| Card fields never mount | Hosted Fields SDK blocked/slow (10 retries × 500 ms in JS) or tender not enabled | network to `webkit.lemonway.fr`; `lemonway-card-sdk` handle |
| "Subscriptions can only be purchased using Card" | by design (§5.2/5.7) | enable `card` in `payments`; ensure WC Subscriptions active |
| Renewal order failed | missing/malformed `lemonway_card_registration_id` on the subscription | subscription meta; logs `lemonway-subscription-status` |
| Admin order page shows "No history available" | history meta written under different keys (§8.6) or order predates the plugin | check meta names in §8.6; dashboard deep-links need correct transaction meta |

---

## 11. Security and Best Practices

### 11.1 What the code does well

- **Webhook:** shared secret with `hash_equals()`, constant override
  via `wp-config.php`, rate limiting, payload de-duplication, fast
  ack + async processing, and — most importantly — webhooks never
  mutate state directly; both pipelines re-read authoritative API
  state (`Webhook`, `Account::hasPaymentAccept` fresh-read).
- **Payment verification:** server-side re-fetch + exact amount
  equality before `payment_complete()` (`Handler::lemonwayPaymentHandle`).
- **Vendor AJAX:** `lemonway_dokan_settings` verifies
  `dokan_payment_settings_nonce` and that the current user is an
  enabled seller acting on their own account; IBAN deactivation
  verifies `lemonway-ajax-nonce`; Dokan-Admin AJAX uses
  `check_ajax_referer` + `manage_woocommerce`; its REST block route
  has a capability `permission_callback`.
- **KYC uploads:** extension + MIME validation, size window,
  randomized filenames, deny-all `.htaccess`, attachment deleted on
  API failure, duplicate-document handling.
- **Input/output hygiene (general):** consistent
  `sanitize_text_field`/`sanitize_email`/`wp_unslash` on submission,
  `esc_html`/`esc_attr`/`esc_url` in templates, `$wpdb->prepare()`
  in `Functions::getPostIdByMeta()`, trimmed/cached onboarding
  overviews (no KYC payloads cached).
- **Secrets:** webhook secret can live in `wp-config.php`
  (`LEMONWAY_WEBHOOK_SECRET`) instead of the DB; bearer tokens are
  short-lived transients.

### 11.2 Known gaps found in review (prioritised)

1. **Checkout AJAX nonce is sent but never verified.**
   `Enqueue` creates `lemonway_checkout_nonce` and the JS sends it,
   but `Handler::do_validation()` has the nonce check commented out,
   and `Lemonway::handleLemonwayApplepay()` /
   `getOrderPaymentRequestData()` perform no nonce, capability or
   order-key checks. Combined with `nopriv` registration,
   `lemonway_create_order`, `lemonway_capture_payment`,
   `lemonway_applepay_process` and `get_order_payment_request_data`
   are unauthenticated state-changing endpoints callable by anyone
   who knows/guesses an order ID. Impact is reduced (not eliminated)
   because final state still requires the API amount/status check —
   but `handleLemonwayApplepay` additionally trusts POSTed
   `order_id`/`webkitToken`/`rawPaymentResponsePaymentData` without
   `isset()` guards and never re-checks that the order belongs to
   the caller. **Fix:** verify the nonce server-side in
   `do_validation()` and the Apple Pay handler; require the WC
   order key for order-scoped actions.
2. **Unauthenticated account-sync trigger.**
   `wp_ajax_nopriv_lemonway_account_status_checking` lets anyone
   force wallet-sync API calls (rate it, remove `nopriv`, or add a
   secret/nonce). The same hook doubles as the internal cron/
   webhook action name, so third-party callers can fire it too.
3. **Stub refund reports success.** `process_refund()` returning
   `true` without moving money (§5.6) is a financial-integrity risk
   for admins using the standard WC refund UI.
4. **Sensitive data in logs and order meta.** Full API responses
   (transactions, P2P, withdrawals, webhook payloads + IP) are
   written to WC logs (`Helper::log`, `Helper::orderLog`) and the
   complete money-in result to `lemonway_payment_return_data`.
   Restrict log access, set retention, and redact before sharing
   logs with support/Lemonway.
5. **Order meta boxes lack explicit capability checks** (except
   `lemonwayDetails`). `transactionsDetails`, `settlementDetails`,
   etc. print raw JSON histories; they are only on the admin order
   screen (which itself requires edit rights), but add
   `current_user_can('manage_woocommerce')` for defence in depth.
6. **Credentials at rest:** API key and webhook secret sit in
   `wp_options` in clear text (the `wp-config.php` constant mitigates
   only the webhook secret). Protect DB backups/exports accordingly;
   consider moving the API key to a constant as well.
7. **KYC files are real media attachments.** Despite randomized
   names and `.htaccess`, on nginx (or misconfigured servers) the
   files may be directly web-accessible and attachments may be
   exposed via media APIs. Ensure the `uploads/lemonway/` deny rule
   exists at server level and attachments are not public.
8. **Return-handler trust quirks:** `_wpnonce` on return URLs is
   generated but not verified; authorisation effectively rests on
   the WC order key + `response_wkToken == order_id` + the API
   re-check. `lemonwayPaymentResponse()` also trusts the order key
   from `$_GET['key']` — standard WC behaviour, but note it in audits.

### 11.3 Hardening checklist for production

- Define `LEMONWAY_WEBHOOK_SECRET` in `wp-config.php`; rotate it in
  both Lemonway dashboard and settings together; keep the URL
  `?token=` only if Lemonway cannot send headers.
- Restrict who can view WC logs / order meta boxes; enable log
  rotation/retention on the host.
- White-list the server IP for `PSU-IP-Address` with Lemonway;
  keep sandbox and live creds strictly separate and re-verify
  `test_mode` after any staging clone (a cloned sandbox with
  `test_mode=off` will use live keys against live wallets).
- Verify WP-Cron (or a real cron hitting `wp-cron.php`) — settlement,
  pending sweeps and webhook processing all depend on it.
- Server-level deny for `uploads/lemonway/**`; disable attachment
  pages if not needed.
- HTTPS everywhere (webhook, return URLs, Apple Pay domain) —
  Lemonway hosted flows assume it.

---

## 12. Developer Documentation

### 12.1 Plugin-provided filters

| Filter | Args | Where |
|---|---|---|
| `lemonway_plugin_data` | plugin data array (paths, slug, settings…) | `Config\Plugin::data()` |
| `lemonway_plugin_meta_data` | header meta array | `Config\Plugin::data()` |
| `lemonway_plugin_requirements` | `['php'=>…, 'wp'=>…]` | `Config\Requirements::specifications()` |
| `lemonway_initialized_classes` | class list before instantiation | `Bootstrap::initClasses()` |
| `lemonway_get_template_part` | template names, slug, name, args | `Templates::getFileNames()` |
| `lemonway_template_paths` | ordered path map | `Templates::getPaths()` |

### 12.2 Plugin-provided actions

| Action | Args | Fired by |
|---|---|---|
| `lemonway_class_initialize_failed` | `\Throwable`, class name | `Bootstrap::initClasses()` |
| `lemonway_get_template_part_<slug>` | slug, name, args | `Templates::get()` |
| `lemonway_account_status_checking` | user_id | `Dokan::__construct`, webhook pipeline (also the cron/AJAX name — same string, see §11.2.2) |
| `lemonway_payment_status_checking` | order_id | webhook `refreshPayment()` (cron handler also bound) |
| `lemonway_payment_p2p_transaction` | order_id | `Handler` (+120 s schedule), webhook, cron |
| `lemonway_process_webhook` | decoded payload array | `Webhook::receive()` (+1 s) |

### 12.3 Using the plugin from code

```php
// Linked data / templates
$data = lemonway()->getData();                 // paths, version, settings…
lemonway()->templates()->get('payment-form', null, ['available_payment_types' => []]);
$order_id = lemonway()->getPostIdByMeta('lemonway_upload_document_id', $doc_id);

// Settings & mode (Helper is the canonical accessor — do not read the option raw)
use Lemonway\Integrations\Gateway\Helper;
$mode  = Helper::getPaymentMode();             // 'sandbox' | 'live'
$key   = Helper::getApiKey();
$tech  = Helper::getTechnicalAccountId();      // marketplace wallet
$wallet = Helper::getMerchantId($vendor_id);   // vendor Lemonway wallet
$acct   = Helper::getMerchantAccountId($vendor_id);
$tx_key = Helper::getOrderTransactionIdKey();  // mode-aware order meta key

// Trigger the standard pipelines (idempotent re-reads)
do_action('lemonway_payment_status_checking', $order_id);
do_action('lemonway_payment_p2p_transaction', $order_id);
do_action('lemonway_account_status_checking', $vendor_id);

// Force a settlement attempt now (bypasses the +120s schedule)
do_action('lemonway_payment_p2p_transaction', $order_id);
```

Template overrides: copy a template into your child theme under
`lemonway-templates/` (e.g. `lemonway-templates/payment-form.php`) —
`Templates::getPaths()` checks child theme → parent theme → plugin.
Dokan templates for commission/RMA are resolved through Dokan's own
`dokan_get_template_part` filter (already overridden by the plugin
itself, §6.8).

### 12.4 Extending safely

- **Never** settle or complete orders from webhook/return payloads —
  always go through `Handler::lemonwayPaymentHandle()` /
  `Account::hasPaymentAccept()` which re-read the API.
- New tender types: add the option in `Gateway\Lemonway::getPayments()`,
  a branch in `process_payment()` + a `process*` method, a case in
  `templates/payment-form.php`, and a JS branch in
  `lemonway-checkout-payment.js` (then `npm run build`). Note the
  broken fall-through for unknown types (§14.2) — fix that first.
- New cron work: reuse the existing hook names or register new ones
  in `BackgroundProcess::hooks()`; pass args explicitly and check
  `wp_next_scheduled($hook, $args)` **with** args.
- New vendor data: follow the mode-suffixed key pattern
  (`Helper::get*Key($test_mode)`) so sandbox/live never collide.
- Logging: `Helper::log($message, $category, $level, $source)` —
  keep payloads minimal; never log API keys/secrets.
- Style/tooling: `composer lint` / `composer check-style`
  (PHPCS + WPCS + WooCommerce sniffs, `phpcs.xml.dist`),
  `composer static-analysis` (PHPStan), `npm run build`.

---

## 13. Known Issues and Code Quirks (evidence-based)

### 13.1 Non-functional / stub paths

- WC `process_refund()` stub (§5.6).
- `wire-transfer` tender: unreachable from settings/UI and broken
  if posted (§4.4, §5.2).
- Germany commission uplift: implemented but its filter is
  commented out (§6.8).
- IBAN deactivation UI button commented out (§6.4); document-upload
  tab commented out (§6.3).
- Dead methods: `Account::userAccount`, `Account::kycstatus`,
  `Api::checkApi` (health-check only), `Transaction::retrieveAll*`,
  `Refund::refundTransaction`, `Iban::bank`, `Withdraw::processWithdraw_approve`,
  `Refund::add_vendor_withdraw_entry`, `ReturnWarranty::set_rma_on_*`,
  `BackgroundProcess::trigger_on_admin_edit_page` (hook commented),
  `Settings::transactionsPendingDetails/transactionsErrorDetails`
  (no meta box registered), legacy `checkEmail`/`verification` wizard.

### 13.2 Security-relevant quirks

See §11.2 (nonce not verified on checkout AJAX, `nopriv` account
sync, sensitive logging, meta-box capabilities, credentials at rest).

### 13.3 Logic quirks to be aware of before touching money paths

- `Helper::isSellerEnableForReceivePayment()` /
  `isSellerEnableForSelling()` second operands are meta-**key names**
  (always truthy) — effectively only the ID value is checked.
- `Dokan\Refund::processRefund()` compares the API balance (cents,
  per `lemonwayBalance()`) directly with `get_refund_amount()` (major
  units) — the insufficient-balance guard will essentially never
  trigger for typical amounts; verify against Lemonway's balance
  semantics before relying on it. The same file calls
  `$lemonway_refund->get_error_message()` on an array response in
  the `status !== 0` branch, which would fatal if reached.
- `Gateway\Lemonway::process_payment()` calls
  `$process_result->get_error_message()` whenever the result lacks
  `['id']` — including when `$process_result` is `false`/`true`
  (unknown tender, `wire-transfer`). Unknown/empty
  `lemonway_payment_type` values therefore error out ungracefully.
- `Handler::do_validation()` accumulates errors but does not return
  early; a missing order leads to calls on a non-order value.
- `Account::userAccount()` puts `phoneNumber`/`mobileNumber` at the
  args top level instead of inside `data` (dead code, but fix if
  ever revived). `Api::makeRequest()` assumes `body.message` exists
  when `body.code` is set.
- `Withdraw::processWithdraw()` references an undefined `$request`
  variable for the note (harmless, but the note is never saved).
- `VendorProfile::validateAndUploadFile()` minimum-size constant is
  10 KB while messages say 100 KB.
- P2P/withdraw success checks use strict `=== 3` / `!== 5` type
  comparisons against API-decoded values — if Lemonway returns
  strings, settlements/withdrawals will be rejected as failures.
  (JSON decoding normally yields ints; keep tests on this.)

### 13.4 Compatibility / performance notes

- **Classic checkout only** (§1.3). Blocks/Store API checkout will
  not render the tender UI or JS flows.
- **HPOS:** order meta boxes handle the HPOS screen; most order
  reads use `wc_get_orders`/`wc_get_order` (HPOS-safe). The daily
  P2P sweep, however, queries `WP_Query` `post_type=shop_order`
  (legacy posts) with `posts_per_page=-1` — under HPOS the sweep may
  miss orders (the +120 s single event and webhooks still work).
  The pending sweep uses `wc_get_orders(limit=-1)` — unbounded;
  large backlogs will mean long cron runs.
- **Admin overhead:** `Notices::apiInfoAdminNotice()` performs a
  live `checkApi()` GET on **every** wp-admin page load (plus a
  possible OAuth round-trip). The vendor dashboard payment template
  likewise calls `apiErrorMessage()`, `isLinkedIban()`,
  `retrieveUploadDocument()` etc. per render. Overview/status
  transients (2/5 min) mitigate repeats, but watch TTFB on admin.
- **Bootstrap fallback:** without an optimized Composer classmap the
  plugin tokenizes every PHP file under `src/` on each request
  (`getByExtraction`). Always ship `composer dumpautoload -o` output.
- Time limits are generous (120 s HTTP timeout on money calls);
  a slow Lemonway can tie up checkout/cron workers — monitor.

---

## 14. Missing Information / Clarification Needed

The following could not be determined from the source alone and
should be confirmed with the site owner / Lemonway before production
reliance. Nothing in §§1–13 assumes answers to these.

1. **Live & sandbox `api_endpoint` values.** No default exists in
   code; `makeUrl()` just appends `/v2`. Obtain the issued endpoints
   from Lemonway per contract/environment and record them here.
2. **Empty/unknown tender handling.** Decide the intended behaviour
   (currently a fatal-prone error branch, §13.3) and fix
   `process_payment()` to return a clean failure array.
3. **`response_wkToken` semantics.** The return handler requires
   `intval($_GET['response_wkToken']) === $order_id`. Confirm what
   Lemonway actually appends for card/paybybank returns; if it is
   the webkit token, this check will reject legitimate returns.
4. **Currencies.** Which currencies is the Lemonway contract
   enabled for? Code assumes 2-decimal minor units everywhere and
   sends no currency on v2 money-ins.
5. **Refund policy.** Is the WooCommerce-admin refund UI supposed to
   work (then `process_refund()` must call `PUT v2/refund/{id}` and
   handle the reverse P2P), or must admins use Dokan refunds only
   (then `process_refund` should return `WP_Error`)? Also confirm
   whether manual Dokan refunds (currently pass-through) are an
   accepted offline path.
6. **Germany commission.** Should the ×1.19 DE uplift be active?
   The method exists; its hook is commented out. The admin template
   already displays the meta the method would write.
7. **Wire transfer.** Was bank-wire money-in intended (readme says
   yes)? It needs a settings option, form UI, a real API call and a
   `process_payment` result shape. Currently broken/unreachable.
8. **PayPal merchant IDs** hard-coded in `Handler::getPaypalSdkUrl()`
   (`KCTDS29WU63AG` / `LR8FJ9ETQ5YC6`): confirm they are the
   merchant's own PayPal merchant IDs for live/sandbox; consider
   moving to settings.
9. **Apple Pay domain registration.** Code passes `site_url` as
   `domainName` to Lemonway's session endpoint. Confirm the domain
   is registered/validated with Apple via Lemonway (no domain
   association file is served by this plugin).
10. **PSU-IP-Address source/value** per environment and whether it
    must be the end-customer IP or the server IP — code sends the
    configured setting verbatim on every Bearer call.
11. **Minimum versions** for WooCommerce, Dokan Lite/Pro and WC
    Subscriptions actually supported/tested (only header values
    exist; Dokan Pro features are assumed). Also confirm the
    intended PHP floor (7.1 header vs 7.4 readme).
12. **Webhook notification profile** in the Lemonway dashboard:
    exact category list enabled (code handles the groups in §7.4;
    settings text only names 49/50 and 8/13/52 plus "payment
    notifications"). Confirm categories `9,53,54` and the payment
    set are enabled as intended.
13. **Legacy artefacts:** option `lemonway-settings` (read, never
    written), `onboarding_webhook_secret` (written, never read),
    `lemonway_profile_settings_<mode>` (read, never written),
    `lemonway_order_transfer_id` (accessor only) — confirm they can
    be removed or if an external process writes them.
14. **Terms page ID `2243`** hard-coded in `SettingDokan` for the
    site-terms checkbox link — confirm it is the correct page on
    production (it will differ on staging/clones).
15. **Balance units** returned by `GET v2/accounts/{wallet}`
    (`balance` field): code divides by 100 for display but compares
    raw against major-unit refund amounts (§13.3). Confirm cents.
16. **Dashboard workspace slug `santerris`** hard-coded in
    `Settings::lemonwayDetails()` deep links — fine for this site,
    breaks if the Lemonway workspace is renamed.
17. **Dokan ledger reconciliation:** after P2P settlement and
    money-out withdrawal, are Dokan's own `dokan_vendor_balance`
    entries expected to be written by Dokan core (via the withdraw/
    refund managers) — the plugin's direct-insert helper is dead —
    and is there an external reconciliation report? Not in code.

---

*Generated from a full source review of this repository
(`lemonway.php`, `src/**`, `templates/**`, `assets/src/**`,
`composer.json`, `package.json`, `readme.txt`). Behavioural claims
were verified against the code paths cited; items that could not be
verified from source are listed in §14 rather than assumed.*

---

## 15. Complete Function & Method Reference (detailed)

This section documents **every named function/method in the plugin**
(~380 across the 41 PHP files in `src/` plus `lemonway.php`), grouped
by file and class, followed by the JavaScript methods in §15.9 and the
template files in §15.8. For each method: signature and line number,
visibility, what it does, its inputs/outputs, and its side effects
(hooks fired, meta/options written, API calls made). Methods marked
**dead** have no caller / no active hook registration (see §13.1);
methods marked **stub** exist but do not perform the real operation.

Reading aid: `init()` methods are called by `Bootstrap::initClasses()`
on every discovered class — an empty `init()` means "no hooks; class
exists only to be instantiated/called directly". Constructors marked
"Bootstrap-loaded" run on every request of the relevant type.

### 15.1 Core bootstrap, config and common utilities

#### `lemonway.php` (global namespace)

- **`lemonway()`** (L78, global function) — Returns a new
  `Lemonway\Common\Functions` instance; the public entry point for
  themes/other plugins (`lemonway()->getData()`, `lemonway()->templates()`).
  The file also defines `LEMONWAY_PLUGIN_FILE`, loads Composer
  autoload (`vendor/autoload.php`), registers
  `Config\Setup` activation/deactivation/uninstall hooks, and hooks
  `new \Lemonway\Bootstrap($autoloader)` to `init` (with `wp_die` on
  failure).

#### `src/Bootstrap.php` — `Lemonway\Bootstrap` (extends `Base`, uses `Requester`)

- **`__construct($composer)`** (L81) — Orchestrates startup in order:
  `startExecutionTimer()` → `checkRequirements()` → `setLocale()` →
  `getClassLoader()` → `loadClasses(Classes::get())` → `debugger()`.
  State kept in public `$bootstrap` (debug flag/timings), `$class_list`,
  `$composer`, `$requirements`, `$i18n`.
- **`checkRequirements()`** (L96) — Instantiates `Config\Requirements`
  and calls `check()` (PHP/WP version gate, §15.1 `Requirements`).
- **`setLocale()`** (L108) — Instantiates `Config\I18n`, calls `load()`.
- **`getClassLoader($composer)`** (L122) — Stores the Composer
  `ClassLoader` returned by `vendor/autoload.php` for classmap lookups.
- **`loadClasses($classes)`** (L133) — For each entry from
  `Classes::get()`, skips it if its `on_request` type(s) don't match
  the current request (`Requester::request()`), otherwise collects
  classes via `getClasses($class['init'])`; then `initClasses()`.
- **`initClasses()`** (L158) — Applies filter
  `lemonway_initialized_classes` to the class list, then for each
  class: `new $class()`, `->init()`; on any `Throwable` fires
  `lemonway_class_initialize_failed` and `Errors::wpDie()`s. Filter
  is the supported way to add/remove auto-loaded classes.
- **`getClasses(string $target_namespace)`** (L192) — Prefixes the
  target with the plugin namespace. If the optimized Composer
  classmap contains `\Bootstrap`, collects all classmap keys starting
  with the target namespace (fast path); otherwise falls back to
  `getByExtraction()`.
- **`getByExtraction($target_namespace)`** (L239) — Slow fallback:
  tokenizes every PHP file under `src/` (`filesFromThisDir()`),
  extracts the (single, PSR-4) class per file (`extractClasses()`),
  keeps those under the namespace (`classBelongsTo()`).
- **`extractClasses($file_data, $classes = [])`** (L268) — Walks
  `token_get_all()` output, tracks `T_NAMESPACE`, captures the first
  `T_CLASS` name; returns fully-qualified class names.
- **`filesFromThisDir(): \RegexIterator`** (L295) — Recursive
  `.php` file iterator over `src/`; only used by the fallback path.
- **`classBelongsTo($classes, $target_namespace)`** (L309) — Appends
  classes whose FQCN starts with `$target_namespace` to `class_list`.
- **`startExecutionTimer()`** (L322) / **`stopExecutionTimer($timer, $tag)`** (L338) —
  No-ops unless `$bootstrap['debug'] === true`; otherwise record/
  format `microtime` elapsed strings into `$bootstrap`.
- **`debugger()`** (L349) — If debug is on, hooks `shutdown` to print
  a highlighted `var_export($this->bootstrap)` overlay (development
  only; shipping value is `false`).

#### `src/Config/Plugin.php` — `Lemonway\Config\Plugin` (Singleton trait)

Central read-only access to header meta and paths. `data()` merges
`get_file_data(LEMONWAY_PLUGIN_FILE, …)` (name, uri, description,
version, author, text-domain, required-php/wp, namespace) with the
filterable (`lemonway_plugin_data`) defaults: `settings`
(`get_option('lemonway-settings')` — legacy, never written),
`plugin_path`, `plugin_url`, `plugin_template_folder='templates'`,
`slug='lemonway'`, `title`, `ext_template_folder='lemonway-templates'`;
whole result filterable via `lemonway_plugin_meta_data`.

- **`data(): array`** (L35) — builds the merged array above (called
  repeatedly; no internal caching).
- **Simple getters** (each returns the corresponding `data()` key as
  `string`): `pluginPath()` (L83), `templatePath()` (L93, path + `/templates`),
  `templateFolder()` (L103), `extTemplatePath()` (L113, path + `/lemonway-templates`
  — note: plugin-relative, used only inside the plugin dir),
  `extTemplateFolder()` (L123), `settings()` (L133 — ⚠️ declared
  `: string` but the option is normally `false`, so calling it would
  `TypeError`; unused in `src/`), `version()` (L143), `requiredPhp()`
  (L153), `requiredWp()` (L163), `name()` (L173), `title()` (L183),
  `slug()` (L193), `uri()` (L203), `url()` (L213), `description()`
  (L223), `author()` (L233), `authorUri()` (L243), `textDomain()`
  (L253), `domainPath()` (L263), `namespace()` (L273).

#### `src/Config/Classes.php` — `Lemonway\Config\Classes`

- **`get(): array`** (L25, static) — The Bootstrap loading map:
  `[['init'=>'Integrations'], ['init'=>'App\Frontend','on_request'=>'frontend'], ['init'=>'App\Backend','on_request'=>'backend']]`.
  There is deliberately **no** `rest`/`cron`/`cli` entry — REST and
  cron requests load `Integrations` only (plus whatever those classes
  register themselves).

#### `src/Config/Requirements.php` — `Lemonway\Config\Requirements` (extends `Base`)

- **`specifications(): array`** (L40) — Filterable (`lemonway_plugin_requirements`)
  `['php' => plugin required-php, 'wp' => required-wp]` from header meta.
- **`check()`** (L55) — `version_compare` PHP and WP against the
  specifications; on failure calls `displayRequirementNotice()`
  (which `Errors::pluginDie()`s). This is the gate actually run at boot.
- **`versionCompare()`** (L92) — Alternate/legacy combined checker;
  **not called** anywhere (boot uses `check()`). If revived, note its
  comparison direction kills the plugin when `compare >= current`.
- **`displayRequirementNotice(string $title, string $message)`** (L141, private) —
  Delegates to `Errors::pluginDie($message, $title, plugin_basename(__FILE__))`.

#### `src/Config/Setup.php` — `Lemonway\Config\Setup` (Singleton trait; static lifecycle)

- **`activation()`** (L32, static) — Capability check
  (`activate_plugins`), then `flush_rewrite_rules()`. No tables/
  options/cron created (§3). (The file also has an unused import of a
  non-existent `Lemonway\Integrations\Datebase\Database` class —
  harmless until referenced.)
- **`deactivation()`** (L54, static) — Capability check, flush rewrite rules.
- **`uninstall()`** (L76, static) — Capability check only; **deletes nothing**.

#### `src/Config/I18n.php` — `Lemonway\Config\I18n` (extends `Base`)

- **`load()`** (L28) — `load_plugin_textdomain('lemonway', false, <dir>/languages)`.

#### `src/Common/Abstracts/Base.php` — `Lemonway\Common\Abstracts\Base` (abstract)

- **`__construct()`** (L34) — Sets `$this->plugin = Plugin::init()`
  (the Singleton `Plugin` instance) for every subclass
  (`Bootstrap`, `Templates`, enqueue classes, `Functions`, …).

#### `src/Common/Traits/Singleton.php` — `Lemonway\Common\Traits\Singleton`

Used by `Config\Plugin` and `Config\Setup`. Holds `private static $instance`.

- **`__construct()`** (L37, `final private`) — Empty; prevents external
  instantiation except via `init()`.
- **`__clone()`** (L46, private) — Calls `_doing_it_wrong()` ("Cheatin' huh?").
- **`__wakeup()`** (L56, public) — Same `_doing_it_wrong()` guard against unserializing.
- **`init(): self`** (L66, `final public static`) — Lazily creates and
  returns the single instance (`new self()`).

#### `src/Common/Traits/Requester.php` — `Lemonway\Common\Traits\Requester`

Used by `Bootstrap` to decide which class groups to load.

- **`request(string $type): bool`** (L32) — Dispatches to the
  `is*()` predicates below (`installing_wp|frontend|backend|rest|cron|cli`);
  unknown types `Errors::wpDie()` and return `false`.
- **`isInstallingWp(): bool`** (L65) — `defined('WP_INSTALLING')`.
- **`isFrontend(): bool`** (L75) — Not backend, not cron, not REST.
- **`isAdminBackend(): bool`** (L85) — `is_user_logged_in() && is_admin()`
  (note: anonymous admin hits, e.g. `admin-ajax.php` for guests, are
  treated as *frontend* for loading purposes).
- **`isRest(): bool`** (L95) — `defined('REST_REQUEST')`.
- **`isCron(): bool`** (L105) — `wp_doing_cron()` or `DOING_CRON`.
- **`isCli(): bool`** (L115) — `WP_CLI` constant true.

#### `src/Common/Utils/Errors.php` — `Lemonway\Common\Utils\Errors` (static utility)

- **`getPluginData(): array`** (L29, static) — `Plugin::init()->data()`.
- **`wpDie($message,$subtitle,$source,$exception,$title)`** (L43, static) —
  Logs via `writeLog()`, then `wp_die()` with a formatted heading
  including source file and exception. Used for fatal requirements/
  unknown-request/class-load failures.
- **`pluginDie($message,$subtitle,$source,$exception,$title)`** (L80, static) —
  Stores the formatted message in `$GLOBALS['lemonway_die_notice']`,
  hooks `admin_notices` to print it, and hooks a (currently no-op;
  `deactivate_plugins` is commented out) `admin_init` callback.
- **`writeLog($log)`** (L128, static) — If `WP_DEBUG`, `error_log(print_r(...))`
  for arrays/objects or the raw string otherwise.
- **`writeLogCron($message)`** (L144, static) — Maintains
  `log/cron-error.log` in the plugin dir via `WP_Filesystem`
  (5 MB rotation), single-line sanitized entries; only when
  `WP_DEBUG` + `WP_DEBUG_LOG`. **Not called** by current code paths.

#### `src/Common/Functions.php` — `Lemonway\Common\Functions` (extends `Base`; returned by `lemonway()`)

- **`getData(): array`** (L28) — `$this->plugin->data()` (see `Plugin` above).
- **`templates(): Templates`** (L38) — Returns a **new**
  `App\Frontend\Templates` each call (not a singleton); used as
  `lemonway()->templates()->get(...)` in gateway/Dokan rendering.
- **`getPostIdByMeta($meta_key, $meta_value)`** (L42) — Prepared
  `$wpdb` query: first `post_id` in `wp_postmeta` matching key+value,
  `LIMIT 1`. Used by `Helper::getUploadDocumentPostId()`.

#### `src/App/Frontend/Enqueue.php` — `Lemonway\App\Frontend\Enqueue` (extends `Base`)

- **`init()`** (L29) — Hooks `wp_enqueue_scripts` → `enqueueScripts()`.
- **`enqueueScripts()`** (L46) — Enqueues `frontend.css`; enqueues
  `lemonway-dokan-payment.js` (deps jquery, wp-i18n) and localizes
  `ajaxObj` (`ajaxUrl`, `security` = `lemonway-ajax-nonce`,
  `loadingText`); **registers** (not enqueues) the three third-party
  SDKs — Lemonway Hosted Fields (`Handler::getCardHostedFieldsSdkUrl()`),
  Apple Pay (`applepay.cdn-apple.com`), PayPal
  (`Handler::getPaypalSdkUrl()`) — and registers
  `lemonway-checkout-payment.js`; then `paymentScripts()`.
- **`paymentScripts()`** (L123) — Gate: only on cart/checkout/pay
  (`is_cart|is_checkout|$_GET['pay_for_order']`), only when
  `lemonway-gateway` is an available gateway, and only on the checkout
  or checkout-pay page. Enqueues each SDK whose tender is enabled in
  the `payments` setting, enqueues the checkout script, and localizes
  `lemonway_payment` (`is_checkout_page`, `lemonway_payments`,
  `nonce` = `lemonway_checkout_nonce` — created here, **never verified
  server-side**, §11.2.1 — `is_checkout_pay_page`, `order_id` from the
  `order-pay` query var, `ajaxurl`).

#### `src/App/Frontend/Templates.php` — `Lemonway\App\Frontend\Templates` (extends `Base`)

Theme-override template loader (Gamajo-style). Search order: child
theme `lemonway-templates/` → parent theme → plugin `templates/`.

- **`init()`** (L33) — Intentionally empty (instantiated on demand).
- **`get($slug, $name = null, $args = [], $load = true): string`** (L56) —
  Fires `lemonway_get_template_part_<slug>`, builds candidate file
  names (`getFileNames()`), returns `locate()` result (loaded via
  `load_template()` when `$load`).
- **`getFileNames($slug, $name, $args): array`** (L78, protected) —
  `["$slug-$name.php"?, "$slug.php"]`, filterable via
  `lemonway_get_template_part`.
- **`locate($template_names, $load=false, $require_once_file=true, $args=[]): string`** (L115) —
  First existing file across `getPaths()` (with per-instance path
  cache), optionally `load_template()`d with `$args` extracted.
- **`getPaths(): array`** (L160, protected) — Child theme (1) →
  parent theme (10) → plugin `templates/` (100), filterable via
  `lemonway_template_paths`, returned sorted/trailing-slashed.

#### `src/App/Backend/Enqueue.php` — `Lemonway\App\Backend\Enqueue` (extends `Base`)

- **`init()`** (L28) — Hooks `admin_enqueue_scripts`.
- **`enqueueScripts()`** (L45) — Enqueues `jquery-ui-datepicker`
  (used by the vendor date fields), `backend.js`, and localizes the
  same `ajaxObj` (`lemonway-ajax-nonce`) as the frontend.

#### `src/App/Backend/Notices.php` — `Lemonway\App\Backend\Notices` (extends `Base`)

- **`init()`** (L28) — Hooks `admin_notices`.
- **`apiInfoAdminNotice()`** (L45) — Instantiates `Lemonway\Api` and
  calls `adminNotice()` → `apiErrorMessage(true)`: a **live API GET
  on every admin page load** (§13.4); prints an error banner only
  when the technical-account check fails.

#### `src/App/Backend/Settings.php` — `Lemonway\App\Backend\Settings` (extends `Base`)

- **`init()`** (L27) — Hooks `plugin_action_links_<plugin basename>`.
- **`addSettingsLink($links)`** (L46) — Prepends a "Settings" link to
  `admin.php?page=wc-settings&tab=checkout&section=lemonway-gateway`.

### 15.2 Gateway classes (`src/Integrations/Gateway/`)

#### `RegisterGateway.php` — `Lemonway\Integrations\Gateway\RegisterGateway`

- **`init()`** (L24) — Hooks filter `woocommerce_payment_gateways`.
- **`registerGateway($gateways)`** (L35) — Appends
  `'Lemonway\Integrations\Gateway\Lemonway'` and returns the list.

#### `Lemonway.php` — `Lemonway\Integrations\Gateway\Lemonway` (extends `WC_Payment_Gateway`)

Gateway ID `lemonway-gateway`, `has_fields=true`. Constructor (L85)
builds `Settings`, `Payment`, `Transaction` helpers, sets
title/description from options, declares `products`+`refunds`
support (plus subscription/tokenization support when `card` ∈
`payments`), and registers two AJAX pairs in the constructor (so a
Bootstrap-loaded instance also handles them):
`wp_ajax[_nopriv]_get_order_payment_request_data` and
`wp_ajax[_nopriv]_lemonway_applepay_process`.

- **`__construct()`** (L85) — see above; also calls `init_form_fields()`
  and `init_settings()` after reading the `payments` option (option
  read here happens before `init_settings()` re-loads them — standard
  WC pattern, kept as-is).
- **`getOrderPaymentRequestData()`** (L139) — AJAX (priv+nopriv, no
  nonce/capability check): builds the Apple Pay payment request from
  the *current session cart* — base country, store currency,
  `supportedNetworks=[visa, masterCard]`,
  `merchantCapabilities=[supports3DS]`, total = site name + cart
  total (2 dp) — and `wp_send_json_success()`s it.
- **`handleLemonwayApplepay()`** (L161) — AJAX (priv+nopriv): reads
  `order_id`, `webkitToken`, `rawPaymentResponsePaymentData` from
  `$_POST` (**without `isset()` guards or nonce/order-key checks**,
  §11.2.1), loads the order, builds `{webkitToken, merchantCheckoutUrl,
  payerName (billing name), rawPaymentResponse:{details}}`, calls
  `Payment::applePayResume()`; on `WP_Error` adds a WC notice and
  returns JSON error, else JSON success with the API result.
- **`init()`** (L215) — Hooks
  `woocommerce_update_options_payment_gateways_lemonway-gateway` →
  `process_admin_options` (WC settings save).
- **`init_form_fields()`** (L228) — `$this->form_fields =
  $this->setting_lemonway->fields($this->getPayments())`.
- **`getPayments()`** (L232, private) — Tender options
  `card|paypal|paybybank|applepay`; if the saved option is non-empty,
  returns saved values first (preserving admin-chosen order), then
  any missing options appended. Empty saved option → all four.
- **`log($message)`** (L264, public static) — Legacy logger: lazily
  creates `WC_Logger`, writes under source `Lemonway` when
  `self::$log_enabled` (static `true`). Distinct from
  `Helper::log()` used by the rest of the plugin.
- **`payment_fields()`** (L273) — Echoes the (kses-filtered,
  autop'd) description, then renders `payment-form` template with
  `available_payment_types` from `Helper::getAvailablePyamentTypes()`
  (note: the template re-reads the `payments` setting itself and
  ignores this argument — §15.8).
- **`process_payment($order_id)`** (L299) — Main dispatch (§5.2):
  validates order, reads sanitized `lemonway_payment_type`, enforces
  card-only for subscriptions, dispatches to
  `paypalProcess/cardProcess/applePayProcess/paybybankProcess`, the
  broken `wire-transfer => true` branch, else `false`. On any result
  without `['id']` it enters the error branch and calls
  `$process_result->get_error_message()` — ⚠️ fatal-prone for
  `false`/`true` results (§13.3). On success: order → `pending`,
  writes meta `lemonway_payment_return_data`, mode-specific
  transaction-id key, `lemonway_payment_type`,
  `lemonway_payment_mode`, order note via
  `add_lemonway_transaction_note()`; for card subscriptions also
  stores `cardId` on order + each subscription
  (`lemonway_card_registration_id`, plus type/mode meta). Returns the
  custom success array described in §5.2 consumed by checkout JS.
- **`paypalProcess($order_id)`** (L443) — Builds the PayPal money-in
  payload: `redirections` (return/error/cancel URLs from
  `getPaymentReturnUrl()`), `transaction{reference=order_id,
  accountId=technical, totalAmount=cents(total), comment,
  autoCommission=false}`, `amountBreakdown{totalItems=cents(subtotal),
  shipping=cents(shipping+shipping tax), totalItemTaxes,
  handling/shippingDiscount=0, discount}`, `items` from
  `getProductItemsForPaypal()`, `delivery{address=billing,
  receiver=formatted billing name}` → `Payment::paypal()`.
- **`getPaymentReturnUrl($order_id, $status='cancel')`** (L493) —
  Validates status ∈ `cancel|success|error` (else `false`), loads the
  order, returns the WC thank-you URL with `lemonway-payment=1`,
  `payment=<status>`, `_wpnonce=wp_create_nonce('lemonway_payment_<id>')`
  (note: the nonce is generated here but never verified on return, §11.2.8).
- **`getProductItemsForPaypal(\WC_Order $order)`** (L511, public static) —
  Per line item (skipping `subtotal <= 0`): `merchantAccountId` =
  vendor wallet (`Helper::getMerchantId(product author)`),
  `description` = item name, `type` 1=physical/2=digital-or-virtual,
  `unitAmount` = cents(subtotal), `quantity` = 1 (always — quantity
  is **not** taken from the line item).
- **`cardProcess($order_id)`** (L536) — Payload `{returnUrl, errorUrl,
  cancelUrl, registerCard=(order contains subscription),
  reference=order_id, accountId=technical, totalAmount=cents,
  comment, autoCommission=false}` → `Payment::webinit()`.
- **`applePayProcess($order_id)`** (L560) — Like `cardProcess` but
  `registerCard=false` and `threeDS{challengeMode: Force_threeDS}` →
  `Payment::applePayInit()` (webinit + Apple session, §15.3).
- **`paybybankProcess($order_id)`** (L587) — `countryCode` from
  sanitized `$_POST['billing_country']`, whitelisted
  FR/ES/IT/DE/PT else forced `DE`; payload as card →
  `Payment::paybybankinit()`.
- **`process_refund($order_id, $amount=null, $reason='')`** (L626) —
  **Stub**: returns `WP_Error` if `can_refund_order()` fails,
  otherwise `true` **without any Lemonway call** (§5.6).
- **`add_lemonway_transaction_note($order, $transaction_id)`** (L643) —
  Adds internal (non-customer) order note "Lemonway transaction ID: …";
  no-ops for non-`WC_Order` arguments (subscription renewal path passes
  renewal orders only).

#### `Settings.php` — `Lemonway\Integrations\Gateway\Settings`

Gateway admin: form-field definitions + order meta boxes. Note the
class name collides conceptually with `App\Backend\Settings` — they
are different classes in different namespaces.

- **`init()`** (L25) — Hooks `add_meta_boxes` → `metaBox()`, and
  calls `Helper::ensureWebhookSecret()` (so opening any screen
  generates the webhook secret if missing, §4.3).
- **`metaBox()`** (L31) — Resolves the screen ID HPOS-aware
  (`CustomOrdersTableController` enabled → `wc_get_page_screen_id('shop-order')`,
  else legacy `shop_order`), registers five boxes:
  `lemonway_payment_transactions_details`, `…_settlement_details`,
  `…_refund_details`, `…_refund_settlement_details` (advanced),
  `lemonway_details` (side).
- **`transactionsDetails($post)`** (L73) — Pretty-printed JSON of
  order meta `lemonway_payment_transactions_details`, or "No history
  available."; accepts `WP_Post` or order object. (No explicit
  capability check — §11.2.5.)
- **`transactionsPendingDetails($post)`** (L91) — Same, for meta
  `…_pending_details`. **Dead**: no meta box registered for it.
- **`transactionsErrorDetails($post)`** (L110) — Same, for meta
  `…_error_details`. **Dead** (never registered/written).
- **`settlementDetails($post)`** (L129) — Same, meta
  `lemonway_p2p_transaction_details`.
- **`refundDetails($post)`** (L148) — Same, meta
  `lemonway_payment_refund_details`.
- **`refundSettlementDetails($post)`** (L167) — Same, meta
  `lemonway_payment_refund_settlement_details`.
- **`fields($payments)`** (L189) — The full WooCommerce settings
  schema (§4.1/§4.2/§4.3): enabled/title/description/instructions,
  `payments` multiselect (sortable class for `backend.js`),
  `test_mode`, live + `test_` credential pairs
  (psu/api_endpoint/api_key/technical_account_id default `MKP`/
  paypal_client_id/site_title/site_url), webhook title block (shows
  URL + `?token=` when a secret exists) and `webhook_secret`
  (default = current `Helper::getWebhookSecret()`).
- **`lemonwayDetails($post)`** (L328) — Side box: requires
  `manage_woocommerce`; builds dashboard deep-links
  (`<env-dashboard>/santerris/transactions/<tx>/details` and
  `…/transactions/p2p/<settlement>/details`; env base
  `sb-bo.lemonway.com` sandbox / `dashboard.lemonway.com` live;
  workspace slug hard-coded `santerris`, §14.16) from order meta
  transaction/settlement IDs.

#### `Helper.php` — `Lemonway\Integrations\Gateway\Helper` (all-static utility; `init()` empty L25)

Settings/meta accessors. Mode-aware key pattern: every vendor/order
key has live (`lemonway_…`) and test (`lemonway_test_…`) variants,
selected by `isTestMode()` unless `$test_mode` is passed explicitly.

- **`isEnabled()`** (L33) — `woocommerce_lemonway-gateway_settings['enabled'] === 'yes'`.
- **`isTestMode()`** (L44) — `['test_mode'] === 'yes'`.
- **`isReady()`** (L55) — Enabled **and** non-empty `getApiKey()` (used to gate refunds/Dokan paths).
- **`getPaymentMode()`** (L69) — `'sandbox'` if test mode else `'live'` (stored in order meta; used as the Dokan settings sub-key).
- **`getGatewayId()`** (L78) — Always `'lemonway-gateway'`.
- **`getGatewayTitle()`** (L82) — Configured `title` or "Lemonway Payment".
- **`getSiteUrl()`** (L88) / **`getSiteTitle()`** (L94) — Mode-aware
  Apple Pay domain/display-name settings; fall back to site host /
  blog name.
- **`getSettings($key=null)`** (L106) — Raw gateway option array, or
  one key if present.
- **`getWebhookSecret()`** (L123) — `LEMONWAY_WEBHOOK_SECRET` constant
  wins; else settings `webhook_secret`; else `''`.
- **`ensureWebhookSecret()`** (L138) — Returns existing secret, else
  generates `wp_generate_password(48,false,false)`, stores it as both
  `webhook_secret` and `onboarding_webhook_secret` in the gateway
  option (`update_option(..., false)` = not autoloaded), returns it.
- **`getWebhookUrl()`** (L165) — `rest_url('lemonway/v1/webhook')`.
- **`getPsuIpAddress()`** (L174), **`getTechnicalAccountId()`** (L186),
  **`getApiKey()`** (L198), **`getApiEndpoint()`** (L210),
  **`getPaypalClientId()`** (L421) — Mode-aware raw settings values
  (empty string when unset; no defaults except none — technical
  account's `MKP` default lives in the form field, not here).
- **`getOnboardingApiEndpoint()`** (L224) — Hard-coded:
  sandbox `https://onboarding-api.sandbox.lemonway.com`, live
  `https://onboarding-api.lemonway.com`.
- **`getWebkitApiEndpoint()`** (L236) — Hard-coded:
  sandbox `https://sandbox-webkit.lemonway.fr`, live `https://webkit.lemonway.fr`.
- **`isSellerEnableForReceivePayment($seller_id)`** (L240) — Wallet ID
  **and** `getMerchantKey()` truthy — ⚠️ second operand is the key
  *name*, always truthy (§13.3).
- **`isSellerEnableForSelling($seller_id)`** (L244) — Account-ID key
  name truthy **and** account ID value — same quirk; unused in flow paths.
- **`isDebugEnabled()`** (L253) — Reads a `debug` setting no form
  field provides; effectively always `false`.
- **`getMerchantKey($test_mode=null)`** (L267) — `'lemonway_test_merchant_id'|'lemonway_merchant_id'` (wallet-ID user-meta key).
- **`getMerchantId($seller_id=null, $test_mode=null)`** (L280) — Wallet ID from user meta.
- **`updateMerchantId($user_id, $value, $test_mode=null)`** (L290) — Sanitized write of the wallet ID.
- **`getMerchantAccountIdKey($test_mode=null)`** (L300) — `'lemonway_test_merchant_account_id'|'lemonway_merchant_account_id'` (legal account-ID key).
- **`getMerchantAccountId($seller_id=null, $test_mode=null)`** (L312) — Legal account ID from user meta.
- **`updateMerchantAccountId($user_id, $value, $test_mode=null)`** (L319) — Writes legal account ID (unsanitized here; callers sanitize).
- **`getUploadDocumentKey($test_mode=null)`** (L329) — `'lemonway_test_upload_document_id'|'lemonway_upload_document_id'` (attachment post-meta key).
- **`getUploadDocumentId($attachment_id, $test_mode=null)`** (L341) — Lemonway document ID for an attachment.
- **`getUploadDocumentPostId($meta_value)`** (L345) — Attachment ID by Lemonway document ID via `lemonway()->getPostIdByMeta()` with the **current mode's** key.
- **`getAvailablePyamentTypes()`** (L372) — Static card-brand map
  (`CB_VISA_MASTERCARD`, `MAESTRO*`, `BCMC`, `P24*`, `DINERS*`,
  `PAYLIB`, `IDEAL*`, `MASTERPASS*`, `BANK_WIRE*` — `*` = not really
  cards; comment copied from a MangoPay ancestor). Passed to the
  payment-form template, which ignores it. (Method name typo
  "Pyament" is the real API.)
- **`getOrderTransactionIdKey($test_mode=null)`** (L382) — `'lemonway_test_order_transaction_id'|'lemonway_order_transaction_id'`.
- **`getOrderTransactionID($order)`** (L395) — Accepts order or ID;
  returns `(string)` transaction meta or `''`.
- **`getOrderTransferIdKey($test_mode=null)`** (L407) / **`getOrderTransferId($order)`** (L413) —
  `'lemonway[_test]_order_transfer_id'` accessor pair; no writer exists in code.
- **`getPercentage($price, $extra_amount)`** (L437) — `extra*100/price` (unused).
- **`displayNoticeOnVendorDashboard()`** (L448) — Reads a
  `display_notice_on_vendor_dashboard` setting no form field sets (unused).
- **`toCents($value)`** (L461) — `intval(round(wc_format_decimal($v,2)*100))`;
  the only money conversion in the plugin (§4.4 caveat).
- **`getAllOrdersToProcessed($order)`** (L475) — If meta
  `has_sub_order` truthy: all child `shop_order`s (`wc_get_orders`
  parent=ID, limit −1); else the order itself. Non-order → `[]`.
- **`orderLog($order, string $meta_key, array $details)`** (L507) —
  Appends `{time: current_time('mysql'), data}` to an order-meta
  history array and saves the order (used for transaction/settlement/
  refund histories).
- **`log($message, $category='', $level='debug', $source='')`** (L536) —
  Central logger: `wc_get_logger()->log($level, 'lemonway[-$source]', array)`;
  no-ops if `wc_get_logger` is unavailable. Callers pass structured
  arrays (often full API responses — §11.2.4).
- **`getRefundIdsByOrderKey($test_mode=null)`** (L555) — `'lemonway_test_order_refund_id'|'lemonway_order_refund_id'`.
- **`getRefundIdsByOrder($order)`** (L562) — Normalizes that meta to an array (`''`→`[]`, scalar→`[scalar]`).
- **`limitText($text, $limit=100)`** (L581) — `mb_*` truncation with `...`; used to cap refund/P2P comments at 140 chars.

#### `Handler.php` — `Lemonway\Integrations\Gateway\Handler`

`__construct()` (L37) creates `Payment` + `Transaction` clients.

- **`init()`** (L42) — Registers: `display_checkout_buttons` on
  `woocommerce_pay_order_after_submit` (20) and
  `woocommerce_review_order_after_submit`; `checkoutVendorValidation`
  on `woocommerce_after_checkout_validation` (15, 2 args);
  `addToCardVendorValidation` filter
  `woocommerce_add_to_cart_validation`; AJAX
  `lemonway_create_order` + `lemonway_capture_payment` (priv+nopriv);
  `lemonwayPaymentResponse` on `template_redirect`;
  `thankyouPage` filter, `addPendingStatus` on
  `woocommerce_thankyou_lemonway-gateway`, `emailPendingStatusNote`
  on `woocommerce_email_after_order_table`;
  `lemonway_payment_method_title` filter
  `woocommerce_order_get_payment_method_title`.
- **`addPendingStatus($order_id)`** (L72) — On the thank-you page,
  if meta status is `pending`, prints inline CSS + a "Payment
  Status: Pending" overview item.
- **`thankyouPage($thankyou_text, $order)`** (L100) — Filter: appends
  the pending warning (+ mapped PSP reason via `Payment::errorMessage()`)
  when meta status is `pending`.
- **`emailPendingStatusNote($order)`** (L119) — Echoes the same
  pending note into order emails (`printf` return value is echoed
  directly by WC's email template hook).
- **`createOrder()`** (L132) — AJAX (pay page): `do_validation()` →
  `(new Lemonway)->process_payment(order_id)`; failure clears the WC
  session notices and JSON-errors the gateway result, else JSON-success.
- **`lemonwayPaymentResponse()`** (L154) — `template_redirect`
  return handler (§5.5): bail unless checkout + `key` + `order-received`
  + order-key match + not completed/processing + gateway is Lemonway
  + no status meta yet; then require `lemonway-payment`, `payment`,
  and `intval(response_wkToken) === order_id` (else error notice +
  redirect to pay URL + `exit`); run `lemonwayPaymentHandle()`; stay
  on success/pending, else notice + redirect + `exit`.
- **`getCardHostedFieldsSdkUrl()`** (L214, public static) — Mode-aware
  Hosted Fields SDK URL (`…/hosted-fields-sdk-2.0.0.iife.js`).
- **`getPaypalSdkUrl()`** (L218, public static) — PayPal SDK URL with
  settings client-id, **hard-coded merchant-id** (live `KCTDS29WU63AG`,
  sandbox `LR8FJ9ETQ5YC6`), store currency, `intent=capture`.
- **`display_checkout_buttons()`** (L229) — Echoes the PayPal button
  container and `<apple-pay-button>` markup after the WC submit
  button (visibility toggled by checkout JS).
- **`checkoutVendorValidation($data, $errors)`** (L250) — §5.4:
  groups cart items by product author; errors for sellers without a
  wallet ID (lists their product links). Flags the order as
  subscription via the *last* cart item's product type `product_pack`
  guard (returns early) — note `$product_id` here is the last loop
  value, a latent bug if cart ordering changes.
- **`addToCardVendorValidation($passed, $product_id)`** (L299) — §5.4:
  only blocks when Lemonway is the sole available gateway and the
  product's seller has no wallet ID.
- **`capturePayment()`** (L338) — AJAX (priv+nopriv): try
  `do_validation()` + `lemonwayPaymentHandle()`; exceptions become a
  `failed` result array; JSON success iff result status `completed`.
- **`lemonwayPaymentHandle($order, $transaction_id=null)`** (L357) —
  The verification core (§5.5): PayPal resume first (if tender is
  PayPal), `Transaction::retrieve()`, history log, strict amount
  equality, status switch `0/3/4/6/7/16/default`, meta writes,
  structured log, returns `{type,status,message,data}`. On `status 0`
  calls `$order->payment_complete()` and schedules
  `lemonway_payment_p2p_transaction` at +120 s (guarded by
  `wp_next_scheduled` **without args**).
- **`do_validation()`** (L527) — AJAX pre-check: order_id from POST
  (nonce check present only as a comment — §11.2.1), order exists,
  transaction meta exists; each failure sends JSON error. ⚠️ Does
  not return early between checks, so a missing order can fatal on
  `->get_meta()` (§13.3). Returns the `WC_Order` on success.
- **`lemonway_payment_method_title($title, $order)`** (L583) — Appends
  the tender label ("Card"/"PayPal"/"Pay By Bank"/"Apple Pay") to the
  title for Lemonway orders with a known `lemonway_payment_type`.
- **`log($log_message, $category='Payment Handler', $level='debug')`** (L604) —
  Delegates to `Helper::log(..., 'payment-handler')`.

#### `Webhook.php` — `Lemonway\Integrations\Gateway\Webhook`

Constants: `ONBOARDING_CATEGORIES = 8,9,13,49,50,52,53,54`;
`WALLET_CATEGORIES = 8,13,52`; `PAYMENT_CATEGORIES =
10,11,12,14,15,17,19,20,21,22,37,42,45,47` (§7.4).

- **`init()`** (L52) — Hooks `rest_api_init` → `registerRoute()`,
  `lemonway_process_webhook` → `process()`.
- **`registerRoute()`** (L60) — `POST lemonway/v1/webhook`,
  callback `receive()`, `permission_callback => __return_true`
  (auth is the shared secret, checked in `receive()`).
- **`receive(WP_REST_Request $request)`** (L80) — §7.4 in full:
  secret presence (503) → `isAuthorized()` (401) → `isRateLimited()`
  (429) → payload from JSON/body params/raw body (400 if empty) →
  audit log (payload + IP) → md5 dedupe transient (200 duplicate) →
  `wp_schedule_single_event(+1s, 'lemonway_process_webhook', [payload])`
  → `200 {success:true}`.
- **`process($payload)`** (L160) — Cron entry: reads sanitized
  `NotifCategory`; onboarding group → `refreshVendorOnboarding()`,
  payment group → `refreshPayment()`, else logs "ignoring".
- **`refreshVendorOnboarding($payload)`** (L197, private) — Resolves
  vendor IDs by account ID, falling back to wallet-ID candidates
  (`WalletID, WalletId, AccountID, AccountId, IntId, ExtId`); per
  vendor: fresh `Account::getOnboardingStatus(..., true)`, persist a
  newly found wallet ID, wallet-category logging,
  `syncVendorOnboardingState()`, then fires
  `lemonway_account_status_checking`.
- **`syncVendorOnboardingState($vendor_id, $status, $category='')`** (L314, private) —
  Unless state is `error`, writes `connected = can_accept_payments`
  into `dokan_profile_settings…payment.lemonway.<mode>`; appends to
  `lemonway_onboarding_history_<mode>` (keeps last 20), sets
  `lemonway_onboarding_last_state_<mode>`; on state change calls
  `notifyVendor()`.
- **`notifyVendor($vendor_id, $status)`** (L370, private) — `wp_mail`s
  the vendor (subject `[<site>] Lemonway onboarding update`, body =
  state label + description + Dokan Lemonway settings URL) only for
  states `action_required|rejected|blocked|approved`.
- **`refreshPayment($payload)`** (L408, private) — Resolves order IDs
  via `transactionCandidates()` + `findOrdersByTransactionId()`
  (fallback `findOrderFromReference()`); per order fires
  `lemonway_payment_status_checking` then
  `lemonway_payment_p2p_transaction`.
- **`findVendorsByAccountId($account_id)`** (L466, private) — Users
  (max 20/mode) with the legal-account meta key = value, both modes.
- **`findVendorsByWalletId($wallet_id)`** (L498, private) — Same by wallet-ID meta key, both modes.
- **`findOrdersByTransactionId($transaction_id)`** (L531, private) —
  `wc_get_orders(limit 5, ids)` matching either mode's transaction-id meta key.
- **`findOrderFromReference($payload)`** (L567, private) — Parses
  leading integers (`/^(\d+)(?:-|$)/`) from `Reference|reference|ExtId`
  and returns that order ID if it exists (relies on money-in
  `reference = order_id`).
- **`transactionCandidates($payload)`** (L598, private) — Unique
  sanitized scalars from `TransactionId|TransactionID|Transaction|IntId|Id|PaymentId|ExtId`.
- **`firstValue($payload, $keys)`** (L623, private) — First non-empty sanitized scalar among keys.
- **`isRateLimited()`** (L645, private) — Per-IP transient counter:
  ≥120 requests / 5 min → `true` (429). Counter resets by expiry only.
- **`isAuthorized(WP_REST_Request $request, $secret)`** (L670, private) —
  Token from `x-lemonway-token` header, else `token` param, else
  `Authorization: Bearer …`; `hash_equals()` comparison.

#### `BackgroundProcess.php` — `Lemonway\Integrations\Gateway\BackgroundProcess`

- **`init()`** (L30) — `hooks()` + `schedule_event()`.
- **`hooks()`** (L53) — Binds `lemonway_payment_p2p_transaction` →
  `schedule_p2p_transaction`, `lemonway_payment_status_checking` →
  `payment_status_checking`, `lemonway_account_status_checking` →
  `account_status_checking`, and the last one also to AJAX
  priv+nopriv (`wp_ajax[_nopriv]_lemonway_account_status_checking` —
  ⚠️ §11.2.2). Test hooks below it are commented out.
- **`trigger_on_admin_edit_page($screen)`** (L67) — Manual-refresh
  helper for order edit screens (legacy + HPOS) firing both payment
  actions. **Dead**: its `current_screen` hook is commented out.
- **`trigger_on_user_edit_page($screen)`** (L101) — Same idea for
  `user-edit` screens; also never hooked. Dead.
- **`schedule_event()`** (L117, protected) — Registers the three
  daily recurring events if absent (§8.5 arg-less caveat).
- **`account_status_checking($user_id=null)`** (L129) — Wallet-ID
  sync (§6.2): single-user mode early-returns when a wallet exists;
  batch mode queries users with an account ID, empty/missing wallet
  ID, and not currently blocked (`lemonway_account_blocked_until`
  < now or absent); per user calls `Account::getLegalAccount()`,
  requires `status === 'ACCEPTED'` + `profiles[0].wallets[0].id`
  (⚠️ assumes profile index 0 — newer reads use `findProfile()`),
  else sets `blocked_until = +1 day`; writes wallet ID via
  `Helper::updateMerchantId()`. Returns `true`.
- **`payment_status_checking($order_id=null)`** (L279) — Pending
  sweep (§6.5): `wc_get_orders(limit=-1, meta status='pending')`
  (or just the given order), skips completed/processing orders and
  orders without a transaction ID, re-verifies each still-pending
  one via `Handler::lemonwayPaymentHandle()` after a
  `Transaction::retrieve()` sanity call. Returns `false` when no
  orders found, else void/`null`.
- **`schedule_p2p_transaction($order_id=null)`** (L390) — Settlement
  engine (§6.5 flowchart): single-order or full sweep
  (`WP_Query` shop_order, processing/on-hold/completed, parent 0,
  payment completed, not settled, limit −1). Per order: re-reads the
  money-in (must be status `0`), expands sub-orders
  (`Helper::getAllOrdersToProcessed()`), per sub-order: skip if
  already settled / `lemonway_p2p_retry_after` in future; gate on
  `Account::hasPaymentAccept()` (fresh read; failure →
  retry_after +24 h); `Payment::p2p()` technical→vendor for
  `dokan()->commission->get_earning_by_order($sub,'seller')`;
  success iff `transaction.status === 3` (strict), then note + meta
  (`lemonway_p2p_transaction_id/status`, history) ; parent marked
  completed in `lemonway_p2p_transaction_status` only when every
  processed sub-order succeeded. Returns `bool`.

#### `Subscriptions.php` — `Lemonway\Integrations\Gateway\Subscriptions` (extends `Gateway\Lemonway`)

- **`init()`** (L24) — Filter `wcs_view_subscription_actions`:
  unsets `change_payment_method` for this gateway's subscriptions;
  filter `woocommerce_subscription_payment_method_changeable`:
  forces `false` for `lemonway-gateway`; action
  `woocommerce_scheduled_subscription_payment_lemonway-gateway` →
  `process_renewal` (the two filters use inline closures capturing
  `$this`).
- **`get_handler()`** (L64, private) — Returns `new Handler()` (verification reuse).
- **`process_renewal(float $renewal_total, WC_Order $renewal_order): void`** (L74) —
  §5.7: bail on invalid/already-paid order; reject `<= 0` totals
  (order → failed); find renewal subscription + validate
  `lemonway_card_registration_id` (`ctype_alnum` after stripping
  `-_`) else fail order; `Payment::rebill()` with technical account,
  cents total, reference `<order>-<time>`; on missing
  `transaction.id` fail order; else store the new transaction ID +
  note on the renewal order and run `Handler::lemonwayPaymentHandle()`.

### 15.3 Lemonway API clients (`src/Integrations/Lemonway/`)

All classes extend `Api`. Endpoint summary in §7.3; transport/auth in
§7.1–7.2. Unless noted, methods return the decoded JSON array on
success or `WP_Error` on failure (`makeRequest()` contract).

#### `Api.php` — `Lemonway\Integrations\Lemonway\Api` (base client)

Properties: `$test_mode`, `$api_auth_url` (mode-aware, set in
constructor), `$api_base_url` (from settings endpoint),
`$api_onboarding_base_url`, `$api_webkit_url` (both mode-hard-coded
via `Helper`), `$api_version='v2'`, `$bearer_token_key`
(mode-aware transient key), `$additional_request_header=[]`.
Constructor (L93) sets all of the above from `Helper` at
instantiation time — a long-running request keeps the credentials
that were current when the client was constructed.

- **`init()`** (L86) — Empty (Bootstrap calls it; base client has no hooks).
- **`__construct()`** (L93) — see above.
- **`adminNotice(): void`** (L107) — `apiErrorMessage(true)` (admin banner, §13.4).
- **`makeUrl($path, $type=''): string`** (L118) — Trims leading `/`;
  base = onboarding/webkit/configured-base per `$type`, else
  configured endpoint + `/v2`; returns `trailingslashit(base).path`.
- **`getApiKey(): string`** (L139) — `Helper::getApiKey()` passthrough.
- **`getHeader(bool $content_type_json=true, bool $request_with_token=false)`** (L152) —
  Without token: `Basic <api_key>` + `accept: application/json` +
  `Ignorecache: true`. With token: `Bearer <getBearerToken()>` +
  `PSU-IP-Address` + merged `$additional_request_header`; returns the
  `WP_Error` if token acquisition fails. **Note:** `$request_with_token=false`
  is the default — callers must opt into Bearer explicitly
  (`makeRequest` defaults to `true`).
- **`getRequest($url)`** (L183) — Bearer GET (30 s timeout, HTTP/1.0);
  `WP_Error($body, response)` on any non-200; JSON-decoded body otherwise.
  Used only by `checkApi()` (getDetails-style reads go through `makeRequest` with `method=get`).
- **`makeRequest(array $data=[])`** (L221) — The workhorse (§7.2):
  defaults `{url, data, method=post, header=true,
  content_type_json=true, request_with_token=true}`; builds headers
  (or none), JSON-encodes the body unless form content-type, clamps
  method to `GET|POST|PUT|DELETE|PATCH`, 120 s timeout; maps
  `Error`/`code`/`error` envelopes to `WP_Error`, non-2xx to
  `WP_Error` (keeping `cf-ray` as `lemonway_debug_id` in error data
  and appending it to successful bodies).
- **`getBearerToken()`** (L297) — Transient hit → cached token;
  miss → `createBearerToken()`.
- **`createBearerToken()`** (L316) — `POST <auth_url>` form
  `grant_type=client_credentials` with Basic header; on
  `access_token`+`expires_in` stores the transient for `expires_in`
  seconds and returns the token; else `WP_Error`/`false`.
- **`checkApi()`** (L348) — `GET v2/accounts/<technical_account_id>`
  via `getRequest()`; health-check only (admin notice + vendor
  dashboard banner).
- **`apiErrorMessage($display=false)`** (L361) — Runs `checkApi()`:
  error → `{code, message}` (mapped via `errorMessage()`), or
  returns it / prints the dismissible admin notice
  (environment, code, message) when `$display`. `false` when healthy.
- **`documentTypes($key=null)`** (L418) — Map `0..21` → labels
  (ID card, proof of address, IBAN proof, passports, residence
  permit, other, company registration, driver licence, status,
  selfie, SDD mandate); single label for a known key, full map otherwise.
- **`paymentStatus($key=null)`** (L447) — `0` Success, `4` Pending,
  `6` Error PSP, `7` Cancelled, `16` Authorized.
- **`documentStatus($key=null)`** (L470) — `1` waiting manual verify,
  `2` accepted, `3` rejected, `4` unreadable, `5` expired, `6` wrong
  document type, `7` wrong holder name, `11` duplicated.
- **`ibanAccountType($key=null)`** (L488) — `0` Other, `1` IBAN, `2` BBAN/RIB.
- **`ibanStatus($key=null)`** (L501) — `1` None, `2` Internal, `3` Not
  used, `4` waiting verification, `5` Activated, `6` rejected by bank,
  `7` rejected no owner, `8` deactivated, `9` rejected by Lemonway.
- **`bankAccountStatus($key=null)`** (L520) — `1` N/A, `2` registered
  via API, `3` not used, `4` to be verified, `5` enabled, `6` rejected by bank.
- **`walletStatus($key=null)`** (L554) — `1` non-registered, `2` missing
  docs, `3` rejected docs, `5` under analysis, `6` active payment
  wallet, `7` migration, `8` expired docs, `10` blocked, `12` closed,
  `13` migration+missing docs, `14` one-time customer, `16` active technical.
- **`accountStatus($key=null)`** (L583) — `ACCEPTED|CREATED|DENIED|BLOCKED` labels.
- **`profileStatus($key=null)`** (L604) — Onboarding profile labels:
  `ACCEPTED`, `AWAITING_INFORMATION`, `CREATION_IN_PROGRESS`,
  `DENIED`, `IDENTITY_VERIFICATION_IN_PROGRESS|_ABANDONED|_ERROR`,
  `INFORMATION_COLLECTION_IN_PROGRESS`, `REJECTED`, `UNDER_ANALYSIS`
  (same list `resolveOnboardingState` consumes).
- **`errorMessage($key=null)`** (L624) — Fixed translation map for a
  handful of API strings (`Forbidden`, `Not Found`, version/method
  notice, `AMOUNT NOT ALLOWED`, bad URL format, amount > balance);
  unknown keys returned unchanged.

#### `Payment.php` — `…\Lemonway\Payment` (extends `Api`)

Thin wrappers; each builds `makeUrl()` + `makeRequest()` (all POST
with Bearer unless noted). Payloads are assembled by callers
(`Gateway\Lemonway`, `BackgroundProcess`, `Dokan\Refund`).

- **`paypal(array $data)`** (L25) — `POST v2/moneyins/paypal/init`.
- **`paypalResume($transaction_id)`** (L35) — `POST v2/moneyins/paypal/{id}/resume` (no body).
- **`webinit(array $data)`** (L44) — `POST v2/moneyins/card/webinit` (card + Apple Pay base step).
- **`applePayInit(array $data)`** (L54) — `webinit($data)` first; on
  error returns it; then `POST webkit direct-payment/xpay/apple/session`
  with `{webkitToken: webKitToken, displayName: Helper::getSiteTitle(),
  domainName: Helper::getSiteUrl()}`; returns
  `array_merge(webinit, session-request, session-response)` (⚠️ keys
  from the session request can overwrite webinit keys on collision).
- **`applePayResume(array $data)`** (L81) — `POST webkit direct-payment/xpay/apple/`.
- **`paybybankinit(array $data)`** (L90) — `POST v2/moneyins/paybybank/transfer/init`.
- **`p2p(array $data)`** (L100) — `POST v2/p2p` (settlement + refund reverse leg; callers pass debit/credit/amount/comment).
- **`rebill(array $data, string $card_id)`** (L110) — `POST v2/moneyins/card/{cardId}/rebill` (subscription renewal).

#### `Account.php` — `…\Lemonway\Account` (extends `Api`; `$type='accounts'`)

- **`retrieve(string $email)`** (L39) — `POST v2/accounts/retrieve`
  `{accounts:[{email}]}` (email sanitized); returns
  `$response['accounts'][0]`, `false` when no `id`, or `WP_Error`.
  Used only by the legacy `checkEmail`/`verification` flow.
- **`getDetails(string $wallet_id, $key=null)`** (L75) — `GET v2/accounts/{wallet}`;
  verifies the response `account.id` equals the requested wallet;
  returns the account array or one `$key` field (e.g. `balance`,
  `status`); `false`/`WP_Error` otherwise.
- **`verifiedEmail(string $email): bool`** (L107) — `retrieve()` email equality check (unused).
- **`generateSellerUniqueAccountId(string $seller_id, int $total_length=20): string`** (L121) —
  Seller prefix + hex from `random_bytes` padded/truncated to 20
  chars (used only by legacy `userAccount()`).
- **`userAccount(array $data, $merchant_id=null)`** (L142) — **Dead/legacy**:
  `POST v2/accounts/legal` (or `PUT …/legal/{id}`) with the old
  flat payload (`payerOrBeneficiary=2`, generated `accountId` on
  create). ⚠️ `phoneNumber`/`mobileNumber` are placed on `$args`
  instead of inside `data` (§13.3).
- **`createLegalAccount(array $data, $account_id=null)`** (L208) — New
  onboarding entry point (§6.1): builds the `legal-entity` payload
  (company type hard-coded `COMPANY`, registration fallbacks,
  representative, `profile=MERCHANT`, Dokan redirect URL with
  `?lemonway-refresh=1`, dates/countries normalized). No existing
  account → `POST onboarding legal-entity`. Existing account →
  reads `getOverview(force)`, picks profile via `findProfile()`:
  resumable statuses → `onboarding(null, payload+accountId)`;
  otherwise resumes `onboardingId` when present; error-with-session
  → resume again; invalidates caches; returns the onboarding
  response (contains `url`/`id`) or `WP_Error`.
- **`onboarding($onboarding_id=null, $data=[])`** (L328) — With ID:
  `GET onboarding onboardings/{id}/resume`. Without: `POST onboarding
  onboardings/company` with `$data`.
- **`resumeOnboarding($account_id, $settings=[])`** (L362) — §6.1
  "Continue" logic: fresh overview → resume existing `onboardingId`
  if it yields a `url`; else if profile status is resumable, start a
  new session via `createLegalAccount($settings, $account_id)`; else
  `WP_Error('onboarding_unavailable')`. Missing account →
  `WP_Error('account_id_missing')`; overview failure →
  `account_unavailable` (raw API error never leaked).
- **`getLegalAccount($account_id)`** (L433) — `GET onboarding accounts/{id}` (full, untrimmed overview).
- **`getOverview($account_id, $force=false)`** (L456) — Cached,
  **trimmed** overview: transient `lemonway_overview_md5(<id>|<mode>)`
  for 2 min (KYC/personal fields stripped by `prepareOverview()`);
  `$force` deletes + refetches. Validates ID/array shape → `WP_Error` codes.
- **`invalidateOverview($account_id)`** (L497) — Deletes the overview
  transient and both historical onboarding-status transient key shapes.
- **`findProfile($overview, $wallet_id=null)`** (L517) — Profile
  resolution order: wallet match (`wallets[].id|internalId`) →
  first `MERCHANT` profile → first `ACCEPTED` profile → first profile.
  (Replaces the old `profiles[0]` assumption.)
- **`prepareOverview($overview)`** (L564, private) — Reduces an API
  overview to `{id,status,onboardingId,updatedAt,profiles:[{id,type,
  status{type,subStatus},wallets:[{id,internalId,type}]}]}` (sanitized).
- **`formatDateForApi($value, $fallback='')`** (L606, private) — `strtotime` → `Y-m-d`, fallback on failure.
- **`normalizeCountryCode($value)`** (L619, private) — Upper-case alpha-2; `UK→GB`.
- **`getAccountStatus($account_id, $type=null)`** (L625) — Legal-account
  status string from the (cached) overview, label when `$type==='text'`;
  `false` for empty ID, `WP_Error` on API/structure failure.
- **`getProfileStatus($account_id, $type=null, $wallet_id=null)`** (L652) — Profile status via `findProfile()`; same text/error contract.
- **`getWalletStatus($wallet_id, $type=null)`** (L681) — Wallet status via `getDetails()`; same contract.
- **`hasPaymentAccept($account_id, $wallet_id)`** (L720) — **Settlement gate**:
  fresh `getOnboardingStatus(..., true)`; `['status'=>bool,'message'=>…]`,
  true iff state is `approved`. Missing IDs → false with message.
- **`getOnboardingStatus($account_id, $wallet_id=null, $force=false)`** (L756) —
  Single source of truth for vendor state (§6.1): 5-min transient
  (`lemonway_onboarding_md5(<acct>|<wallet>|<mode>)`) unless forced;
  empty account → `not_started`; API error → `error` state (never
  cached/leaked); else account + profile statuses, wallet fallback
  from profile, wallet status via `getDetails()`, then
  `resolveOnboardingState()` + raw statuses/IDs appended; cached 5 min.
- **`getOnboardingState(...)`** (L831) — Alias of `getOnboardingStatus()` (kept for older callers).
- **`resolveOnboardingState($account_status, $profile_status, $wallet_status)`** (L852, private) —
  Ordered rules → normalized state (§6.1): blocked (`BLOCKED` or
  wallet `10|12`) → rejected (`DENIED`, profile `DENIED|REJECTED`) →
  error (`IDENTITY_VERIFICATION_ERROR`) → approved
  (`ACCEPTED`+`ACCEPTED`+wallet `6`) → action_required (awaiting info
  or wallet `2,3,8,13`) → else `under_review`.
- **`onboardingState($state)`** (L898, private) — Display definition
  per normalized state (`tone`, `icon` dashicon, `label`,
  `description`, `action_required`, `can_accept_payments`;
  `can_continue_onboarding` true for `under_review|action_required|rejected`),
  with empty raw-status fields pre-filled for later enrichment.
- **`uploadDocument($wallet_id, $upload_id, $upload_type)`** (L994) —
  Reads the attachment file via `WP_Filesystem`, base64-encodes it,
  `POST v2/accounts/{wallet}/documents/upload {type, buffer, name}`;
  `WP_Error('lemonway_document_error')` when the file is missing/unreadable.
- **`retrieveUploadDocument(string $account_id)`** (L1041) — `GET v2/accounts/{id}/documents` (dashboard document lists).
- **`kycstatus(string $account_id)`** (L1051) — `GET v2/accounts/kycstatus` (note: ignores `$account_id`); **unused**.

#### `Iban.php` — `…\Lemonway\Iban` (extends `Api`; `$type='moneyouts'`)

- **`retrieve($account_id)`** (L39) — `GET v2/moneyouts/{wallet}/iban`;
  returns `ibans[]`; `WP_Error('lemonway_iban_retrieve_error')` when
  the list/first `id` is empty (callers treat this code specially, §6.6).
- **`unregister($iban_id, $account_id)`** (L64) — `PUT v2/moneyouts/iban/{id}/unregister {wallet}`.
- **`iban(array $data, string $account_id)`** (L78) — `POST v2/moneyouts/iban/`
  `{accountId, holder, bic, iban, domiciliation1}` from the vendor
  form field names (+optional sanitized `comment`).
- **`bank(array $data, string $account_id)`** (L100) — **Dead**:
  `POST v2/moneyouts/iban/extended/`; first `$args` block is
  hard-coded sample data immediately overwritten by the real-data
  block (§6.4). Never called.
- **`isLinkedIban($merchant_id=null)`** (L158) — `retrieve()` wrapper:
  true iff first IBAN has an `id`; false on empty input/`WP_Error`.
- **`withdraw(array $data, string $account_id)`** (L176) — `POST v2/moneyouts`
  with the caller-built payout payload (§6.6). (`$account_id` is
  accepted for symmetry but the payload carries the wallet ID.)

#### `Transaction.php` — `…\Lemonway\Transaction` (extends `Api`; `$type='moneyins'`)

- **`retrieve($transaction_id)`** (L32) — `GET v2/moneyins?transactionId={id}`
  (verification reads `transactions.value[0]{status,creditAmount,id,PSP}`).
- **`retrieveAll()`** (L42) — `GET v2/moneyins` (unpaginated). Unused.
- **`retrieveAllby($transaction_id)`** (L52) — Same GET with the ID
  ignored in the URL (dead stub; identical to `retrieveAll` with an
  empty body). Unused.

#### `Refund.php` — `…\Lemonway\Refund` (extends `Api`)

- **`refund($transaction_id, $data)`** (L27) — `PUT v2/refund/{id}`
  `{amountToRefund, comment}` (Dokan refund path, §6.7).
- **`refundTransaction($transaction_id)`** (L46) — `PUT v2/refundcreate/{id}`
  (non-PSP refund creation). Unused.

### 15.4 Dokan classes (`src/Integrations/Dokan/`)

#### `Dokan.php` — `Lemonway\Integrations\Dokan\Dokan` (base; others extend it)

Public state: `$vendor_id` (current Dokan user at construction),
`$lemonway_account_id`, `$lemonway_wallet_id` (both mode-aware via
`Helper`), plus client instances `$lemonway_api`, `$account`,
`$iban`, `$lemonway_refund`, `$lemonway_payment`, `$setting_dokan`.

- **`__construct()`** (L162) — If `WeDevs_Dokan` class is missing,
  returns immediately (leaving properties unset — subclass code must
  not be relied on without Dokan). Otherwise builds all clients,
  resolves current vendor + IDs, and if an account ID exists without
  a wallet ID fires `lemonway_account_status_checking` (wallet sync).
- **`init()`** (L124) — Withdraw-method + dashboard-nav hooks (§6 intro).
- **`dokanNav($urls)`** (L194) — Filter `dokan_get_dashboard_nav`:
  unsets the default payment submenu for non-enabled sellers.
- **`includeMethodInWithdrawMethodSection($methods)`** (L204) — Appends slug `lemonway`.
- **`customMethodInActiveWithdrawMethod($active, $vendor_id)`** (L210) —
  Adds `lemonway` to active methods iff the vendor's
  `dokan_profile_settings…['connected']` is non-empty.
- **`registerLemonwayWithdrawMethod($methods)`** (L230) — Registers
  `{title, callback: dokanWithdrawMethodCustom, apply_charge: true}`
  under slug `lemonway`.
- **`getIcon($method_icon, $method_key)`** (L250) — Plugin icon URL for this method.
- **`paymentHeading($heading, $slug)`** (L268) — "Lemonway Setting" title for slug/`-edit`.
- **`requiredFields($required_fields, $payment_method_id)`** (L286) —
  For `lemonway`, Dokan requires exactly `[<current mode>]`.
- **`additionalInfo($method_info, $method_key)`** (L304) — "- Connect : <label>"
  line using the normalized onboarding label (fallback Connected/Not Connected via `isSellerConnected()`); note: performs a status API read (cached).
- **`getOnboardingStatus($vendor_id=null, $force=false)`** (L334) — Delegates to `Account::getOnboardingStatus()` with the vendor's stored IDs (defaults to current vendor).
- **`lemonwayConnectionInfo($vendor_id=null)`** (L345) — HTML block:
  onboarding label + account/profile/wallet status labels
  (`Api::accountStatus/profileStatus/walletStatus`, unknown → raw
  value, empty → N/A) + account/wallet/onboarding IDs (stored meta
  fallback). Missing vendor → notice div. Used by vendor dashboard and Dokan-Admin block.
- **`isSellerConnected($vendor_id=null)`** (L465) — Reads the stored
  `connected` flag from `dokan_profile_settings…[<mode>]` (no API call).
- **`dokanWithdrawMethodCustom($store_settings)`** (L486) — Withdraw-method settings callback: renders the `payment` template for enabled sellers, else `dokan_seller_not_enabled_notice()`.
- **`dokanSettingsKey()`** (L498) — Always `'dokan_profile_settings'`.
- **`getDokanSettings($vendor_id=null)`** (L502) — That user meta as array (`[]` fallback).
- **`getLemonwaySettings($vendor_id=null)`** (L513) — Sub-array `payment.lemonway.<mode>` or `[]`.
- **`lemonwayProfileKey()`** (L522) — `'lemonway_profile_settings_' . mode` (no writer in current code).
- **`getLemonwayProfileSetting($vendor_id=null)`** (L526) — Reads that key (array-guarded).
- **`lemonwayDocumentKey()`** (L537) — `'lemonway_profile_document_settings_' . mode`.
- **`getLemonwayDocumentSetting($vendor_id=null)`** (L541) — Reads document-settings meta.
- **`lemonwayIbanKey()`** (L552) — `'lemonway_profile_iban_settings_' . mode`.
- **`getLemonwayIbanSetting($vendor_id=null)`** (L556) — Reads IBAN-settings meta.
- **`getDocumentsHtml($vendor_id=null, $type=null)`** (L567) — Live API
  document list (`Account::retrieveUploadDocument(wallet)`) rendered
  as label/status/comment items, local attachment linked via
  `Helper::getUploadDocumentPostId()` when resolvable; optional type filter.
- **`lemonwayBalance($vendor_id=null)`** (L610) — `Account::getDetails(wallet,'balance')`
  rendered via `wc_price(balance/100)`; error div on `WP_Error`.
- **`lemonway_admin_form_html($vendor_id=null)`** (L634) — Admin form
  table with wallet/account ID inputs (names `lemonway_wallet_id` /
  `lemonway_account_id`); older document/info rendering commented out.
- **`display_lemonway_data($vendor_id=null)`** (L685) — Echoes `lemonwayConnectionInfo()` (kses'd).

#### `SettingDokan.php` — `Lemonway\Integrations\Dokan\SettingDokan`

Field schema + renderer glue. Constructor (L57) builds `Countries`
and `Api`. `init()` (L67) is empty.

- **`fieldsWithoutStep()`** (L75) — `array_merge(...fields())` — flattened all-steps field list (unused by current rendering).
- **`fields()`** (L84) — The complete vendor form schema, keyed by step:
  - `step1`: `email`, `birthDateVerify` (legacy wizard, §6.1).
  - `information`: email, firstname, lastname, company_name,
    nationality (select), company_registrationNumber/Date/Country,
    birth_date, birth_country, `agree_term_condition` (site terms,
    page ID **2243** hard-coded), `agree_term_condition_lemonway`
    (Lemonway DE terms URL) — all required with `error_message`s.
  - `upload`: `upload_document_type` (select = `Api::documentTypes()`)
    + `upload_document` file (`.jpg,.jpeg,.png,.pdf`).
  - `iban`: holder name, BIC, IBAN number, bank address line 1.
  - `iban_upload_document`: hidden type `2` + proof-of-IBAN file.
  - `bank`: extended bank fields (account type/holder/number/
    countries/BIC/bank/branch…) — feeds dead `Iban::bank()`.
  Input names are uniformly `settings[lemonway][<key>]`.
- **`formStep($args, $step='step1', $html_type='div')`** (L451) — Renders
  one step: `replaceDefaultValue()` (stored args override defaults) →
  `modifyKeys()` → `new Fields(fields, layout)->render()`.
- **`replaceDefaultValue($fields, $args)`** (L468) — Per-field default = `$args[key]` ?? existing default.
- **`modifyKeys($fields)`** (L485) — Maps a legacy `setting[payment][` prefix to `setting[` (effectively a no-op for current keys).

#### `VendorProfile.php` — `…\Dokan\VendorProfile` (extends `Dokan`)

AJAX `lemonway_dokan_settings` (logged-in; no `nopriv`) and
`lemonway_deactivate_link_bank_account`. `profile()` (L26) is the
dispatcher: verifies `dokan_payment_settings_nonce`, requires
`form_step`, requires an enabled seller (`dokan_is_seller_enabled`),
deep-sanitizes `settings.lemonway`, attaches sanitized `$_FILES`,
switches on step → methods below; unknown steps (incl. legacy
`step1/2/3`, `verification`) fall to a generic success array
(`verification`/`checkEmail` methods exist but are **not** dispatched
from the current switch). `WP_Error` results → JSON error (array
messages unwrapped to `message[0]`).

- **`init()`** (L21) — Registers both AJAX actions (logged-in only).
- **`profile()`** (L26) — see above. Steps: `disconnect`,
  `resume_onboarding`, `information`, `upload_document`, `bank_link`,
  `iban_upload_document`.
- **`disconnect()`** (L105) — `connected=false` in Dokan settings +
  deletes current-mode wallet meta; returns redirect payload to the
  Lemonway settings page (§6.1; nothing closed at Lemonway).
- **`resumeOnboarding()`** (L135) — Stored account ID required;
  `Account::resumeOnboarding(account, getLemonwaySettings())`; errors
  logged (`resume-onboarding` source) and masked with a generic
  vendor message; success → `{form_step:onboarding, redirect_url}`.
- **`checkEmail($data)`** (L190) — **Legacy/unreachable**: validates
  email, `Account::retrieve()`; existing account → `verification`
  step (ask DOB), else `step2`. Not in the current switch.
- **`verification($data)`** (L221) — **Legacy/unreachable**: validates
  `step1` fields, compares DOB (`d/m/Y`) with the retrieved account,
  stores wallet ID + imports settings via
  `insertDokanSettingsInfoFromApi()`.
- **`insertDokanSettingsInfoFromApi($data, $vendor_id=null)`** (L263) —
  Legacy import: maps an `Account::retrieve()` record (email, names,
  phones, birth, address — note API's `adresse` spelling — company,
  agreements) into `dokan_profile_settings…[<mode>]` with
  `connected=false`, stores account + wallet IDs. Only called by dead `verification()`.
- **`information($data)`** (L332) — Current onboarding submit (§6.1):
  validates email + every `information` field (required + sanitized),
  `validateKycData()`, `Account::createLegalAccount(data, stored_account_id)`;
  persists returned account ID immediately (Dokan settings + user meta,
  `connected=false`) and, if the response has no `url` yet, calls
  `createLegalAccount` again scoped to the new ID to obtain the hosted
  session; `url` present → onboarding redirect payload; otherwise
  derives `connected` from a fresh normalized status and returns
  `verified|status` payload. API errors → JSON error messages.
- **`validateKycData($data)`** (L480, private) — §6.1 rules
  (registration number non-empty; registration date valid & not
  future; DOB valid, year ≥ 1920, age ≥ 18; countries normalized).
- **`normalizeCountryCode($value)`** (L512, private) — Upper-case, `UK→GB` (duplicate of Account's private helper).
- **`uploadDocument($data)`** (L518) — Validates the `upload` field
  set; file fields go through `validateAndUploadFile()`; merges into
  `lemonway_profile_document_settings_<mode>`; needs a wallet ID.
- **`validateAndUploadFile($file, $value, $document_type, $wallet_id)`** (L582, private) —
  Extension allow-list, size window (10 KB–4 MB), `wp_check_filetype_and_ext`
  MIME verification, `handleDocumentUploadOnlyOne()`, then
  `Account::uploadDocument()`; API failure deletes the attachment
  (duplicate → friendly message); success stores attachment post meta
  `lemonway[_test]_upload_document_id` = Lemonway document ID.
- **`handleDocumentUploadOnlyOne($file)`** (L662) — `wp_handle_upload`
  inside a temporary `upload_dir` filter (`customUploadFolder()`) and
  filename-randomization prefilter; creates the attachment post +
  metadata; `WP_Error` on upload failure.
- **`randomizeUploadFilename($file)`** (L706) — Upload prefilter:
  renames to `lw-<24-char password>.<ext>`.
- **`protectUploadDirectory($directory)`** (L722, private) — Creates
  dir if needed; writes deny-all `.htaccess` (Apache 2.2/2.4 forms)
  + `index.php` silence file if absent.
- **`deleteAttachment($attachment_id)`** (L750, private) — Capability-
  checked (`delete_post`) force-delete of attachment + file; used to
  roll back failed KYC uploads.
- **`bankLink($data)`** (L789) — Validates `iban` fields, calls
  `Iban::iban(data, wallet)`; stores `ibanId`/`status` into
  `lemonway_profile_iban_settings_<mode>`; returns bank_link redirect payload.
- **`ibanUploadDocument($data)`** (L836) — Validates
  `iban_upload_document` fields; file via `validateAndUploadFile(..., 2, wallet)`;
  merges into document settings; returns bank-link redirect payload.
- **`DeactivateLinkBankAccount()`** (L898) — AJAX: nonce
  `lemonway-ajax-nonce`, requires `iban_id` + vendor + wallet;
  `Iban::unregister()`; success iff response has `id`. (UI button commented out, §6.4.)
- **`customUploadFolder($uploads)`** (L930) — `upload_dir` filter:
  routes to `<basedir>/lemonway/<Y>/<m>`, creates it, verifies
  writability, calls `protectUploadDirectory()`, rewrites path/url/subdir.

#### `Withdraw.php` — `…\Dokan\Withdraw` (extends `Dokan`)

- **`init()`** (L39) — Filters/actions: `dokan_get_seller_balance`
  (`sellerBalance`, `PHP_INT_MAX`), `dokan_withdraw_manual_request_enable`
  (`validateWithdrawRequest`), `dokan_withdraw_content_after_balance_button`
  (`renderWithdrawMessage`), `dokan_withdraw_content_after_balance`
  (`displayLmonwayBalance`), `dokan_after_withdraw_request`
  (`processWithdraw`, `PHP_INT_MAX`, 4 args). (Balance-format and
  `processWithdraw_approve` filters are commented out.)
- **`displayLmonwayBalance()`** (L52) — Echoes `lemonwayBalance()` HTML.
- **`sellerBalance($earning)`** (L56) — Floors the Dokan balance to
  `wc_get_price_decimals()` precision (display only; no money moves here).
- **`getIbanStatus()`** (L60, protected) — Per-instance cached
  `Iban::retrieve(current vendor wallet)` (raw array or `WP_Error`).
- **`validateWithdrawRequest($enabled)`** (L74) — Manual-withdraw UI
  gate: true only if any IBAN has `(int)status === 5`; false on API error.
- **`renderWithdrawMessage()`** (L91) — Withdraw-screen messaging:
  no-IBAN error code → link-bank prompt; other errors → message;
  non-activated IBAN → "not verified yet" + `Api::ibanStatus()` label
  (⚠️ `$item` may be undefined if the loop never ran).
- **`displayLinkBankMessage()`** (L127) — Prompt + button to the Bank Link tab.
- **`processWithdraw($user_id, $amount, $method, $withdraw_id)`** (L139) —
  Dokan after-request hook (§6.6): loads the Dokan withdraw record,
  runs `processWithdrawApprove(..., charge, 'Auto withdraw')`; on
  non-true result cancels the record and JSON-errors; on success
  re-saves user/amount/method, sets `approved`, saves, JSON-success.
  (References an undefined `$request['note']` — harmless dead branch, §13.3.)
- **`processWithdrawApprove($seller_id, $withdraw_id, $withdraw_amount, $withdraw_charge, $withdraw_note)`** (L180) —
  §6.6 money-out: requires wallet ID and first IBAN `status === 5`
  (strict int); `Iban::withdraw()` payload `{accountId, ibanId,
  totalAmount: cents, commissionAmount: cents(charge),
  autoCommission:false, comment, reference:"withdraw id: …"}`;
  requires `transaction.id` + `transaction.status === 3` (strict);
  appends response/ID to user meta
  `lemonway_payment_withdraw_details` / `…_withdraw_ids`; `WP_Error`
  (`lemonway_dokan_rest_withdraw_error`) paths logged via `log()`.
- **`processWithdraw_approve($result, $args)`** (L363) — **Dead** duplicate
  of the above for the (commented-out) `dokan_withdraw_is_valid_request`
  filter; near-identical checks/payload/meta writes, different
  response-shape assumptions. Do not hook both.
- **`log($log_message, $category='Withdraw', $level='debug')`** (L526) — `Helper::log(..., 'withdraw')`.

#### `Refund.php` (Dokan) — `…\Dokan\Refund` (extends `Dokan`)

- **`init()`** (L30) — `dokan_excluded_gateways_from_auto_process_api_refund`
  filter; `dokan_refund_request_created` action → `processRefund`;
  `dokan_refund_approve_vendor_refund_amount` filter (100, 3 args) →
  `vendor_refund_amount`; `dokan_pro_refund_ajax_refund_request_message`
  filter (closure returning "Refund has been successful.").
- **`exclude_from_auto_process_api_refund($gateways)`** (L52) — Adds
  `lemonway-gateway => title` so Dokan's generic auto-refund skips this gateway.
- **`vendor_refund_amount($vendor_refund, $args, $refund)`** (L58) —
  Reverse P2P vendor→technical for the vendor refund amount (§6.7):
  comment capped at 140 chars; requires `transaction.status === 3`;
  on success sets `lemonway_refund_p2p_status_<id>=completed` +
  settlement-history meta; **returns `$vendor_refund` unchanged in
  all paths** (failure only logs — it never blocks the refund).
- **`processRefund($refund)`** (L166) — §6.7 main flow: DokanPro type
  guard, `isReady()` + gateway check, approvable check, parent-order
  transaction ID + vendor wallet checks (cancel + `DokanException`
  on missing), manual-refund pass-through, balance check (⚠️ cents
  vs major units, §13.3), `Lemonway\Refund::refund()` with
  `{amountToRefund: cents, comment ≤140}` requiring
  `transaction.status === 0`, order note + refund meta/history +
  refund-ID list, then `$refund->approve([...ids/accounts/commission...])`.
- **`add_vendor_withdraw_entry($refund, $args, $vendor_refund)`** (L432) —
  **Dead**: direct `$wpdb->dokan_vendor_balance` insert for a
  completed `dokan_refund` ledger row. Never called (and the only
  direct table write in the plugin).
- **`log($log_message, $category='Refund', $level='debug')`** (L475) — `Helper::log(..., 'refund')`.

#### `GermanyCommission.php` — `…\Dokan\GermanyCommission`

- **`init()`** (L42) — Stores `Plugin::init()`; registers **only**
  `dokan_get_template_part` → `overrideDokanAdminCommissionTemplates`.
  The commission filter registration is commented out.
- **`addExtraCommissionGorGermany($setting, $order)`** (L58) — **Dead**
  (unhooked): if the seller's shop country is `DE`, multiplies
  commission `percentage` and `flat` by 1.19; records
  `_santerris_germany_vendor_commission_data` + `…_applied=true` on
  the order item (idempotency flag checked first). Contains large
  commented-out historical branches (pre-2025-05-21 handling).
- **`overrideDokanAdminCommissionTemplates($template, $slug)`** (L168) —
  For slug `orders/commission-meta-box-html`, returns the plugin's
  `templates/dokan/templates/orders/commission-meta-box-html.php`
  when it exists (custom template displays the Germany-commission meta).

#### `ReturnWarranty.php` — `…\Dokan\ReturnWarranty` (extends `Dokan`)

- **`init()`** (L24) — Filters `dokan_rma_warranty_type`,
  `dokan_rma_warranty_length`; removes Dokan RMA's
  `show_product_warranty` (`woocommerce_before_add_to_cart_button`)
  and `load_rma_content` (`dokan_product_edit_after_inventory_variants`)
  via `removeClassAction()`; replaces `request_button` handlers on
  `woocommerce_my_account_my_orders_actions` /
  `dokan_my_account_my_sub_orders_actions` with `requestButton()`;
  template override filter for `rma/request-warranty`.
- **`set_rma_on_new_vendor($user_id)`** (L44) / **`set_rma_on_vendor_login($user_login, $user)`** (L50) —
  **Dead** (never hooked): seed `_dokan_rma_settings` for sellers lacking it.
- **`needs_rma_settings($user_id)`** (L56, private) — Seller role + empty `_dokan_rma_settings` check (dead-code helper).
- **`get_default_rma_settings()`** (L65, private) — Default RMA array (empty label, `included_warranty`, reason IDs from Dokan option, `lifetime`) (dead-code helper).
- **`overrideDokanRmaRequestWarrantyTemplates($template, $slug)`** (L87) —
  For `rma/request-warranty`, returns the plugin's custom template when present.
- **`removeClassAction($hook, $class_name, $method_name, $priority=10)`** (L103) —
  Walks `$wp_filter[$hook]` callbacks at the priority and
  `remove_action()`s any `[object-of-class, method]` match (needed
  because Dokan registers instance callbacks).
- **`warrantyTypes($type)`** (L121) — Removes `addon_warranty`; relabels `no_warranty`→"No Refund", `included_warranty`→"Refund".
- **`warrantyLength($length)`** (L131) — Unsets `limited`.
- **`requestButton($actions, $order)`** (L138) — Adds "Request Refund"
  My-Account action only when `'wc-'.$order->get_status()` equals the
  Dokan `rma_order_status` option (default `wc-completed`).

#### `Admin/UserProfile.php` — `…\Dokan\Admin\UserProfile` (extends `Dokan`)

- **`init()`** (L26) — `show_user_profile`/`edit_user_profile` →
  `addMetaFields` (30); `personal_options_update`/`edit_user_profile_update` → `saveMetaFields`.
- **`addMetaFields($user)`** (L39) — Requires `manage_woocommerce`
  and a `dokandar` user; renders `lemonway_admin_form_html($user->ID)`.
- **`saveMetaFields($user_id)`** (L51) — Capability-checked; saves
  posted wallet/account IDs via `Helper::update*`, and any posted
  `settings.lemonway` KYC subset merged into `dokan_profile_settings…[<mode>]`.

#### `Admin/VendorProfile.php` — `…\Dokan\Admin\VendorProfile` (extends `Dokan`)

Dokan-Admin vendor page integration (§6.2). `init()` (L22) hooks
`init` → `register_vendor_block`, `rest_api_init` →
`register_vendor_block_rest`, `dokan-admin-vendor-tabs` →
`add_vendor_tab`, AJAX `lemonway_dokan_admin_lemonway_details` → `save_vendor_form`.

- **`register_vendor_block()`** (L32) — Registers block type
  `lemonway-dokan-admin-lemonway-details/vendor-settings` with
  `render_vendor_block` callback.
- **`render_vendor_block($attributes)`** (L44) — Server render:
  `display_lemonway_data(vendorId)` + nonce'd form
  (`lemonway_dokan_admin_lemonway_details_nonce`) with
  `lemonway_admin_form_html()` and an "Update Lemonway" submit.
- **`register_vendor_block_rest()`** (L76) — REST
  `GET lemonway-dokan-admin-lemonway-details/v1/vendor-block`,
  permission `manage_woocommerce`.
- **`get_vendor_block_rest(\WP_REST_Request $request)`** (L90) — Ensures
  the block is registered, renders
  `<!-- wp:lemonway-dokan-admin-lemonway-details/vendor-settings {"vendorId":N} -->`
  via `do_blocks()`, returns `{html}`.
- **`add_vendor_tab($tabs)`** (L113) — Appends `{name:vendor_settings,
  title:"Vendor Settings", component:"VendorSettingsTab", position:30}`
  (JS component name — see `backend.js`, which itself registers a
  differently-named tab, §15.9 note).
- **`save_vendor_form()`** (L127) — AJAX: `check_ajax_referer` +
  `manage_woocommerce` + valid `vendor_id`; saves wallet/account IDs
  and the KYC subset exactly like `Admin\UserProfile::saveMetaFields()`;
  JSON success message.

#### `Form/Fields.php` — `Lemonway\Integrations\Form\Fields`

HTML form renderer used by `SettingDokan::formStep()`. Constructor
(L53) validates layout (`div|tr`, default `div`) and pre-renders via
`generateFields()` when fields are given. `init()` (L45) is empty.
Output is escaped per-field (`esc_attr` names/values, `esc_html`
labels, `wp_kses_post` descriptions).

- **`generateFields(array $fields): void`** (L68) — Builds one HTML
  fragment per field (`generateFieldHtml`) into `$this->html`.
- **`render(): void`** (L78) — Echoes the concatenated fragments (marked `phpcs:ignore` unescaped output — fragments are internally escaped).
- **`generateFieldHtml(string $key, string $name, array $field): string`** (L90, private) —
  Switch on `type` → the `input*` builders, wrapped by `formGroup()`
  (hidden fields bypass the group wrapper; unknown types → `''`).
- **`formGroup(string $type, string $name, array $field, string $input_html): string`** (L124, private) —
  `div` layout: `.form-group` with label + input + `<small>` description;
  `tr` layout: table-row variant. Adds `.field-required` class when required.
- **`inputText`** (L173), **`inputEmail`** (L189), **`inputDate`** (L205),
  **`inputTextarea`** (L221), **`inputCheckbox`** (L237), **`inputRadio`** (L253),
  **`inputSelect`** (L275), **`inputFile`** (L303), **`inputHidden`** (L327) — all private;
  one-control builders honoring `default`, `placeholder`, `required`
  (+`checked`/`selected` matching, `accept` for files, value `1` for
  checkboxes). Date inputs are plain text inputs (`id=form-date-*`)
  enhanced client-side by jQuery UI datepicker (§15.9).

#### `Form/Countries.php` — `Lemonway\Integrations\Form\Countries`

Static data class: `$this->countries` is a ~250-entry literal array
of `{name, alpha2, alpha3, numeric, currency[]}` (lines ~25–2301).
`init()` (L2308) is empty.

- **`count(): int`** (L2316) — Number of country rows.
- **`all(): array`** (L2325) — The raw rows.
- **`exactName(string $name)`** (L2335) — Case-insensitive exact name
  match → full row, or `false`.
- **`getCountryByAlpha(string $name)`** (L2354) — 2 chars → `alpha2`,
  else `alpha3`; returns the country **name** or `false` (docblock says "country by exact name" — copy error).
- **`listCountries($alpha=2): array`** (L2376) — `[alpha2|alpha3 => name]`
  map for form `<select>`s (default alpha-2, as used by every country field in `SettingDokan::fields()`).

### 15.8 Template files (`templates/`) — detailed

Templates contain no named functions; the "methods" below are their
rendering logic blocks, inputs ($args) and outputs. All are loaded via
`Templates::get()` (§15.1) unless Dokan loads them itself.

#### `templates/payment-form.php` (207 lines) — WooCommerce checkout form

Rendered by `Gateway\Lemonway::payment_fields()`. Logic:

- Re-reads enabled tenders from `Helper::getSettings('payments')`
  (the `$available_payment_types` argument passed by the gateway —
  `Helper::getAvailablePyamentTypes()` brand map — is **ignored**).
- Subscription detection: cart contains a subscription
  (`WC_Subscriptions_Cart::cart_contains_subscription()`), or
  checkout-pay page with `change_payment_method` → `wcs_get_subscription()`,
  or the pay-page order contains a subscription
  (`wcs_order_contains_subscription()`). If subscription: tender list
  is reduced to `['card']` (if enabled) + an info notice is shown.
- For each tender, in settings order, renders a radio
  `name=lemonway_payment_type` (first pre-checked):
  - `card`: label "Credit Card", Visa/Mastercard/Amex icons (Amex
    crossed out), and the four Hosted Fields containers
    `#lemonway-card-holder-name`, `#lemonway-card-number`,
    `#lemonway-card-expiration-date`, `#lemonway-card-cvv`.
  - `paypal`: label + PayPal icon only (button rendered by JS into
    `#lemonway-paypal-button-container`, §15.9).
  - `paybybank`: label + Tink icon only.
  - `applepay`: label + Apple Pay icon (Amex crossed out).
  - Any other value renders nothing (the `switch` has no default) —
    this is why `wire-transfer` can never appear here.

#### `templates/dokan/vendor-dashboard/settings/payment/payment.php` (50 lines)

Vendor-dashboard Lemonway settings shell (the Dokan withdraw-method
callback template, `$args` = the `Dokan` instance):
reads sanitized `$_GET['lemonway-page']` (default `connect`), shows
tabs **Information** / **Link Bank** (Upload Document tab commented
out), then — unless `Api->apiErrorMessage()` reports an API problem
(in which case only that message shows) — delegates to
`lemonway()->templates()->get('dokan/vendor-dashboard/settings/payment/lemonway', $lw_page, $lw_dokan)`,
i.e. `lemonway-connect.php` or `lemonway-bank-link.php`. Finally
prints `$lw_dokan->getDocumentsHtml($vendor_id)` (live document list).

#### `…/payment/lemonway-connect.php` (160 lines) — Information / onboarding tab

- Computes the normalized onboarding status
  (`$lw_dokan->getOnboardingStatus($vendor_id, $force)` where
  `$force` = presence of `?lemonway-refresh` GET param, §6.1) and
  renders the status banner (tone class, dashicon, label,
  description, "Refresh status" link to `?lemonway-refresh=1`).
- If state ≠ `not_started`: connection-info block
  (`lemonwayConnectionInfo()`: statuses + IDs).
- If `not_started`: the `information` form (`SettingDokan::formStep`)
  + Connect button (`data-action=information`), Cancel, and
  Disconnect (only when an account ID exists).
- Else if `can_continue_onboarding`: state-specific hint text +
  Resume button (`data-action=resume_onboarding`), Cancel, Disconnect.
- Else (approved/blocked/error): Cancel + Disconnect only.

#### `…/payment/lemonway-bank-link.php` (92 lines) — Bank Link tab

- `$lw_linked_bank = $lw_dokan->iban->isLinkedIban($wallet_id)` (live API call).
- Linked → renders `linked-banks` sub-template. Not linked → the
  `iban` form (`formStep(..., 'iban')`, button `data-action=bank_link`).
- Independently: if a type-2 (IBAN proof) document is **not** found
  among `Account::retrieveUploadDocument()` results **and** a bank is
  linked → shows the `iban_upload_document` form
  (`data-action=iban_upload_document`).

#### `…/payment/linked-banks.php` (76 lines)

Lists every IBAN from `Iban::retrieve($wallet_id)`: link ID, status
label (`ibanStatus()`), IBAN number, holder, account type
(`ibanAccountType()`). ⚠️ It echoes the full IBAN to the vendor who
owns it (intended display; still, never expose this template to
other users). The Deactivate button per row is commented out; the
confirmation modal markup (`#lemonway-modal`) is always printed.

#### `…/payment/lemonway-upload-document.php` (40 lines)

Standalone document-upload form (`formStep(..., 'upload')`, button
`data-action=upload_document`) + document list. ⚠️ Expects
`$args['lw_dokan']` (array-style) whereas `payment.php` passes the
`Dokan` object directly — and its tab is commented out in
`payment.php`, so this template is currently unreachable via the UI.
The AJAX step it targets (`upload_document`) still works (§6.3).

#### `templates/dokan/templates/orders/commission-meta-box-html.php` (452 lines)

Dokan-Admin order commission meta box **override** (registered by
`GermanyCommission`, §6.8). Mostly a copy of Dokan's own template
(item table with thumbnail/name/SKU/variation, per-item commission
type/rate source, fee-recipient-aware summary: net total, vendor
earning, subsidy, shipping/product-tax/shipping-tax fees, gateway
fee, total commission). Plugin-specific additions:

- Extra **Country** column per line item.
- Reads item meta `_santerris_germany_vendor_commission_data`
  (written only by the currently-unhooked
  `addExtraCommissionGorGermany()`): shows `country`, and — when
  `applied` and `germany_commission`/`germany_flat` differ from the
  base `commission`/`flat` — strikethrough base values next to the
  uplifted ones.
- Variables come from Dokan: `$order`, `$all_commission_types`,
  `$order_commission` (`OrderCommission`).

#### `templates/dokan/templates/rma/request-warranty.php` (159 lines)

Customer "Request Refund" (RMA) form override (registered by
`ReturnWarranty`, §6.8). Uses Dokan RMA globals (`$vendor_id`,
`$order`): store header, item table (checkbox + hidden item ID only
for warranty-bearing items via `Dokan_Warranty_Item`, quantity
select from `get_quantity_remaining()`, warranty duration string),
then — only if at least one warranty item exists — request-type
select (`dokan_warranty_request_type()`, i.e. the relabelled
No Refund/Refund), reason select filtered to the store's configured
reasons (filter `dokan_pro_rma_reason`), details textarea, hidden
order/vendor IDs, nonce `dokan_save_warranty_request`, submit.
"Product not found!" when the order has no items.

### 15.9 JavaScript functions/methods (`assets/src/js/`)

Built to `assets/public/js/` by webpack (`@wordpress/scripts`).
`frontend.js` is an empty stub (3 lines, comment only) — the plugin's
frontend CSS is enqueued but this JS file does nothing. The two real
bundles are below; `backend.js` is documented after them.

#### `lemonway-checkout-payment.js` (944 lines) — `lemonwayHandler` object

Single jQuery-ready closure (exits early without
`window.wc_checkout_params`/`window.lemonway_payment`, or off
checkout/pay pages). State: `paymentType` (default `card`),
`paymentMethod`, `hostedFields`, `isPaypalInitialized`,
`isCardInitialized`, `currentOrderId`, `isProcessing`,
`lemonwayWebkitToken`, `applePaySession`, `applePaymentRequest`,
`appleSession`, `isPrefetching`, redirect URLs. Selectors:
`form.checkout, form#order_review`, `#place_order`,
`#lemonway-paypal-button-container`, `#lemonway-applepay-button-container`,
`#lemonway-payment-method-card-fields`.

- **`init()`** (L73) — On DOM ready: `showLoadingState()` +
  `selectPaymentMethod()`; runs `initialize()` now and re-runs it on
  every `updated_checkout` event; unblocks after 1 s.
- **`async initialize()`** (L94) — `clear()` → loading → collects
  initializers for enabled tenders (`initializePaypalButton`,
  `initializeCardFields`, `initializeApplePay`) → `Promise.allSettled`
  → `onSubmit()`, `updatePaymentUI()`, `setupPaymentMethodListeners()`.
  Failure → `handleError(wc_checkout_params.i18n_checkout_error)`.
- **`clear()`** (L129) — Tears down previous instances: empties the
  four Hosted Fields containers + nulls `hostedFields`; empties the
  PayPal container. (Listener rebinding on re-init is not deduped —
  repeated `updated_checkout` can stack `onSubmit` handlers, §13.3 note.)
- **`onSubmit()`** (L154) — Delegated click on `#place_order`: if
  Lemonway selected, `preventDefault` for card/paybybank and routes
  to `processCardPayment()` / `processPaybybank()`; PayPal/Apple Pay
  submit via their own buttons.
- **`showLoadingState(removeError=false)`** (L184) — jQuery BlockUI on
  the checkout form; optionally strips existing WC notices.
- **`hideLoadingState()`** (L200) — Unblocks + removes `processing`.
- **`resetOrderData()`** (L207) — Clears redirect URLs, current order
  ID, `isProcessing`.
- **`handleError(message)`** (L219) — Clears notices, prepends a
  `woocommerce-NoticeGroup` (wrapping bare messages in
  `.woocommerce-error`), triggers input validation, scrolls to top,
  fires `checkout_error`; resets processing state first if needed.
- **`scrollToError()`** (L266) — Smooth-scrolls form into view
  (offset = `#site-header` height + 15, else 100).
- **`updatePaymentUI()`** (L279) — Hides all tender blocks + Place
  Order; if Lemonway selected, shows Place Order only for
  card/paybybank (default), the PayPal container, or the Apple Pay
  button per `paymentType`.
- **`isLemonwaySelected()`** (L316) — `paymentMethod === 'lemonway-gateway'`.
- **`selectPaymentMethod()`** (L323) — Reads checked
  `lemonway_payment_type` / `payment_method` radios into state, then `updatePaymentUI()`.
- **`setupPaymentMethodListeners()`** (L339) — `change` on either
  radio group → `selectPaymentMethod()`. (Billing-country listener
  exists but its body is commented out.)
- **`async handleCountryChange()`** (L354) — Loading → `initialize()` →
  unblock. Currently unreachable (listener commented out).
- **`initializeCardFields()`** (L368) — Polls (10 × 500 ms) for
  `window.LwHostedFields.findLabelFor`; mounts `new LwHostedFields(config)`
  with holder/number/expiry/cvv containers (placeholder token
  `'Initialize via MoneyInWebInit API'`, replaced at submit time).
- **`async processCardPayment()`** (L440) — Guards re-entry, blocks UI,
  `submitOrderRequest()` → `processPaymentResponse()` → if a `token`
  came back, `submitCardPayment(token)`. Hosted Fields then owns the
  redirect back to the WC return URL.
- **`async submitCardPayment(token)`** (L466) — Sets
  `hostedFields.config.webkitToken = token`, `await hostedFields.submit()`;
  throws `Error("Card payment failed: …")` on failure (caught by caller → `handleError`).
- **`async processPaybybank()`** (L490) — `submitOrderRequest()` →
  `processPaymentResponse()` → `window.location = redirect` (bank).
- **`initializePaypalButton()`** (L519) — Polls for `window.paypal.Buttons`
  (10 × 500 ms); renders Buttons with `fundingSource: PAYPAL`,
  `createOrder`/`onApprove`/`onCancel`/`onError` wired to the methods below.
- **`async createPaypalOrder()`** (L570) — Requires Lemonway selected;
  `submitOrderRequest()` → returns the PayPal order ID from
  `processPaymentResponse()` for the SDK to complete approval.
- **`approvePaypalPayment(actions)`** (L592) — Marks processing, calls
  `capturePayment(currentOrderId, successUrl, actions)` (the
  `lemonway_capture_payment` AJAX), resolving/rejecting into `handleError`.
- **`cancelPaypalPayment()`** (L610) — Cancelled message + unblock + reset.
- **`handlePaypalError(error)`** (L626) — Shows the error once (if no
  WC error block exists), unblocks, resets.
- **`async getOrderPaymentRequestDate()`** (L647) — (Name typo "Date"
  for "Data" is real.) AJAX `get_order_payment_request_data` (+ the
  localized nonce, unverified server-side) → Apple Pay payment request.
- **`async initializeApplePay()`** (L667) — If no button/`ApplePaySession`
  or `!canMakePayments()`: hides button/returns. Fetches the payment
  request, refreshes it on `updated_checkout`, binds the click →
  `startApplePaySession()` (guard: one session at a time).
- **`startApplePaySession()`** (L703) — `new ApplePaySession(3, request)`:
  `onvalidatemerchant` → `submitOrderRequest()` (creates the WC order
  + Lemonway webinit/Apple session) → `completeMerchantValidation(apple_session)`
  (stores `webkitToken`); `onpaymentauthorized` → AJAX
  `lemonway_applepay_process {rawPaymentResponsePaymentData: payment,
  order_id, webkitToken, …}` → `completePayment(SUCCESS)` + redirect
  to `response.data.redirectUrl`, or `completePayment(FAILURE)` +
  `handleError`; `oncancel` → reset + cancelled message. Ends with `session.begin()`.
- **`resetApplePayState()`** (L785) — Nulls `applePaySession`.
- **`submitOrderRequest()`** (L798) — Pay page: POST to `admin-ajax`
  `{action: lemonway_create_order, order_id, nonce, lemonway_payment_type,
  form_data: serialized checkout form}`. Normal checkout: serialized
  form POSTed to `wc_checkout_params.checkout_url` (standard WC
  checkout AJAX, which runs `process_payment`). `.fail` → unblock + `handleError`.
- **`processPaymentResponse(response)`** (L829) — Normalizes pay-page
  (`response.data.data`) vs checkout shapes; on `result==='success'`
  stores `order_id`/redirect URLs and returns per tender: card →
  `{token, lemonway_transaction_id}`, paypal → `paypal_order_id`,
  paybybank → `redirect`, applepay → whole response; unknown tender
  → warning + `handleError` + `null`. Handles WC `reload`/`refresh`
  soft outcomes, else throws with server messages.
- **`capturePayment(orderId, successUrl, actions)`** (L897) — AJAX
  `lemonway_capture_payment {order_id, nonce}`; on success redirects
  to `successUrl`; PayPal `INSTRUMENT_DECLINED` with `actions.restart`
  restarts the PayPal flow; `reload` responses reload the page;
  other failures throw a composed message.

Boot: `lemonwayHandler.init()` (L943).

#### `lemonway-dokan-payment.js` (291 lines) — `window.lemonyApp` (sic) + datepicker

jQuery-ready closure. On load it initializes jQuery UI datepicker on
`.field-type-date input` (`yy/mm/dd`, years 1950–2020, default
2000-01-01, themed popup class `lemonway-datepicker`) — this powers
the DOB/registration-date vendor fields. The `lemonyApp` object
(registered on `window`):

- **`init()`** (L27) — `attachEventListeners()` + `toggleAccount()` + `deactivateLinkAccount()`.
- **`deactivateLinkAccount()`** (L33) — Wires the three IBAN-deactivation handlers below.
- **`handleDeactivateClick()`** (L38) — Delegated click on
  `.link-account-deactivate` (currently commented out in the
  template): opens `#lemonway-modal`, stores the IBAN id on the confirm button.
- **`handleModalCloseClick()`** (L50) — `#lemonway-modal-close` hides the modal.
- **`handleDeactivationConfirmation()`** (L57) — Confirm button →
  loading → `deactivateAccount(ibanId)`.
- **`deactivateAccount(ibanId, event)`** (L70) — AJAX
  `lemonway_deactivate_link_bank_account {iban_id, nonce: ajaxObj.security}`.
- **`handleDeactivationResponse(response, event)`** (L85) — On success
  removes the clicked element, updates modal text; else shows the error.
- **`handleDeactivationError()`** (L97) — Generic modal error message.
- **`updateModalContent(message)`** (L104) / **`showLoadingState()`** (L109) /
  **`toggleModal(show)`** (L117) / **`hideLoadingState()`** (L121) — Modal helpers (spinner HTML, `.active` class).
- **`toggleAccount()`** (L125) — Company-fields visibility follows the
  account-type radio (`individual` hides `.lemonway-settings-company-fields`).
- **`attachEventListeners()`** (L136) — Click `.lemonway-save-dokan-btn`
  → `submitSettings(formId, formStep = form[lemonway-action] ?? button[data-action])`;
  click `.lemonway-disconnect-dokan-btn` → clears inputs (except
  button/submit/reset/hidden/checkbox) → `submitSettings(..., 'disconnect', true)`.
- **`submitSettings(formId, formStep, isDisconnect)`** (L165) — Builds
  `FormData` from the form, appends `action=lemonway_dokan_settings`,
  `form_id`, `form_step` → `handleRequest()`.
- **`handleRequest(form, formData, formStep, isDisconnect)`** (L174) —
  Multipart AJAX to `ajaxObj.ajaxUrl` with a `.dokan-loading` spinner;
  on success switches UI state by returned `form_step`
  (`verification` reveals the DOB field; `step2/step3` toggle wizard
  steps; `verified/completed/onboarding/bank_link/iban_upload_document`
  redirect after 1 s when `redirect_url` present; button text from
  `btn_text`), then renders `.dokan-alert-success|danger` with
  `msg`; error/complete handlers render the failure alert, remove
  the spinner and scroll to the dashboard header.

#### `backend.js` (202 lines) — admin sortable select + Dokan-Admin React tab

- **jQuery ready block:** initializes SelectWoo on
  `.lemonway-sortable-select` (the gateway `payments` multiselect);
  on `select2:select` moves the just-picked option to the end and
  re-triggers `change`; makes the Select2 choice tags drag-sortable
  (jQuery UI `sortable.stop`) and writes the new order back into the
  underlying `<select>` options — this is what preserves the admin's
  tender display order in the saved `payments` option.
- **`window.wp.hooks.addFilter('dokan-admin-vendor-tabs', 'lemonway/add-lemonway-tab', cb)`** (L60) —
  JS-side tab registration pushing `{name:'my_custom_tab',
  title:'Lemonway Details', component: VendorSettingsTab, position:10}`.
  ⚠️ This **differs** from the PHP `add_vendor_tab()` (§15.4:
  name `vendor_settings`, position 30, same component) — both
  registrations exist; Dokan de-duplication behaviour decides which
  one wins. Flagged for cleanup.
- **`VendorSettingsTab({vendor})`** (L77, React component using
  `wp.element` hooks): state `html/loading/notice`;
  - **`loadVendorBlock()`** (L89) — `wp.apiFetch` GET
    `/lemonway-dokan-admin-lemonway-details/v1/vendor-block?vendor_id=<id>`
    → `setHtml(res.html)` (failure → "Failed to load Lemonway details.").
  - **`scrollToNotice()`** (L103) — Scrolls `#lemonway-notice` into view after 100 ms.
  - `useEffect` on `[vendor.id]` (L118) — loads the block on mount/id change.
  - `useEffect` on `[html, vendor.id]` (L122) — binds form submit:
    **`handleSubmit(e)`** (L131) prevents default, POSTs `FormData`
    (+ `action=lemonway_dokan_admin_lemonway_details`, `vendor_id`)
    to `ajaxurl` via `wp.apiFetch`, sets success/danger notice from
    `response.data.message`, scrolls to it; cleanup removes the listener (L171).
  - Render: spinner + raw html while loading; otherwise notice
    banner (when set) + `dangerouslySetInnerHTML` block HTML (the
    server-rendered form from §15.4).

`frontend.js` — 3-line placeholder comment only; enqueued nowhere
(`Frontend\Enqueue` never references `frontend.js`, only `frontend.css`).

*End of §15. Coverage: every PHP file under `src/` plus `lemonway.php`
has a subsection above listing each named function/method with its
line number, visibility and behaviour; template files are covered in
§15.8 and JavaScript in §15.9. Cross-references (§5–§14, §11.2, §13)
describe the same code at system level — this section is the
per-method detail behind them.*





