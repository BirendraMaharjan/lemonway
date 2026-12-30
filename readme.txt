=== Lemonway Payment Gateway for WooCommerce ===
Contributors: aegkr, kafleg
Tags: lemonway, payment gateway, woocommerce, private plugin, santerris
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL v2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

A secure Lemonway payment gateway plugin for WooCommerce. Processes credit/debit cards (Hosted Fields), PayPal, and bank transfers via the Lemonway API.

== Description ==

**Lemonway Payment Gateway for WooCommerce** is a custom plugin built exclusively for **santerris.market**.  
It enables customers to pay using **credit/debit cards (Hosted Fields)**, **PayPal (Smart Buttons)**, and **bank wire transfers**—all processed securely via the Lemonway API.

== Features ==

- Custom WooCommerce payment gateway for Lemonway
- Secure card payments via Hosted Fields
- PayPal payments using Lemonway Smart Buttons
- Bank wire transfer support
- Dynamic checkout UI based on payment method
- Lemonway API integration for customer payments
- Admin settings for API credentials, environment, and webhook URL
- Webhook listener for transaction status updates

== Installation ==

1. Upload the `lemonway-payment-gateway` folder to `/wp-content/plugins/`.
2. Activate the plugin in the **Plugins** menu.
3. Configure settings in **WooCommerce > Settings > Payments > Lemonway**:
   - Enter Lemonway API credentials
   - Select Sandbox or Live mode
   - Set your webhook URL
4. Test by placing an order at checkout.

== Frequently Asked Questions ==

= Is this plugin publicly available? =  
No. This is a private plugin for use on `santerris.market` only.

== Screenshots ==

1. Lemonway gateway settings in WooCommerce
2. Card payment via Hosted Fields at checkout
3. PayPal Smart Buttons at checkout
4. Lemonway API logs and sync status

== Upgrade Notice ==

= 1.0.0 =  
Initial release for santerris.market with Lemonway payment gateway integration.

== Changelog ==

= 1.0.0 – 2025-06-01 =  
* Initial release  
* WooCommerce payment gateway: Card, PayPal, Wire  
* Lemonway API integration  
* Webhook and transaction status handling
