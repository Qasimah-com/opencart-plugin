# Changelog

All notable changes to the Qasimha OpenCart extension are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the extension follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-09-25

### Added

- Payment method "Qasimha - pay in instalments" for OpenCart 4.0.2 and later, redirecting the
  shopper to the Qasimha hosted checkout and returning them to the store.
- Checkout session built from the store order with the line items, tax, shipping and coupon so the
  platform's basket identities hold to the halala; the consumer and shipping address from the
  order; success, failure and cancel return URLs carrying the store order id and a per-attempt
  token.
- Return route that marks the order paid only after re-reading the order from Qasimha and finding
  it `Confirmed` with the same reference and total; anything else leaves the order pending and
  shows the payment-failed page.
- Signed webhook endpoint with event de-duplication; refunds made in Qasimha are recorded in the
  order history, voids move the order to the voided status.
- Admin settings: environment, sandbox and production secret keys (masked after save),
  publishable key, webhook secret and URL, order status mapping, minimum and maximum total, widget
  placement, debug log, "Test connection".
- Order page tab with "Fulfil in Qasimha", "Refund via Qasimha" and "Check status".
- Instalment summary widget on product and cart pages and the card snippet at checkout, powered by
  the bundled `qasimha-widget.js`.
- English and Arabic admin and storefront copy.
