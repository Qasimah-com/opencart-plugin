# OpenCart marketplace review checklist

Working record for the marketplace listing of `qasimha/opencart`. Tick each item with the evidence
before a release is submitted; the reviewer sees the same list.

## Listing

- [ ] Extension name, one-line description and long description (English and Arabic) written for
      merchants: what the shopper sees, what the merchant configures, which OpenCart versions.
- [ ] Category: Payment Gateways. Compatibility: OpenCart 4.0.2.0 and later. PHP 8.1+.
- [ ] Screenshots (the set recorded on a disposable 4.0.2.3 store with a sandbox key):
  1. Extensions → Payments list with Qasimha installed
  2. Settings, General tab
  3. Settings, API keys tab with a masked key and a green "Test connection" result
  4. Settings, Order statuses tab
  5. Product page with the instalment summary under the price (Arabic and English)
  6. Checkout with the Qasimha method selected and the card snippet
  7. Hosted checkout page the shopper is redirected to
  8. Order history after the return: pending → confirmed
  9. Order page, Qasimha tab, after "Fulfil in Qasimha"
  10. Order history after a refund via the Qasimha tab
- [ ] Support contact and documentation link (this README).
- [ ] Licence: MIT, `LICENSE` in the package.
- [ ] Version in `install.json`, `CHANGELOG.md` and `Qasimha\OpenCart\Version::PLUGIN` agree.

## Package

- [ ] `qasimha.ocmod.zip` built as in README "Install" from a clean copy; only `install.json`,
      `admin/` and `catalog/` at the root, so the OpenCart 4 installer places them in
      `extension/qasimha/`.
- [ ] The library (`system/library/qasimha`, with the SDK in `vendor/`) reaches the store root:
      the installer does not place files outside `extension/<code>/`. Decide how the listed
      package delivers it (load it from `DIR_EXTENSION . 'qasimha/system/library/'` instead, or
      document the manual copy).
- [ ] No `vendor/` from development (`--no-dev` install; the SDK's own `vendor`, `tests` and lock
      pruned).
- [ ] `php -l` clean on every file; PSR-12 clean on `system/library/qasimha/src`.
- [ ] Installs through Extensions → Installer on 4.0.2.0, 4.0.2.3 and the latest 4.x without
      warnings; "Install" on the Payments list creates the two tables and the two events;
      uninstall removes the events and the webhook table and keeps the order mapping.
- [ ] No core file is modified; no OCMOD XML; everything is an event or an extension route.
- [ ] Assets served from `extension/qasimha/catalog/view/javascript/` only.

## Security (per `../../SECURITY.md`)

- [ ] Secret keys stored in `oc_setting` and shown masked; never in the log, in a template or in
      a JSON answer.
- [ ] Every admin action (`save`, `test`, `fulfill`, `refund`, `status`) checks the `user_token`
      and `modify` permission on `extension/qasimha/payment/qasimha`.
- [ ] Return route changes an order only after `orders()->get()` confirms it; the token in the URL
      is compared with `hash_equals`.
- [ ] Webhook verifies the HMAC signature (both formats, 5-minute tolerance, rotation), de-duplicates
      on the event id, re-reads the order, and answers 400 on a bad signature.
- [ ] Storefront pages receive only the publishable key; the widget makes one CORS request to the
      API host and nothing else.
- [ ] Debug log holds ids, statuses and codes: no keys, no names, phones, emails or addresses.
- [ ] Only `api.qasimha.com` and `api-uat.qasimha.com` appear as hosts in the code.
- [ ] `composer audit` on the library dependencies is clean at release time.

## Behaviour

- [ ] Decline at session creation, at return and by webhook shows the shopper one neutral line
      and never a reason.
- [ ] Money on the storefront is rendered by the widget with the riyal symbol left of the number;
      admin text uses `currency->format()`.
- [ ] Duplicate reference on a double click sends the shopper to the existing session.
- [ ] Re-placing an order after a cancel uses a fresh reference (`<order id>-2`, `-3`, …) and
      cancels the abandoned Qasimha order.
- [ ] Fulfil is refused the second time; a refund above the refundable amount shows the API's
      `AMOUNT_EXCEEDED` message verbatim.

## Sandbox run

- [ ] Docker compose for a disposable store in `dev/` (not written yet), sandbox key from the Merchant
      Portal, one full order: place, pay on the hosted page, return, webhook received, fulfil,
      partial refund, full refund. Record the store log excerpt (with the debug log on) beside the
      screenshots.
