# Changelog

## Unreleased

### Upgrade notes

- **Shopware 6.7.1 or newer is required.** `shopware/core` is now `~6.7.1` (was `~6.6 || ~6.7`).
  `CheckoutPlaceOrderExtension` and `OrderEntity::getPrimaryOrderTransaction()` exist only since
  6.7.1.0; on 6.6 the consent subscriber referenced a class that does not exist.
- **The gateway consent is validated on the server for orders placed by the customer.** When the
  payment method's `ConsentProvider` returns a consent with `requiresAcceptance: true` (the
  default; Tpay returns it for BLIK, transfer, card and paywall), an order without the `consent`
  field is rejected: `POST /store-api/checkout/order` and `POST /store-api/cr/payment/blik` answer
  400 `FRAMEWORK__CONSTRAINT_VIOLATION` with pointer `/consent`, the storefront confirm shows the
  violation on the confirm page. Headless clients must send `consent`; the BLIK route also
  validates `tos` like the core checkout (it was hard-coded to `true`). Themes that override the
  confirm page must keep `@CrehlerPaymentBundle/storefront/component/consent/index.html.twig`.
  Only contexts with `SalesChannelApiSource` are checked; orders created through the admin proxy
  (`AdminSalesChannelApiSource`) or under another source (e.g. `SystemSource`) are not. Every
  context built by `SalesChannelContextFactory` has `SalesChannelApiSource`, also in background
  code (messenger, scheduled tasks), so such code placing an order with these methods must pass
  `consent`.
- **Logging moved to its own channel.** Channel `payment_bundle` is now `crehler_payment_bundle`
  (service `monolog.logger.crehler_payment_bundle`), the file
  `var/log/payment_bundle_<env>.log` is now `var/log/crehler/payment_bundle.log`, level `notice`
  is now `info` and `max_files` 7 is now 14. Log collectors and plugins wiring
  `monolog.logger.payment_bundle` need updating. `info` entries log ids, states, counts and the card
  brand and last digits; no card tokens, BLIK codes or gateway payloads.
- **A late gateway confirmation after a reopen is logged as `warning`** ("Reopened transaction to
  honor gateway-confirmed payment"), so it can be alerted on: the customer may have paid a second
  transaction in the meantime.
- **`DELETE /store-api/cr/payment/saved-card/{id}` returns standard Shopware errors** instead of
  `{"error": ...}`: `CHECKOUT__CUSTOMER_NOT_LOGGED_IN` (403) and
  `CREHLER_PAYMENT__SAVED_CARD_NOT_FOUND` (404), and 204 without a body on success.
- **`POST /store-api/cr/payment/blik` passes every scalar request field except `blikCode` and
  `hash` to the order validation and placement**, as the core checkout does, instead of a fixed
  list of six. A field another plugin adds to `order.create` validation can now be sent by headless
  clients; the storefront BLIK form still sends only the six confirm fields.

### Fixed — cart 500 for Shopware 6.7 product bundles with a promotion (MOD-642)

`CartChanger` no longer fails with `recalculateCrehlerPrice(): Argument #1 must be of type
CrehlerLineItemPrice, null given` when a promotion applies to a line item whose children were not
priced in the first pass, e.g. the `discount` child that SwagCommercial ProductBundles adds to a
grouped bundle item. The promotion share is spread only over children that carry
`CrehlerLineItemPrice`, and the penny correction now goes to the last of those children.

### Changed

- **Informational consent: one line + "Read more" modal (WT-1030).** A consent with
  `requiresAcceptance: false` (e.g. a GDPR data-processing notice) was a collapsed `<details>`
  block. It is now the notice's title in one line with a "Read more" link opening the full text
  in a Bootstrap modal — how PayNow's own plugins present the notice. Required-acceptance
  consents (checkbox) are unchanged. New snippet `payment.consent.readMore` (pl-PL, en-GB).

### Fixed

- **BLIK retry copied the wrong transaction (EX-849).** `createRetryTransactionForOrder()` took the
  order's most recent transaction as the template. When another transaction was booked after the
  gateway one — a part of the order already settled by other means, e.g. a credit limit — the retry
  copied that one: the new transaction went to a handler that never reaches the gateway, failed, and
  became the order's primary. The template is now the order's primary transaction, falling back to
  the most recent one for orders without a primary.
- **Return and notification URLs lost the sales channel's path prefix (WT-1029).** Shopware's
  storefront router adds the domain's base URL (`/en`, `/pl`) only to routes named `frontend.*`,
  `widgets.*` or `payment.*`; the bundle's routes were named `crehler.bundle.payment.*`. In a shop
  whose every sales channel domain has a path suffix the customer came back from the gateway to
  `https://shop/payment/return/…`, which matches no domain — "sales channel not found" instead of
  the order confirmation. Routes renamed to `frontend.cr.payment.return` /
  `frontend.cr.payment.notification`; the URL paths are unchanged.

### Added

- **`{{ orderId }}` and `{{ orderIds }}` tokens in the transaction description.** Integrations that
  read the DAL key orders by their `_uniqueIdentifier`, which gateways never saw because the
  description only carried the order number — leaving no shared key between a payment and the
  order it belongs to. `{{ orderIds }}` resolves to that same single id until a plugin extends it
  into a list of related orders.

  **Strictly opt-in — the default description is unchanged.** The field's `defaultValue` and the
  renderer's fallback both stay `{{ orderNumber }}`, and the defaults installer never overwrites a
  value an operator already set, so no shop starts sending an order id to its gateway until someone
  puts the token into the template.
- **`TransactionDescriptionTokensEvent`** — extension point letting a plugin overwrite the resolved
  tokens. The bundle only knows a single order; a wider grouping (split deliveries, for example) is
  owned by the plugin implementing it. Listeners should guard on `usesToken()` so a token the
  template never mentions costs nothing.
- **Payment-confirmation waiting time is configurable again.** How long the storefront
  polls for the gateway confirmation before it stops and offers to change the payment
  method was hardcoded at 120 s in two places. It is now the shared
  `{PluginName}.config.crPaymentWaitingTime` field (seconds, default 120, range 30–900)
  on the "Ustawienia wyświetlania" card, so it appears in every provider plugin without
  a change on their side. Read it through `PaymentBundleConfigService::getWaitingTimeMs()`,
  which resolves the owning plugin, applies the range and returns milliseconds.
  This is a new config field, so it needs a **minor** release.

### Fixed

- **The gateway details panel asked every gateway about the wrong sales channel.** All four
  providers open `getDetails()` with `$orderTransaction->getOrder()?->getSalesChannelId()`,
  and `GatewayPaymentDetailsController` never loaded that relation — the DAL populates a
  transaction's `orderId` but not the inverse association, so the call has read `null` since
  the endpoint was written on 2026-06-18. Shops configured globally never noticed, because
  the config service falls back to the global value; a shop with per-sales-channel gateway
  credentials would have been asked about the wrong merchant, or the wrong environment, and
  told there was no transaction for an order that is paid. The controller now hands each
  transaction the order it already holds, rather than adding a `transactions.order`
  association that would re-read the same order once per transaction.

- **The rendered description can no longer exceed the gateway's limit.** `render()` accepts an
  optional `$maxLengthBytes`; over-long output is cut with `mb_strcut()` and logged as a warning.
  Gateways validate this field with `strlen()`, so the limit counts bytes — Polish characters cost
  two of them. Previously a long template configured in the admin made the gateway reject every
  transaction on the sales channel.
- **Stray separators are stripped with a Unicode-aware pattern.** The separator set contains
  multibyte characters (en dash, em dash, middle dot), and `trim()` matches its charlist byte by
  byte — so a description ending in an unrelated multibyte character lost its last byte and reached
  the gateway as malformed UTF-8.

## 6.0.2

### Changed

- **Transition page no longer hardcodes provider logos / asset packages.** The payment
  transition page now exposes an overridable `cr_payment_transition_provider_logo` Twig
  block (default: a generic card icon). Each provider plugin renders its own logo from
  **its own** asset package by overriding the block — removing the bundle's coupling to
  provider plugin/bundle names, which broke the transition page after a provider plugin
  was renamed. Providers that ship such an override require `crehler/payment-bundle: >=6.0.2`.

## 6.0.1

### Changed

- **`CheckPaymentService` now treats the local transaction state as the source of
  truth.** The payment status is resolved from the Shopware order transaction first;
  the gateway is queried **only** on the final "reconcile" poll (after the storefront's
  wait window) when the transaction is still not `paid` locally — instead of on every poll.

### Added

- **`PaymentStatus::paidNotBooked()`** — new state for "paid at the gateway but not
  booked in the shop". When the wait window elapses and the gateway confirms payment
  while Shopware has not booked it, the storefront shows a "contact support" message
  instead of a generic timeout.
  - New `CheckPaymentStatusRequest::$reconcile` flag and `CheckPaymentStatusStruct::$mismatch`
    field on `POST /store-api/cr/payment/check`.
  - The `cr-check-payment-status` storefront poller sends `reconcile` after the wait
    window and renders the message; snippets `payment.checkPayment.mismatchText` /
    `mismatchSubtitle` (pl/en).
- **Compiled storefront assets are now shipped in the package** (like the admin build),
  so install / production is `composer install` + `assets:install` + `theme:compile`
  with **no Node** on the server. Storefront chunks use deterministic names
  (`webpackChunkName`), so the build is reproducible.

## 6.0.0

Major release consolidating duplicated provider logic into the shared bundle.
New base classes and services — providers now implement only gateway-specific
pieces. Plugins must require `crehler/payment-bundle: ^6.0`.

### Added

- `AbstractPaymentMethodHandler::payViaBlikAuthorize()` — shared layer-zero BLIK pay() flow.
- `AbstractPaymentMethodHandler::buildPaymentUrls()` / `persistGatewayPaymentId()` helpers.
  The base handler constructor now also requires `OrderTransactionRepositoryInterface`.
- `AbstractPaymentNotificationSubscriber` + `TransactionStateApplier` + `TransactionStateTransition`
  enum — providers implement only `supports()`/`verify()`/`resolveOrderTransaction()`/`mapStatus()`.
- `AbstractGatewayClientFactory` (+ `GatewayConfigurationException`) — shared credential/sandbox reading.
- `AbstractPaymentSubMethodProvider` (+ `RawSubMethod`) — shared min/max filtering and mapping.
- `PaymentRequestDtoFactory::reconcileItemsTotal()` — shared item-total reconciliation.
- Shared `StoredCard` entity (`crehler_payment_stored_card`) + `StoredCardService` with migration
  copying legacy `crehler_tpay_saved_card` and `paynow_customer_card_token` rows.
- Shared `cr-saved-card-selector` storefront plugin.
- `Domain\Constant\PaymentCustomFields::GATEWAY_PAYMENT_ID`.