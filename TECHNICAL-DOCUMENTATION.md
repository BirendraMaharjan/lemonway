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

| Namespace | Purpose |
|---|---|
| `Lemonway\Integrations\Gateway` | WooCommerce gateway integration |
| `Lemonway\Integrations\Lemonway` | Lemonway API clients |
| `Lemonway\Config` | Plugin configuration and setup |
| `Lemonway\Common` | Shared base classes and traits |
| `Lemonway\App` | Frontend and backend application code |

### Gateway Class

`Lemonway\Integrations\Gateway\Lemonway` extends `WC_Payment_Gateway`.

Gateway ID: `lemonway-gateway`

Supported features: `products`, `refunds`

### API Clients

| Class | Purpose |
|---|---|
| `Lemonway\Integrations\Lemonway\Api` | Base API client with auth and request methods |
| `Lemonway\Integrations\Lemonway\Payment` | Payment methods: card, PayPal, Apple Pay, Pay by Bank |
| `Lemonway\Integrations\Lemonway\Refund` | Refund transactions |
| `Lemonway\Integrations\Lemonway\Transaction` | Retrieve transaction details |
| `Lemonway\Integrations\Lemonway\Iban` | IBAN management |

### Webhook

`Lemonway\Integrations\Gateway\Webhook` registers a public REST endpoint:

```
POST /wp-json/lemonway/v1/webhook
```

Authentication: shared secret via `x-lemonway-token` header, `?token=` query param, or `Bearer` token.

The webhook only triggers a server-side re-verification of the transaction from the Lemonway API. It never changes an order directly from the payload.

### Background Process

`Lemonway\Integrations\Gateway\BackgroundProcess` runs a daily cron to check pending Lemonway payments and update WooCommerce order status.

## Refunds

WooCommerce refunds are handled by `process_refund()` in the gateway class. The refund calls the Lemonway API via `Refund::refundTransaction()` using the stored Lemonway transaction ID from the order meta.

## Files

| File | Purpose |
|---|---|
| `lemonway.php` | Main plugin file, bootstrap |
| `src/Bootstrap.php` | Class loading and initialization |
| `src/Integrations/Gateway/Lemonway.php` | WooCommerce payment gateway |
| `src/Integrations/Gateway/RegisterGateway.php` | Registers gateway with WooCommerce |
| `src/Integrations/Gateway/Handler.php` | Payment response and checkout handlers |
| `src/Integrations/Gateway/Helper.php` | Settings and API credential helpers |
| `src/Integrations/Gateway/Settings.php` | Gateway settings fields and admin meta boxes |
| `src/Integrations/Gateway/BackgroundProcess.php` | Cron for payment status sync |
| `src/Integrations/Gateway/Webhook.php` | Webhook receiver |
| `src/Integrations/Lemonway/Payment.php` | Payment API methods |
| `src/Integrations/Lemonway/Refund.php` | Refund API methods |
| `src/Integrations/Lemonway/Transaction.php` | Transaction retrieval API |
| `src/Integrations/Lemonway/Api.php` | Base API client |
| `src/Integrations/Lemonway/Iban.php` | IBAN API methods |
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
