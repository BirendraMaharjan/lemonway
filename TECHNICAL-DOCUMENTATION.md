# Lemonway Payment Gateway for WooCommerce — Technical Documentation

## Overview

This plugin adds a Lemonway payment gateway to WooCommerce. It supports:

- Credit/debit cards via Hosted Fields
- PayPal via Smart Buttons
- Apple Pay
- Pay by Bank Transfer
- WooCommerce refunds
- Webhook-based payment status synchronization

## Architecture

### Namespaces

The plugin uses a simple PSR-4 autoloader (`src/autoload.php`) that maps the
`Lemonway\` namespace to the `src/` directory.

| Namespace | Purpose |
|---|---|
| `Lemonway\` | Root namespace (`Init`, `lemonway()` helper) |
| `Lemonway\Gateway` | WooCommerce gateway integration, webhook, background process |
| `Lemonway\Api` | Lemonway API clients (base, Payment, Refund, Transaction) |
| `Lemonway\Config` | Plugin configuration and setup |
| `Lemonway\Common\Abstracts` | Base class for modules |
| `Lemonway\Common\Traits` | Requester and Singleton traits |

### Gateway Class

`Lemonway\Gateway\Lemonway` extends `WC_Payment_Gateway`.

Gateway ID: `lemonway-gateway`

Supported features: `products`, `refunds`

### API Clients

| Class | Purpose |
|---|---|
| `Lemonway\Api\Api` | Base API client with auth and request methods |
| `Lemonway\Api\Payment` | Payment methods: card, PayPal, Apple Pay, Pay by Bank |
| `Lemonway\Api\Refund` | Refund transactions |
| `Lemonway\Api\Transaction` | Retrieve transaction details |

### Webhook

`Lemonway\Gateway\Webhook` registers a public REST endpoint:

```
POST /wp-json/lemonway/v1/webhook
```

Authentication: shared secret via `x-lemonway-token` header, `?token=` query param, or `Bearer` token.

The webhook only triggers a server-side re-verification of the transaction from the Lemonway API. It never changes an order directly from the payload.

### Background Process

`Lemonway\Gateway\BackgroundProcess` runs a daily cron to check pending Lemonway payments and update WooCommerce order status.

## Refunds

WooCommerce refunds are handled by `process_refund()` in the gateway class. The refund calls the Lemonway API via `Lemonway\Api\Refund::refund()` using the stored Lemonway transaction ID from the order meta.

## Files

| File | Purpose |
|---|---|
| `lemonway.php` | Main plugin file, bootstrap, `lemonway()` helper |
| `src/autoload.php` | PSR-4 autoloader |
| `src/Init.php` | Main bootstrap (loads Admin/Frontend modules by request, Gateway core) |
| `src/Admin/Admin.php` | Admin module (settings link) |
| `src/Frontend/Frontend.php` | Frontend module (checkout scripts/styles) |
| `src/Gateway/RegisterGateway.php` | Registers gateway with WooCommerce |
| `src/Gateway/Lemonway.php` | WooCommerce payment gateway |
| `src/Gateway/Handler.php` | Payment response/AJAX handlers |
| `src/Gateway/Helper.php` | Settings & API credential helpers |
| `src/Gateway/Settings.php` | Gateway settings fields & admin meta boxes |
| `src/Gateway/BackgroundProcess.php` | Cron for payment status sync |
| `src/Gateway/Webhook.php` | Webhook receiver |
| `src/Api/Api.php` | Base API client |
| `src/Api/Payment.php` | Payment API methods |
| `src/Api/Refund.php` | Refund API methods |
| `src/Api/Transaction.php` | Transaction retrieval API |
| `src/Common/Abstracts/Base.php` | Base class for modules |
| `src/Common/Traits/Requester.php` | Request context detection |
| `src/Common/Traits/Singleton.php` | Singleton trait |
| `src/Config/Plugin.php` | Plugin config/metadata singleton |
| `src/Config/Setup.php` | Activation/deactivation |
| `templates/payment-form.php` | Checkout payment form template |

## Requirements

- WordPress 5.5.0+
- WooCommerce
- PHP 7.1+

## Security

- Webhook endpoint is protected by shared secret (constant-time comparison with `hash_equals`)
- Per-IP rate limiting on webhook (120 requests per 5 minutes)
- Payload deduplication via transients
- All user input sanitized with `sanitize_text_field`, `wp_unslash`, `esc_html`, `esc_url`
- Admin meta boxes restricted to `manage_woocommerce` capability
- Nonces on payment return URLs
