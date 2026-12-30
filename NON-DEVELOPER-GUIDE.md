# Lemonway Payments — Simple Guide for Shop Admins, Sellers, and Support Staff

> This guide is written in plain language. You do **not** need any
> technical knowledge to use it. If you are a developer, please use
> `TECHNICAL-DOCUMENTATION.md` instead.

---

## 1. What is this, in simple words?

Your shop sells products from many sellers (this is called a
**marketplace**). When a customer pays, the money must be handled
safely, and each seller must receive their share.

This plugin connects your shop to **Lemonway**, a payment company in
Europe. In simple terms, this plugin does three jobs:

1. **Takes payment from the customer** at checkout (card, PayPal,
   Apple Pay, or Pay by Bank).
2. **Checks with Lemonway** that the payment really arrived.
3. **Sends each seller their share** into the seller's own Lemonway
   account, from where the seller can withdraw it to their bank.

Think of Lemonway like a secure middle-man for money:

```
Customer pays  →  Lemonway (marketplace account)
                      →  Seller's Lemonway wallet (their share)
                           →  Seller's bank account (when they withdraw)
```

The shop (your marketplace) keeps its commission from every sale.
The seller receives only their share.

---

## 2. The people involved

| Person | What they do |
|---|---|
| **Customer** | Buys products and pays at checkout. |
| **Seller / Vendor** | Has their own shop inside your marketplace and sells products. |
| **Shop Admin (you)** | Runs the marketplace, sets up Lemonway, helps sellers get connected. |
| **Lemonway** | The payment company. It holds the money, checks customers' payments, checks sellers' identity documents, and pays money into bank accounts. Lemonway has its own dashboard/website, separate from WordPress. |

---

## 3. Guide for the Shop Admin — one-time setup

Do these steps **once**, in this order. You will need login details
that Lemonway gave to your business (ask the person who signed the
Lemonway contract if you don't have them).

### Step 1 — Make sure the basic pieces are installed

Before Lemonway can work, your WordPress shop must already have:

- **WooCommerce** (this is what turns WordPress into a shop)
- **Dokan** (this is what allows many sellers to sell on one site)

Then activate the **Lemonway** plugin (Plugins menu in WordPress).
If a message appears saying the plugin cannot run, your WordPress or
PHP version is too old — contact your developer.

### Step 2 — Open the Lemonway settings

In WordPress go to **WooCommerce → Settings → Payments**, find
**Lemonway**, and click it. You will see two groups of boxes:
one for the live shop and one for testing. This is explained next.

### Step 3 — Understand "Sandbox" (testing) vs "Live" (real money)

| Game/test mode (Sandbox) | Real shop (Live) |
|---|---|
| Fake money, for practice | Real money from real customers |
| Use the **"Test/Sandbox"** boxes | Use the **"Live/Production"** boxes |
| Safe to experiment — nothing real happens | Be careful — mistakes here affect real payments |

The checkbox labelled **"Sandbox"** decides which group of boxes the
shop uses right now:

- **Box ticked** = testing mode (uses the Test/Sandbox boxes).
- **Box unticked** = live mode (uses the Live/Production boxes).

> ⚠️ **Warning:** Tick or untick this box only when you mean to.
> After copying your shop to another address (for example a test
> copy of the site), always double-check this box before taking
> orders — otherwise real payments could be tested by mistake, or
> test payments could try to charge real cards.

### Step 4 — Fill in the Lemonway boxes

For the mode you are setting up (test first, then live), fill in
the boxes Lemonway provided for your contract:

| Box | What it means in simple words |
|---|---|
| **API Endpoint** | The Lemonway web address your shop talks to. Copy it exactly from Lemonway. |
| **API Key** | Like a password for your shop to talk to Lemonway. Keep it secret — never share it or paste it into emails/chat. |
| **Technical Account Id** | The marketplace's main Lemonway wallet, where all customer payments land first. (It usually says `MKP`.) |
| **PSU-IP-Address** | A special code Lemonway gave you for identifying your shop server. Copy it exactly. |
| **Paypal client Id** | Needed only if you offer PayPal. Lemonway/PayPal provides it. |
| **Site Name / Site URL for Apple Pay** | Needed only if you offer Apple Pay. Post your shop's name and web address. |

Sales settings at the top:

- **Enable/Disable** — turn Lemonway on or off at checkout.
- **Title / Description** — words the customer sees at checkout.
- **Payments** — choose which payment buttons customers may use:
  Card, PayPal, Pay by Bank, Apple Pay. Leave unticked anything you
  have not set up yet.

Then fill the same boxes again under the Test/Sandbox heading with
the test details Lemonway gave you, tick **Sandbox**, save, and test
(see Step 6). Only switch Sandbox **off** when you are sure the
live boxes are filled in correctly.

### Step 5 — Connect the "notification" web address (webhook)

Lemonway needs a way to tell your shop "something changed" — for
example "this seller finished verifying their identity" or "this
payment finished". Here is how:

1. In the Lemonway settings on your shop, find the **Webhooks**
   section. It shows a web address (it ends with
   `lemonway/v1/webhook` and may include `?token=…`) and a
   **Webhook Secret** box.
2. If the secret box is empty, the shop fills it in automatically
   when you save — make sure it is **not empty** afterwards.
3. Open your Lemonway dashboard (Lemonway's own website, not
   WordPress) → **Developers → Notifications**.
4. Paste the web address from step 1 into Lemonway and switch on
   the notifications for:
   - seller profile status (numbers **49** and **50**),
   - wallet status (numbers **8**, **13**, **52**),
   - payment notifications (all of them).

In simple words: the web address is like your shop's phone number
for Lemonway, and the "secret" is a password so only Lemonway can
call it. If you ever change the secret, you must paste the new
address into Lemonway again the same day.

> Tip: you can also ask your developer to store the secret in the
> website's configuration file instead of the settings screen, so it
> is kept a bit safer.

### Step 6 — Test before going live (very important)

With Sandbox ticked:

1. Ask a seller to finish connecting their Lemonway account
   (Section 4). A product from a seller who is **not** connected
   cannot be bought with Lemonway — the shop will block the sale
   with a clear message. This is on purpose: the shop must never
   take money it cannot pass on to the seller.
2. Place a small test order as a customer and pay by card.
3. Confirm the order becomes paid/complete in WordPress and the
   seller's Lemonway wallet receives their share a little later.
4. Repeat once with another payment method you enabled (PayPal,
   Apple Pay, or Pay by Bank).
5. Only then untick Sandbox, confirm the live boxes, save, and
   place one small real order to be sure.

### Step 7 — Everyday admin jobs

- **Check a payment:** open the order in WordPress. You will see a
  note with the **Lemonway transaction ID**. Boxes on the order page
  show the payment and payout details, with links to open the same
  transaction in Lemonway's dashboard.
- **Help a seller connect:** you can view and correct a seller's
  Lemonway wallet/account numbers from their WordPress user profile
  and from the Dokan vendor page (Dokan admin → that vendor →
  Vendor Settings tab). Only change these numbers if Lemonway/the
  seller confirms them — typing a wrong number sends money to the
  wrong place.
- **If everything looks broken:** first check the Sandbox tick-box
  (Step 3) — it is the most common mistake. Then check that the
  boxes in Step 4 are filled for the mode you are using. If still
  stuck, collect the information in Section 7 and contact your
  developer or Lemonway support.

> ⚠️ **Refunds warning:** Always process a refund through the
> **Dokan refund request** (the seller/customer refund flow in
> Dokan), **not** through the normal WooCommerce "Refund" button on
> the order page. The WooCommerce refund button does not move real
> money in Lemonway — the customer would see a refund in your shop
> but receive nothing. See Section 6.

---

## 4. Guide for Sellers — connecting your Lemonway account

You need a connected Lemonway account before your products can be
sold and paid for through Lemonway. Your shop can still list your
products, but checkout will refuse Lemonway payments for them until
you are connected.

### Step 1 — Open your payment settings

In the seller dashboard go to:

**Settings → Payment → Lemonway** (the "Information" tab).

At the top you always see your current status (Section 5 explains
what each status means).

### Step 2 — Fill in your details and continue

If it says **"Not connected"**, fill in:

- Your email address, first and last name
- Company name, company registration number, registration date,
  and the country where the company is registered
- Your nationality, your date of birth, and your country of birth
- Tick both agreement boxes (shop terms and Lemonway terms)

Rules the shop checks before sending you to Lemonway:

- Registration number must not be empty.
- Registration date must not be in the future.
- You must be **18 or older** (the shop also rejects birth years
  before 1920 — if that is you, contact support).

Then press **Connect & Start Lemonway Onboarding**. You will be
sent to Lemonway's own secure pages to finish proving who you are.
Complete everything Lemonway asks there (including uploading
documents if it asks), then you will come back to your shop.

### Step 3 — Wait for Lemonway, and use "Continue" if needed

After the Lemonway pages, Lemonway checks your information. This can
take some time. Your status will move through the states in
Section 5.

- If it says **Action required** or **Verification in progress**,
  press **Continue Lemonway Onboarding** on the same page — it
  takes you back to Lemonway so you can add missing information or
  documents. You do not need to fill the first form again.
- If the page looks stuck, press **Refresh status** at the top.
  Status can take a few minutes to catch up.

### Step 4 — Link your bank account (IBAN)

Go to the **Link Bank** tab on the same settings page:

1. Enter:
   - the **account holder name** (your name or your company's name,
     exactly as on the bank account),
   - the **BIC/SWIFT code** of your bank,
   - your **IBAN number**,
   - the **bank address** (usually one line is enough).
2. Press **Add New Bank**.
3. If the shop then asks for **proof of IBAN**, upload a clear scan
   or photo of your IBAN/bank proof document. Accepted types:
   JPG, JPEG, PNG, or PDF, between about 10 KB and 4 MB.
   (If the upload fails with "already uploaded", that document is
   already with Lemonway — contact support if you meant to replace it.)
4. Lemonway checks the bank account. Withdrawals stay blocked until
   the IBAN shows as approved/activated.

### Step 5 — Disconnecting (only if you really mean it)

The **Disconnect** button on the Information tab unlinks your
shop from Lemonway and removes your wallet connection. It does
**not** close your Lemonway account or delete your bank link — you
can reconnect later to the same account. Money already in your
Lemonway wallet stays yours; contact Lemonway support about taking
it out.

---

## 5. What the status messages mean (for sellers and staff)

| Status you see | Simple meaning | What to do |
|---|---|---|
| **Not connected** | You have not started yet. | Follow Section 4, Step 2. |
| **Verification in progress** | Lemonway has your information and is checking it (or is waiting for you to finish). | Press **Continue Lemonway Onboarding** to finish anything outstanding, then wait. |
| **Action required** | Something is missing — usually a document or a piece of information. | Press **Continue Lemonway Onboarding** and provide what Lemonway asks for. |
| **Connected** | Everything is verified. You can receive payouts. | Nothing — you are ready to sell. |
| **Verification rejected** | Lemonway did not accept the verification. | Press **Continue** to try again where possible, or contact shop support/Lemonway. |
| **Account blocked** | Lemonway has blocked the account. | Contact Lemonway support — the shop cannot unblock it. |
| **Status unavailable** | The shop could not reach Lemonway just now. | Wait a few minutes, press Refresh status, try again later. |

While you are **not** "Connected", the shop will not let customers
pay for your products with Lemonway, and any money already received
for your sales will wait until you are approved (the shop retries
automatically, then about once a day).

---

## 6. How sellers get paid — the whole journey

1. **Customer pays** by card, PayPal, Apple Pay, or Pay by Bank.
   The full amount first lands in the marketplace's Lemonway wallet.
2. **The shop double-checks** with Lemonway that the payment truly
   arrived. If it did, the order is marked paid.
3. **Shortly afterwards** (usually within a couple of minutes, and
   in any case the shop keeps retrying), the shop sends **your
   share** — the sale amount minus the shop's commission — from the
   marketplace wallet to **your Lemonway wallet**. You will see a
   settlement note on the order in WordPress.
4. **You withdraw** from the Dokan dashboard's Withdraw area,
   choosing **Lemonway**. The money leaves your Lemonway wallet and
   goes to your linked bank account (IBAN). The withdrawal button
   only works once your IBAN is activated (Section 4, Step 4).
   The shop also shows your current Lemonway balance on the
   withdrawal page.

**Refunds, in simple words:** refunds always go through the Dokan
refund request flow. When a refund is approved, the shop first
moves the refund amount back from the seller's Lemonway wallet to
the marketplace wallet, then returns the money to the customer
through Lemonway. That is why a seller needs enough balance in
their Lemonway wallet for a refund to succeed. Manually-handled
refunds (money returned outside Lemonway, arranged between seller
and customer) are left alone by the plugin.

**Subscriptions:** if your shop sells subscriptions, customers can
only pay for them by **card**. After the first card payment, the
shop saves the customer's card registration with Lemonway and
charges renewals automatically. Customers cannot switch a
Lemonway subscription to a different payment method themselves.

---

## 7. Guide for Support Staff — when something looks wrong

### First questions to answer

1. **Is Sandbox ticked?** (Section 3, Step 3) — wrong mode explains
   most "suddenly broken" reports.
2. **What does the seller's Lemonway status say?** (Section 5)
   "Not connected" sellers cannot be paid by Lemonway at all.
3. **What does the order say?** Open the order and look at:
   - the order status (pending / on-hold / processing / completed /
     failed / cancelled),
   - the note "Lemonway transaction ID: …",
   - the Lemonway boxes on the order page (payment details,
     settlement/payout details, refund details).

### What the order statuses mean

| What you see | Meaning |
|---|---|
| Order **Pending / On-hold** after the customer paid | Lemonway has not given the final answer yet, or the shop is still checking. The shop re-checks automatically (including overnight). Tell the customer payment is being confirmed — do not ship yet if your policy says not to. |
| Order **Completed/Processing** after payment | Payment confirmed by Lemonway. The seller's payout follows automatically. |
| Order **Failed** | Lemonway reported a payment error (for example the card was refused). Ask the customer to try another payment method. |
| Order **Cancelled** | The customer cancelled during payment. |
| Paid order, but **no payout to seller yet** | Usually: seller not fully "Connected" yet, payout waiting for the daily retry, or the seller's bank not activated (that only affects withdrawals, not the payout into their wallet). Check the seller's status (Section 5) first. |

### Common problems and plain fixes

| Problem | Likely simple cause | What to try |
|---|---|---|
| "Lemonway is not available at checkout" | Lemonway switched off, wrong Sandbox tick-box, or the boxes for the active mode are empty. | Admin: Section 3, Steps 3–4. |
| Customer told a product "is not eligible" for Lemonway | That product's seller has not finished connecting (Section 5). | Seller completes Section 4; refreshing their status page helps. |
| Seller says "I finished onboarding but it still says Not connected" | Lemonway is still checking, or the status needs a refresh. | Seller presses **Refresh status**; wait; if it stays, check Section 5 meanings. |
| Seller cannot withdraw | Bank account (IBAN) not linked or not yet activated, or Lemonway balance too low. | Seller completes Section 4, Step 4, and waits for bank activation. |
| Customer paid but order still pending after a long time | Lemonway hasn't confirmed yet, or an amount mismatch stopped confirmation. | Check the order's Lemonway boxes/notes; collect the Lemonway transaction ID and contact your developer/Lemonway with it. |
| Refund approved in the shop but customer received nothing | The refund was made with the WooCommerce refund button instead of the Dokan refund flow. | Re-do it properly through Dokan (Section 3 warning + Section 6). Never use the WooCommerce refund button for Lemonway orders. |
| Everything worked yesterday, broken today | Sandbox tick-box changed, a setting was edited, or Lemonway is having a technical problem. | Re-check Section 3, Steps 3–4 and 5 (webhook). If a shop-wide Lemonway outage is suspected, contact Lemonway support. |

### Information to collect before asking for technical help

Copy these down (never send the API Key or webhook secret to anyone):

- Order number and the **Lemonway transaction ID** from the order notes
- Seller name and the status word from their Lemonway settings page (Section 5)
- Whether Sandbox is ticked
- What the customer/seller saw on screen, and roughly when
- The exact error message, word for word

With that, a developer or Lemonway support can find the payment
quickly using the transaction ID.

---

## 8. Safety rules everyone should follow

1. **Never share the API Key or the webhook secret.** They are like
   passwords for your money. Paste them only into the shop settings
   (and into Lemonway's own dashboard, for the webhook address).
2. **Be careful with the Sandbox tick-box.** It decides between fake
   test money and real money (Section 3, Step 3).
3. **Only change a seller's wallet/account numbers** when the seller
   or Lemonway confirms them — a typo can send payouts to the wrong
   Lemonway wallet.
4. **Documents are private.** Seller ID/company/bank documents are
   stored carefully, but treat any page showing them as sensitive
   and never download or forward them unnecessarily.
5. **Wrong-mode test orders:** after testing on a copy of the site,
   always re-check Sandbox and the filled boxes before opening the
   real shop for orders.

---

## 9. Short glossary (plain words)

| Word | Meaning |
|---|---|
| **Lemonway** | The payment company holding and moving the money. |
| **Marketplace / technical wallet** | The shop's main Lemonway wallet. All customer payments land here first. |
| **Seller wallet** | A seller's own Lemonway wallet that receives their share of each sale. |
| **Commission** | The shop's fee taken from each sale; the seller receives the rest. |
| **Onboarding** | Lemonway's sign-up and identity-check process for a seller. |
| **IBAN** | Your European bank account number, used for withdrawals. |
| **BIC / SWIFT** | Your bank's international code. |
| **Sandbox** | Test mode with fake money. |
| **Webhook** | Lemonway's automatic "something changed" message to your shop (Section 3, Step 5). |
| **Payout / settlement** | Sending the seller's share from the marketplace wallet to the seller's wallet. |
| **Withdrawal / money-out** | Sending money from a seller's Lemonway wallet to their bank account. |

---

*Companion document: `TECHNICAL-DOCUMENTATION.md` (for developers).*
