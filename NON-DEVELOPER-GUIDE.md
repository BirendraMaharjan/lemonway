# Lemonway Payments — Simple Guide for Shop Admins

> This guide is written in plain language. You do **not** need any
> technical knowledge to use it. If you are a developer, please use
> `TECHNICAL-DOCUMENTATION.md` instead.

---

## 1. What is this, in simple words?

Your shop sells products online. When a customer pays, the money must be
handled safely.

This plugin connects your shop to **Lemonway**, a payment company in
Europe. In simple terms, this plugin does three jobs:

1. **Takes payment from the customer** at checkout (card, PayPal,
   Apple Pay, or Pay by Bank).
2. **Checks with Lemonway** that the payment really arrived.
3. **Handles refunds** through WooCommerce when needed.

Think of Lemonway like a secure middle-man for money:

```
Customer pays  →  Lemonway  →  Your shop's account
```

---

## 2. The people involved

| Person | What they do |
|---|---|
| **Customer** | Buys products and pays at checkout. |
| **Shop Admin (you)** | Runs the shop, sets up Lemonway, processes refunds. |
| **Lemonway** | The payment company. It holds the money, checks customers' payments, and pays money into bank accounts. Lemonway has its own dashboard/website, separate from WordPress. |

---

## 3. Guide for the Shop Admin — one-time setup

Do these steps **once**, in this order. You will need login details
that Lemonway gave to your business (ask the person who signed the
Lemonway contract if you don't have them).

### Step 1 — Make sure the basic pieces are installed

Before Lemonway can work, your WordPress shop must already have:

- **WooCommerce** (this is what turns WordPress into a shop)

Then activate the **Lemonway** plugin (Plugins menu in WordPress).
If a message appears saying the plugin cannot run, your WordPress or
PHP version is too old — contact your developer.

### Step 2 — Open the Lemonway settings

In WordPress go to **WooCommerce → Settings → Payments**, find
**Lemonway**, and click it. You will see two groups of boxes:
one for the live shop and one for testing.

### Step 3 — Enter your Lemonway API credentials

You will need:

- **API Key** — from your Lemonway dashboard
- **API Endpoint** — from your Lemonway dashboard
- **Technical Account ID** — usually `MKP`
- **Webhook Secret** — a strong password (auto-generated if empty)

Choose **Sandbox** mode for testing, or leave it off for live payments.

### Step 4 — Set up the webhook

In your Lemonway Dashboard → Developers → Notifications, add this URL:

```
https://your-shop.com/wp-json/lemonway/v1/webhook?token=YOUR_SECRET
```

Enable payment notifications so Lemonway tells your shop when payments
complete or fail.

### Step 5 — Test it

Place a test order at checkout and pay with a test card. The order
should appear in WooCommerce and the payment status should update
automatically.

---

## 4. Refunds

To refund an order:

1. Go to **WooCommerce → Orders**.
2. Open the order you want to refund.
3. Click **Refund** and enter the amount.
4. The refund is sent to Lemonway and the order status updates
   automatically.

---

## 5. Is this plugin publicly available?

No. This is a private plugin for use on `santerris.market` only.
