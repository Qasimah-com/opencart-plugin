# Qasimha for OpenCart

New to Qasimha? Start with [Getting started](../../docs/getting-started.md). [Installation](../../docs/installation.md)
compares every package, and [Configuration](../../docs/configuration.md) explains keys and environments.

Payment extension that adds "Qasimha - pay in instalments" to an OpenCart 4 store. The shopper
picks Qasimha at checkout, is sent to the Qasimha hosted checkout, and comes back to the store's
thank-you page; the store marks the order paid only after it has re-read the order from Qasimha.
Refunds, fulfilment and status checks run from the order page. An instalment summary can be
shown on product and cart pages.

Requirements: OpenCart 4.0.2.0 or later, PHP 8.1 or later with `curl`, `json` and `mbstring`, a
store served over HTTPS (Qasimha returns shoppers to HTTPS URLs only; plain HTTP is accepted for
`localhost`), and the Saudi riyal (`SAR`) configured as a store currency. Qasimha is offered when
the shopper's selected currency is SAR.

The extension is built on the [Qasimha PHP SDK](../../sdks/php). No card data passes through the
store: merchants stay in PCI DSS SAQ-A scope.

Contents: [Minimum setup](#minimum-setup) · [Install](#install) · [Settings](#settings) · [Order statuses](#order-statuses) ·
[Webhook](#webhook) · [Order page](#order-page) · [Widget](#widget) · [How an order flows](#how-an-order-flows) ·
[Logging](#logging) · [Development](#development) · [Support](#support)

## Minimum setup

These four steps are all that is **Required** to take a first payment in the sandbox. The level
of every other setting is in the settings table below; the labels (Required, Conditional,
Recommended, Optional) are defined in [Integration requirements](../../docs/integration-requirements.md).

1. OpenCart 4.0.2.0 or later, `SAR` configured as a store currency, served over HTTPS.
2. Create a secret key (`sk_test_…`) with the `orders:write` scope in the sandbox Merchant Portal,
   **Settings → API Keys**.
3. [Install](#install) the extension, including the library folder that is copied by hand.
4. In **Extensions → Extensions → Payments → Qasimha → Edit**, paste the key into *Sandbox secret
   key* (*API keys* tab), turn *Status* on (*General* tab) and save. *Environment* is already
   *Sandbox*.

Fulfilment is **Required** once you ship, and it is manual here: press **Fulfil in Qasimha** on the
order page.

| You can skip this for a first payment | Required |
|---|---|
| Register the webhook and save the webhook secret | **Recommended**: do it before go-live. Without it, an order whose shopper closes the browser before returning stays in the *Awaiting checkout* status |
| Order-status mappings | **Optional**: the defaults work |
| Publishable key | **Conditional**: required only if you show the instalment widget |
| Amount limits, widget switches and placement selectors, debug log, sort order, *Test connection* | **Optional** |

## Install

The extension is **not yet on the OpenCart Marketplace**, and there is no prebuilt release. Build
it from your copy of this repository.

The extension has two parts, and they go to two places:

- `upload/extension/qasimha/` (admin and storefront code, widget) is installed by the OpenCart
  installer into `extension/qasimha/`.
- `upload/system/library/qasimha/` (the library and the PHP SDK) must be at
  `system/library/qasimha/` under the store root, where the extension loads it from
  (`DIR_SYSTEM . 'library/qasimha/bootstrap.php'`). The OpenCart 4 installer places every file of
  an `.ocmod.zip` under `extension/<zip name>/`, so this part is copied by hand.

### 1. Build the library

The quickest way is the script, which also works in a clone of this repository on its own:

```sh
git clone https://dev.azure.com/SmartAppHolding/Qasimha/_git/sparkhorizon.qasimha.php-sdk ../sparkhorizon.qasimha.php-sdk
sh bin/build-zip.sh
```

It takes the PHP SDK from the clone next to this one, or from the folder in `QASIMHA_PHP_SDK_DIR`,
and writes both packages of steps 1 and 2 to `build/`. To build by hand instead:

You need Composer 2 (or Docker). Run Composer in a complete copy of this repository: the library's
`composer.json` takes the SDK from `sdks/php` at the repository root (a path repository) and
copies it into `vendor/`.

```sh
cd plugins/opencart/upload/system/library/qasimha
composer install --no-dev --optimize-autoloader
# without local PHP/Composer, from plugins/opencart:
# docker run --rm -v "$PWD/../..":/work -w /work/plugins/opencart/upload/system/library/qasimha \
#   composer:2 composer install --no-dev --optimize-autoloader
```

### 2. Build the extension zip

The zip must be named `qasimha.ocmod.zip` (OpenCart takes the extension code from the file name,
and the extension's routes use `qasimha`), with `install.json`, `admin/` and `catalog/` at its
top level:

```sh
cd plugins/opencart
STAGE="$(mktemp -d)"
cp install.json "$STAGE/"
cp -R upload/extension/qasimha/admin upload/extension/qasimha/catalog "$STAGE/"
(cd "$STAGE" && zip -qr qasimha.ocmod.zip install.json admin catalog)
echo "$STAGE/qasimha.ocmod.zip"
```

### 3. Install in OpenCart

1. Copy `upload/system/library/qasimha/` (with its `vendor/`) to `system/library/qasimha/` under
   the store root, by FTP/SFTP or your deployment tool.
2. In the admin, open **Extensions → Installer**, upload `qasimha.ocmod.zip`, then press
   **Install** on the row that appears.
3. Open **Extensions → Extensions**, choose the type **Payments**, find **Qasimha** and press
   **Install**. This creates the tables `oc_qasimha_order` and `oc_qasimha_webhook_event` and
   registers the two storefront events for the widget.
4. Press **Edit** and fill in the [settings](#settings).

These steps follow the OpenCart 4.0.2.x installer and have not yet been run on a live OpenCart
store; check them on a staging store first.

Uninstalling from the Payments list removes the events and the webhook table and keeps
`oc_qasimha_order`, so the Qasimha order id of every past order stays with the store.

If the store's Arabic language uses a directory other than `ar` (for example `ar-sa`), copy
`extension/qasimha/admin/language/ar` and `extension/qasimha/catalog/language/ar` to that name.

## Settings

**Extensions → Extensions → Payments → Qasimha → Edit**.

| Tab | Setting | Required | Default | Notes |
|---|---|---|---|---|
| General | Status | **Required** | Off | Enables the payment method. |
| General | Environment | **Required** (default *Sandbox*) | Sandbox | *Sandbox* uses the sandbox secret key and never moves money; *Production* uses the production secret key. Change it only to go live. |
| API keys | Sandbox secret key / Production secret key | **Conditional**: required for the selected *Environment* | Empty | `sk_test_…` / `sk_live_…`, scope `orders:write`. Shown masked (`sk_live_…AbCd`) after saving; leave the field empty to keep the stored key. A key from the other environment is refused, and so is a save with *Status* on and no key for the selected environment. |
| API keys | Webhook secret | **Recommended** | Empty | The signing secret (`whsec_…`) the Merchant Portal shows for that webhook. Deliveries without a valid signature are rejected. Empty: payments still work; webhook deliveries are answered `503`. |
| API keys | Publishable key | **Conditional**: required when you show the instalment widget | Empty | `pk_test_…` or `pk_live_…`. The only key that reaches the browser; it powers the widget. |
| API keys | Webhook URL | Read-only, nothing to enter | The store's webhook URL | Register it in the Merchant Portal. |
| API keys | Test connection | **Optional** | — | Calls the API with the keys in the form (saved or not) and reports the environment and the order count. |
| General | Minimum / Maximum total | **Optional** | `0` (no limit) | Qasimha is offered only when the cart total in riyals is inside the range. `0` means no limit; the platform's own limits still apply. |
| General | Debug log | **Optional** | Off | Writes each step to `storage/logs/qasimha.log`. See [Logging](#logging). |
| General | Sort order | **Optional** | Empty | Position in the payment-method list. |
| Order statuses | six mappings | **Optional** | See [Order statuses](#order-statuses) | The defaults work; change them only to fit your workflow. |
| Widget | Show on product pages / Show on the cart page | **Optional** | Off | See [Widget](#widget). Needs the publishable key. |
| Widget | Product page placement / Cart page placement | **Optional** | See [Widget](#widget) | CSS selectors the widget is placed after. |

Every save and every button on this page checks the admin `user_token` and the `modify`
permission on `extension/qasimha/payment/qasimha`.

### Environments and keys

| Keys | Environment | API host |
|---|---|---|
| `sk_test_…` / `pk_test_…` | Sandbox (no real money) | `https://api-uat.qasimha.com` |
| `sk_live_…` / `pk_live_…` | Production | `https://api.qasimha.com` |

The SDK picks the host from the key; there is no host setting. Get the keys in the Qasimha
Merchant Portal for that environment: **Settings → API Keys** (create a *secret* key with the
`orders:write` scope, and a *publishable* key if you show the widget; a new key is shown once). See [Configuration](../../docs/configuration.md) for
the portal of each environment.

### Return URLs

Nothing to configure. For each payment the extension sends Qasimha its own return URLs,
`index.php?route=extension/qasimha/payment/qasimha.callback` (success and failure) and
`…qasimha.cancel`, with the order id and a one-time token. See [How an order flows](#how-an-order-flows).

### Switching to production

Steps are **Required** unless marked.

1. In the production Merchant Portal create an `sk_live_` secret key (and a `pk_live_` publishable
   key if you show the widget).
2. On the *API keys* tab enter *Production secret key* and *Publishable key*.
3. (Recommended) Register the webhook URL in the production Merchant Portal and replace *Webhook secret* with
   the production `whsec_…` secret.
4. On the *General* tab set *Environment* to *Production*, save, and press *Test connection*.
5. (Recommended) Place one small real order, fulfil it and refund it from the Qasimha tab of the order page.

## Order statuses

| Mapping | Default | When |
|---|---|---|
| Awaiting checkout | Pending | The checkout session was created and the shopper was sent to Qasimha. |
| Payment confirmed | Processing | The order was re-read from Qasimha and is `Confirmed` with the same reference and total. |
| Fulfilled | Shipped | After **Fulfil in Qasimha** on the order page. |
| Fully refunded | Refunded | A refund (from the order page or reported by webhook) brings the refunded amount to the order total. Partial refunds add a history comment and keep the status. |
| Voided | Voided | Qasimha reports the order voided or cancelled. |
| Declined | Denied | Qasimha declined the order, at session creation, on return or by webhook. Only applied while the order is still awaiting checkout. |

The extension never moves an order backwards: a paid order is not returned to pending by a later
webhook, and a status is set once.

## Webhook

Register `https://<store>/index.php?route=extension/qasimha/payment/qasimha.webhook` (the
read-only *Webhook URL* on the *API keys* tab) in the Merchant Portal, **Settings → Webhooks**,
and paste the signing secret (`whsec_…`, shown once) into *Webhook secret*. The endpoint:

- reads the raw request body and the `X-Qasimha-*` headers and verifies the HMAC signature (both
  the `sha256=` and the `t=…,v1=…` formats, 5-minute tolerance, secret rotation);
- de-duplicates on the event id (`oc_qasimha_webhook_event`), so a redelivery is acknowledged
  without being applied twice;
- finds the store order by the reference in the event, re-reads the order from Qasimha and applies
  the same rule as the return route: `Confirmed` + reference + total → payment confirmed;
  `order.reversed` / `order.refunded` → refund comment (and the refunded status when fully
  refunded); `order.voided` / `order.cancelled` → voided; `order.declined` → declined;
- answers `200` with `{"received":true,"action":…}`, `400` on a bad signature or body, `503` when
  no secret is configured, `500` when the order could not be re-read (Qasimha retries).

Nothing in the event body is trusted on its own: the body only says which order to look at.

## Order page

Sales → Orders → an order paid with Qasimha shows a **Qasimha** tab with the Qasimha order id,
the reference sent, the environment and the last known status, and three actions:

- **Check status** — re-reads the order and shows captured, refunded and refundable amounts.
- **Fulfil in Qasimha** — `POST /merchant/orders/{id}/fulfill` for the whole order, once. The
  order moves to the *Fulfilled* status with a history comment. Qasimha needs this call to
  release settlement.
- **Refund via Qasimha** — amount and optional reason; `POST /merchant/orders/{id}/refund`. The
  history is updated only when Qasimha accepts the refund; a refund above the refundable amount
  shows Qasimha's `AMOUNT_EXCEEDED` message as is.

Amounts in admin text are formatted with the store's currency formatter.

## Widget

With a publishable key set, the extension can place the Qasimha instalment summary
(`<qasimha-widget type="summary" amount="…">`) on product pages (under the price) and on the cart
page (under the totals), and shows the "pay in instalments with Qasimha" card at checkout. The
widget script is bundled (`extension/qasimha/catalog/view/javascript/qasimha-widget.js`) and
loaded only on those pages; it makes a single request to the Qasimha API with the publishable key
and renders the plans Qasimha returns with the riyal symbol to the left of the number, in Arabic
or English following the store language. It never computes an instalment itself and renders
nothing when the amount is outside the merchant's plans.

Placement is a list of CSS selectors tried left to right, separated by `||`; the element is
inserted after the first match. The defaults fit the OpenCart 4 default theme:

- product page: `#content h2 || .product-price || .price`
- cart page: `#checkout-total || #content .table:last-of-type`

The widget is only injected when the shopper's currency is SAR. Content Security Policy needs
`connect-src` for the API host of the key's environment; the script is same-origin.

## How an order flows

1. **Confirm.** The shopper presses "Continue to Qasimha". The extension builds the checkout
   session from the order: every product as a line (`referenceId` = order product id, SKU or model,
   quantity, unit price and line total excluding tax, `physical` or `digital` by the product's
   shipping flag), tax and shipping from the order totals, coupons, vouchers, rewards and store
   credit as the discount, any other positive total (handling, low-order fee) as a digital line.
   Amounts are converted to riyals and computed in halalas, so `Σ lines + tax + shipping − discount`
   equals the order total exactly; a rounding residue of a few halalas goes to the tax amount, a
   larger difference refuses the request. The consumer is the order's name, phone and e-mail; the
   shipping address (or the payment address when nothing ships) is required by Qasimha. The order
   gets the *Awaiting checkout* status and the shopper is redirected to `paymentUrl`.
2. **Reference.** The reference sent is the OpenCart order id; if the shopper cancels and places
   the same order again the next attempt is `<id>-2`, `<id>-3`, … and the abandoned Qasimha order
   is cancelled. A duplicate reference (double click) sends the shopper to the existing session.
3. **Return.** Qasimha sends the shopper to
   `index.php?route=extension/qasimha/payment/qasimha.callback&order_id=<id>&token=<32 hex>`
   (success and failure) or `…qasimha.cancel` (cancel), appending `orderId`, `orderReferenceId`
   and `status`. The callback checks the token against the stored one, re-reads the order with
   `GET /merchant/orders/{id}` and marks the order paid only when it is `Confirmed` with the same
   reference and total; then it shows the store's success page. Anything else shows OpenCart's
   payment-failed page and leaves the order awaiting checkout (or declined, when Qasimha declined
   it). The cancel route cancels the Qasimha order and returns the shopper to the cart.
4. **Decline.** Whether at session creation, on return or by webhook, the shopper sees one
   line — "Your Qasimha payment was not completed. Please choose another payment method." — and
   never a reason.
5. **Webhook**, **fulfil**, **refund** as above.

## Logging

`storage/logs/qasimha.log` receives warnings and errors always, and every step when *Debug log*
is on. Lines carry order ids, Qasimha order ids, references, statuses, event ids and error codes.
Secret keys, the webhook secret and consumer data are never written; any key-shaped string is
masked (`sk_live_…AbCd`) before a line is written.

## Development

Tests run in Docker from `plugins/opencart`; the mount is the repository root so the SDK path
repository resolves:

```sh
docker run --rm -v "$PWD/../..":/work -w /work/plugins/opencart/upload/system/library/qasimha \
  composer:2 composer install
docker run --rm -v "$PWD/../..":/work -w /work/plugins/opencart php:8.2-cli \
  php upload/system/library/qasimha/vendor/bin/phpunit
docker run --rm -v "$PWD/../..":/work -w /work/plugins/opencart php:8.2-cli \
  php upload/system/library/qasimha/vendor/bin/phpcs
```

Run `composer install --no-dev` again before building the extension, so no development
dependencies reach the store.

Layout:

```
install.json
upload/extension/qasimha/admin/…       settings page, order tab, admin model (install / uninstall)
upload/extension/qasimha/catalog/…     payment method, confirm / callback / cancel / webhook, widget events
upload/system/library/qasimha/src/     framework-independent classes (tested):
    SessionRequestBuilder              store order → createSession body, basket identities to the halala
    OrderOutcomeRule                   Confirmed + reference + total → paid
    WebhookProcessor                   verify, de-duplicate, re-read, decide
    ReturnUrlBuilder                   the three return URLs and their parsing
    ClientFactory, Settings, Logger, WidgetSnippet
upload/system/library/qasimha/vendor/  qasimha/sdk and its PSR interfaces (built, not committed)
tests/                                 PHPUnit 10
```

The OpenCart controllers follow OpenCart's own coding style; the library follows PSR-12.

## Support

Merchant support and integration questions: through the Merchant Portal. Report vulnerabilities
privately to Qasimha Integration Support (customercare@qasimha.com, see `../../SECURITY.md`); do not open a public issue.

Licence: MIT.
