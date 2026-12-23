# API reference — v1

Base URL: `https://<domain>/api/v1` · JSON only · UTF-8 · amounts in **minor units (cents)**, strict integers ·
timestamps ISO 8601 (UTC) · IDs UUID.

Routes: `backend/routes/api.php`. Resource shapes: `backend/app/Http/Resources/*`, mirrored field by field in
`dashboard/src/lib/api/types.ts`.

## Concepts

- **Voucher** — the account that holds a balance. `kind` is `card` or `digital`; `status` is `active`, `blocked` or
  `expired`. An *empty* voucher is an `active` voucher with `balance` 0 (there is no separate status).
  `voucher_number` is an internal 16-digit number for staff and support. It is never printed on a voucher and is
  never accepted as a credential.
- **Medium** — how a voucher is presented. Today the only medium is the **printable QR** of a digital voucher
  (`GCPV1.` + 43 base64url characters = a 256-bit random secret). The server stores only its SHA-256 hash; the
  payload is returned once, in the response of the sale.
- **Presentment** — proof that a voucher's medium is here, now. Every debit consumes one. Single use, valid 60
  seconds, bound to restaurant, voucher, purpose, user and device.
- **Payment** — how a sale or reload was paid: `cash`, `card_terminal`, `bank_transfer`, `complimentary`.
- **Ledger** — `voucher_transactions` (`issue`, `redemption`, `reload`, `reversal`). Ledger, payments and audit log
  are append-only and hash-chained.

## Authentication

### Browser (dashboard, web till) — Sanctum SPA cookies

```http
GET  /sanctum/csrf-cookie                     → sets the XSRF-TOKEN cookie
POST /api/v1/auth/login                       header X-XSRF-TOKEN: <cookie value>
     {"email":"…","password":"…","remember":false}
```

The session cookie is `httpOnly`, `Secure`, `SameSite=Lax`. Every state-changing request sends `X-XSRF-TOKEN`.
Requests must come from a host in `SANCTUM_STATEFUL_DOMAINS`. A session is pinned to the `X-Device-Id` it first
sent; another id on the same session cookie signs the session out (`401`). A session restored from a "remember me"
cookie is accepted only on an active device this person has used before; otherwise `401` and a new sign-in.

### Integrations (POS, accounting) — API tokens

An owner creates a token under **Settings → API** and sends it as `Authorization: Bearer gcp_…`. A token acts as the
user who created it, restricted to the abilities chosen (only `vouchers.redeem`, `vouchers.view`, `vouchers.export`, `transactions.view`, `transactions.export`, and only those the user has), expires after at
most `API_TOKEN_MAX_DAYS` and can be revoked at any time. Platform administrators cannot create or use tokens.

### Native waiter app (GiftCard Waiter) — device-bound tokens

Every app sign-in needs the 6-digit code from the e-mail (decision 2026-10-06):

```http
POST /api/v1/auth/token
     {"email":"…","password":"…","device_id":"<16–64 chars [A-Za-z0-9-]>","device_name":"Pixel 7","platform":"android"|"ios"}
→ 202 {"data": {"code_required": true, "login": "<uuid>", "email": "a•••@example.com", "expires_in": 600}}

POST /api/v1/auth/token/code
     {"login":"<uuid>","code":"123456","device_id":"<the same>","device_name":"Pixel 7","platform":"android"|"ios"}
→ 201 {"data": {"token": "gcp_…", "expires_at": "…", "user": SessionUser}}
→ 422 LOGIN_CODE_REJECTED, context.reason: wrong | expired | locked

POST /api/v1/auth/token/code/resend   {"login":"<uuid>"}
→ 200 | 422 LOGIN_CODE_REJECTED, context.reason: wait | expired
```

The code works only for the phone (`device_id`) that asked for it, never in the dashboard, once, for 10 minutes
and 5 tries; 15 wrong codes of one person within an hour lock the account for 60 minutes (alert
`auth.code_guessing`). The token is bound to the app version in the `User-Agent` (`GiftCardWaiter/<x.y.z> …`):
another version gets `401 APP_UPDATED` and the token is revoked, so every app update signs in again.

Send the token as `Authorization: Bearer …` together with the same `X-Device-Id`. The token:

- has the ability `vouchers.redeem`; for people with `vouchers.sell` (owners, managers, and whoever the owner allowed) also `vouchers.sell`; for
  roles with `loyalty.stamp` (waiters, managers, owners) also `loyalty.stamp` (decision 2026-12-17). The role is
  checked on every request as well, and once a day, when the token is renewed, its abilities follow the role. The
  Loyalty module is checked on every request (`403 MODULE_DISABLED`), and `modules` in the profile tells the app
  what to show;
- reaches only these method and path pairs (`EnforceDeviceToken`); anything else answers `403 FORBIDDEN`:

  | Method | Path |
  |---|---|
  | GET | `/auth/me` |
  | POST | `/auth/logout` |
  | GET | `/devices/current` |
  | PUT | `/auth/language` (`{locale: de\|en\|bs}`; the rest of the profile is not reachable) |
  | GET | `/restaurant/logo` |
  | POST | `/presentments` |
  | POST | `/vouchers/{voucher}/redemptions` |
  | GET | `/vouchers/{voucher}/redemptions/{idempotencyKey}` |
  | POST | `/vouchers` (sale; needs `vouchers.sell`) |
  | POST | `/presentments/cards`, `/presentments/cards/{authentication}` |
  | POST | `/loyalty/scan`, `/loyalty/earn`, `/loyalty/redeem` (loyalty cards at the till; needs `loyalty.stamp`) |
  | POST | `/loyalty/one-card/top-up` (needs `vouchers.reload`), `/loyalty/one-card/pay`, `/loyalty/one-card/add-voucher` (one card for everything; need `vouchers.redeem`) |
  | GET | `/admin/station/batches` (station) |
  | POST | `/admin/card-batches/{batch}/personalizations`, `/admin/personalizations/{id}` (station) |

- works only with the `X-Device-Id` it was issued for (another id → `401 UNAUTHENTICATED`);
- stops at once when the device is revoked under **Devices** (`403 DEVICE_REVOKED`) and works again when it is
  restored;
- expires after `DEVICE_TOKEN_DAYS` (30) without use and is renewed while the phone is used;
- is replaced when the same person signs in again on the same phone; `POST /auth/logout` revokes it; a password
  reset or change revokes it.

Sign-in has the same lockout, rate limit and account checks as `/auth/login`. A deactivated account gets
`401 ACCOUNT_DEACTIVATED` here and on every later request with its token. Roles without `vouchers.redeem` get
`403 FORBIDDEN`. Platform staff get a **station token** instead: ability `platform.cards.personalize` only, bound to
a platform device (no restaurant), reaching only the station paths; the profile has `restaurant: null`. It is the
only token a platform administrator can use (audit S2). Device tokens are not listed under Settings → API; platform administrators
see them under `/admin/api-tokens` (`kind: device`).

### Sign-in failures

A wrong password, an unknown address and a temporarily locked account all answer the same
`422 VALIDATION_FAILED` with the same message on `email`. The password is always hashed, so the timing is the same
too. After `LOGIN_LOCKOUT_THRESHOLD` (10) consecutive failures the account is locked for `LOGIN_LOCKOUT_MINUTES`
(15).

## Common headers

| Header | Direction | Meaning |
|---|---|---|
| `Idempotency-Key` | request | **Required** for `POST /vouchers`, `POST /vouchers/{id}/redemptions`, `POST /vouchers/{id}/reloads` and `POST /vouchers/{id}/refund` (8–96 characters `[A-Za-z0-9-_.]`). Use a UUID per logical attempt. A retry with the same key returns the original result (`"replayed": true`, HTTP 200) instead of booking twice; the same key for a different request → `409 IDEMPOTENCY_CONFLICT`. A key that should be looked up with `GET /vouchers/{id}/redemptions/{key}` must match `[A-Za-z0-9_-]{16,100}` (a UUID does). |
| `X-Device-Id` | request | Stable random id of the terminal (16–64 characters `[A-Za-z0-9-]`). Registers the device in the restaurant; a revoked device gets `403 DEVICE_REVOKED`. Required with a device token. |
| `X-Request-Id` | both | Correlation id (8–64 characters; echoed, generated if absent). Stored in the audit log. |
| `Retry-After` | response | On `429` from a rate limiter. |

## Errors

```json
{ "message": "The voucher balance is insufficient for this amount.",
  "code": "INSUFFICIENT_BALANCE",
  "context": { "balance": 3150, "requested": 3151 } }
```

`context` is present only when it has content.

| HTTP | `code` | When |
|---|---|---|
| 400 | `IDEMPOTENCY_KEY_REQUIRED` | Missing or malformed `Idempotency-Key` |
| 401 | `UNAUTHENTICATED` | No or expired session or token; device token with another `X-Device-Id`; session used from another device |
| 401 | `ACCOUNT_DEACTIVATED` | Waiter app sign-in and every request with a device token of a deactivated account |
| 403 | `FORBIDDEN` | Missing permission, or a device token outside its allowed requests |
| 403 | `TENANT_NOT_RESOLVED` | Restaurant endpoint called without a restaurant (platform administrators) |
| 403 | `TENANT_MISMATCH` | A record of another restaurant was addressed |
| 403 | `RESTAURANT_SUSPENDED` | The restaurant is suspended |
| 403 | `DEVICE_REVOKED` | The terminal was revoked |
| 403 | `ROLE_ASSIGNMENT_FORBIDDEN` | Role or token beyond your own rank or permissions; platform administrator creating a token |
| 403 | `MODULE_DISABLED` | The endpoint belongs to a product module that is off for the platform or this restaurant (`context.module`: `vouchers`, `cards`, `loyalty`); see *Product modules* |
| 403 | `COMPLIMENTARY_NOT_ALLOWED` | `complimentary` payment without `vouchers.sell_complimentary` |
| 404 | `NOT_FOUND` | Unknown resource, or one of another restaurant |
| 409 | `IDEMPOTENCY_CONFLICT` | Key reused for a different request |
| 409 | `INVALID_VOUCHER_STATE` | Status change not allowed in the current status |
| 409 | `TRANSACTION_NOT_REVERSIBLE` | Wrong type or already reversed; `context.reason` `own_reload`: a reload is reversed by someone other than the person who booked it (owners excepted) |
| 403 | `CARD_NOT_PRESENTED` | A replacement without the old card's `surrender` presentment needs cards.replace_lost (owners) |
| 409 | `IMMUTABLE_RECORD` | Attempt to change an append-only record |
| 409 | `ONLINE_SHOP_UNAVAILABLE` | The restaurant's online shop is not open (`context.reason`: `not_configured` on this server, `not_connected`, `disabled`, …) |
| 502 | `ONLINE_PAYMENT_FAILED` | The payment provider could not be reached or refused; nothing was booked, try again |
| 409 | `RESTAURANT_NOT_DELETABLE`, `INVITATION_NOT_POSSIBLE` | Platform administration (see there) |
| 419 | `CSRF_TOKEN_MISMATCH` | Fetch `/sanctum/csrf-cookie` again and retry |
| 422 | `VALIDATION_FAILED` | `errors` holds the field messages (also every failed sign-in) |
| 422 | `MEDIUM_NOT_RECOGNIZED` | The scanned text is not a valid voucher of this restaurant (unknown, revoked and foreign look the same) |
| 422 | `PRESENTMENT_METHOD_UNAVAILABLE` | The method has no verifier (`live_auth`) |
| 422 | `PRESENTMENT_METHOD_NOT_ALLOWED` | The voucher's kind cannot be spent with this method |
| 422 | `PRESENTMENT_INVALID` | The presentment cannot pay for this redemption; `context.reason`: `not_found`, `already_used`, `expired`, `wrong_purpose`, `wrong_voucher`, `other_user`, `other_device`, `method_not_allowed_for_kind`, `medium_revoked`, `card_not_active` |
| 422 | `VOUCHER_BLOCKED`, `VOUCHER_EXPIRED`, `VOUCHER_NOT_REDEEMABLE` | Voucher status |
| 422 | `INSUFFICIENT_BALANCE`, `INVALID_AMOUNT`, `BALANCE_LIMIT_EXCEEDED`, `RELOAD_NOT_ALLOWED` | Business rules |
| 422 | `LOYALTY_VOUCHER_ONLY`, `LOYALTY_RELOAD_ONLY` | Loyalty value only onto a loyalty voucher; a loyalty voucher takes loyalty value only, never money |
| 409 | `LOYALTY_ALREADY_MEMBER` | Staff enrolment of an e-mail address that already has a card in this program |
| 422 | `LOYALTY_CARD_NOT_RECOGNIZED` | The scanned text is not a loyalty card of this restaurant (unknown, renewed and foreign look the same; counts towards `PRESENTMENT_THROTTLED`) |
| 422 | `LOYALTY_QR_REQUIRED` | A reward was asked for with the typed card number; rewards need the scanned QR (the number works for `loyalty/scan` and `loyalty/earn`) |
| 422 | `LOYALTY_CARD_BLOCKED`, `LOYALTY_BALANCE_INSUFFICIENT`, `LOYALTY_PROGRAM_UNAVAILABLE` | Loyalty card blocked; not enough stamps or points for the reward (or a correction below zero); program archived or reward hidden |
| 422 | `DEBIT_LIMIT_EXCEEDED` | `context.limit`: `per_transaction` or `per_voucher_per_day`, `context.max`, for the daily limit also `context.remaining` |
| 422 | `INVITATION_NOT_DELIVERED`, `MAIL_NOT_DELIVERED`, `MAIL_RECIPIENT_REJECTED` | Platform administration (see there) |
| 429 | `TOO_MANY_REQUESTS` | Rate limiter (`retry_after`) |
| 429 | `PRESENTMENT_THROTTLED` | Too many failed presentments on this restaurant, user and device (`context.retry_after`) |
| 429 | `VELOCITY_LIMIT_EXCEEDED` | Redemptions per voucher per hour reached (`context.retry_after`: seconds until a slot frees) |

## Rate limits

| Limiter | Limit | Applies to |
|---|---|---|
| `login` | 5/min per e-mail + IP, 30/min per IP | `/auth/login`, `/auth/token` (codes: `login-code`, `/auth/login/code*`, `/auth/token/code*`) |
| `password-reset` | 5/min per IP | `/auth/forgot-password`, `/auth/reset-password` |
| `app-config` | 60/min per IP | `/app/config` |
| `presentment` | 90/min per user and `X-Device-Id` | `POST /presentments` |
| `voucher-operation` | 90/min per user and `X-Device-Id` | sale, redemption, reload, redemption outcome |
| `api` | 240/min per user | every authenticated request |
| `tap` | 30/min per IP | the public card tap page |
| `redemption-outcome` | 60/min per user and `X-Device-Id` | redemption outcome reports |
| `password-change` | 5/min per user | `PUT /auth/password` |
| `exports` | 10/min per user | `/vouchers/export`, `/transactions/export`, `/reports/payments/export` |
| `logo` | 10/min per user | `POST /settings/logo` |
| `shop` | 120/min per IP | the public shop and order status |
| `online-order` | 10/min per IP; plus 5/hour per buyer e-mail and per IP (`ONLINE_ORDERS_PER_HOUR`) → `429` | `POST /shop/{slug}/orders` |
| `webhook` | 1200/min per IP | `POST /webhooks/stripe` |

Failed presentments (the scanned text proves nothing) count separately: after `PRESENTMENT_FAILURE_LIMIT` (10)
within `PRESENTMENT_FAILURE_DECAY` (300 s) per restaurant, user and device, `POST /presentments` answers
`429 PRESENTMENT_THROTTLED`. Other guests' scans behind the same public IP address never count.

## Pagination

List endpoints accept `page` and `per_page` (≤ 100) and return:

```json
{ "data": [ … ], "links": { … }, "meta": { "current_page": 1, "last_page": 4, "per_page": 25, "total": 88 } }
```

---

## Product modules (decision 2026-12-16)

The platform is built from modules that can each be switched off: `vouchers` (vouchers, online shop, POS partners,
transactions, cash-up), `cards` (NFC cards, card orders, card batches, personalisation, card presentments) and
`loyalty` (Wallet stamp and points cards, coming next). A module is usable when it is on for the platform
(system setting `modules.<key>`) **and** for the restaurant (`restaurant_settings.module_<key>`, set by platform
administrators only). Defaults: vouchers and cards on, loyalty off. Endpoints of a switched-off module answer
`403 MODULE_DISABLED`; nothing is deleted, and the data is back when the module is switched on again. Card
presentments need both `vouchers` and `cards`. `GET /auth/me` → `modules` lists what the signed-in person can use;
clients hide the rest.

## Endpoints

Permissions in brackets. All endpoints except *Public* and *Auth* sign-in require authentication; restaurant
endpoints also require a restaurant (platform administrators get `403 TENANT_NOT_RESOLVED`).

### Auth

| Method | Path | |
|---|---|---|
| POST | `/auth/login` | `{email, password, remember?}` → `{data: SessionUser}` |
| POST | `/auth/token` | Native waiter app sign-in, step 1 (above) → `202` with the sign-in to confirm |
| POST | `/auth/token/code`, `/auth/token/code/resend` | Step 2: the e-mailed code → `201 {data: {token, expires_at, user}}` |
| POST | `/auth/logout` | Ends the session, or revokes the current token |
| POST | `/auth/logout-everywhere` | Signs this person out everywhere else: every app token and other browser session, "remember me" and trusted browsers; the current browser session stays (5/min) |
| GET | `/auth/me` | `SessionUser`: `id, name, email, locale, role {slug, name}, is_platform_admin, permissions[]` (with a token: only what the token may do), `restaurant {id, name, slug, currency, timezone, locale, status, settings}`, `modules[]` (usable now), `platform {support_email, notice, modules[]}` |
| PUT | `/auth/profile` | `{name?, locale? (de \| en \| bs)}` |
| PUT | `/auth/language` | `{locale: de \| en \| bs}` — the language alone; the waiter app's token may call it |
| PUT | `/auth/password` | `{current_password, password, password_confirmation}` — browser session only (an API or app token gets `403`), 5/min; revokes every token and "remember me" of this person |
| POST | `/auth/forgot-password` | `{email}` — always the same `200`; the link is sent from the queue, only to active accounts that accepted their invitation |
| POST | `/auth/reset-password` | `{token, email, password, password_confirmation}` — also accepts an invitation (activates the account); revokes every token and "remember me". Every failure answers the same `422` |

Reset and invitation links carry the token in the URL fragment (`/reset-password#token=…&email=…`), which the
browser never sends to a server.

### Presentments `[vouchers.redeem]`

```http
POST /presentments
{ "purpose": "spend", "method": "printable_qr", "credential": "GCPV1.q7Jx…" }
```

| Field | |
|---|---|
| `purpose` | `spend` |
| `method` | `printable_qr`. Physical cards use the two steps below; `live_auth` here answers `422 PRESENTMENT_METHOD_UNAVAILABLE` |
| `credential` | The scanned QR text (max. 512 characters) |

```json
→ 201 { "data": {
    "id": "…", "purpose": "spend", "method": "printable_qr", "level": "A1",
    "expires_at": "2026-09-29T12:01:00+00:00", "expires_in": 60,
    "voucher": { "id": "…", "kind": "digital", "restaurant_name": "Trattoria Bella Vista",
      "voucher_number": "1223 5616 2557 6350", "status": "active", "currency": "EUR", "balance": 3390,
      "expires_at": null, "is_expired": false, "blocked_reason": null,
      "allow_partial_redemption": true, "max_debit_per_transaction": 25000,
      "actions": { "redeem": true } } } }
```

`expires_in` is the number of seconds left as seen by the server; clients count down from receipt, independent of
their own clock. The voucher part (`PresentedVoucher`) never contains customer data. Response header
`Cache-Control: no-store, private`.

Rules: the presentment is valid 60 seconds and for one debit. It is bound to this restaurant, this voucher, the
purpose, the user and the device (a presentment made without a device can only be used without one). Spending
rules by kind: a `digital` voucher is spent only with a QR method, a `card` voucher only with `live_auth`. A failed
presentment is recorded in the audit log (`presentment.failed`) and counts towards the lockout.

### Card presentments (live authentication)

A physical NTAG 424 DNA card is challenged by the server through the phone (A3). The phone relays bytes only.

```http
POST /presentments/cards
{ "purpose": "spend", "tap_url": "https://t.giftcardpro.at/ks-2026-01?e=…&m=…", "rf_uid": "04A39493CC8680",
  "challenge": "<32 hex: the card's answer to AuthenticateEV2First key 3, part 1>" }
→ 200 { "data": { "authentication": "01J…", "command": "90AF000020…00", "expires_in": 30 } }

POST /presentments/cards/{authentication}
{ "response": "<68 hex: the card's answer to `command`, 32 bytes + 9100>" }
→ 201 presentment (as above, `method` `live_auth`, `level` `A3`, plus `card: {card_number, state}`)
```

| Purpose | Permission | Card state | `voucher` |
|---|---|---|---|
| `spend` | vouchers.redeem | `active`, linked to a `card` voucher | the voucher |
| `reload` | vouchers.reload | `active`, linked to a `card` voucher; or `available` (a new card from stock: the app sells it, below) | the voucher; `null` for an `available` card |
| `bind` | cards.bind | `available` | `null` |
| `receive` | cards.receive | `delivered` | `null` |
| `surrender` | cards.manage | `active`, `suspended` (the guest's card, handed in for its replacement) | `null` |

Step 1 verifies the SUN (the card's own MAC; the read counter must be higher than every earlier one, so a copied
URL fails with `403 SUN_REPLAYED`), that the radio UID is the SUN's UID (`403 CARD_AUTHENTICATION_FAILED`, a copied
NDEF on another chip), the restaurant and the state (`422 CARD_NOT_USABLE`, `context.reason` `state` with
`context.state`, `other_restaurant` or `not_bound`). Step 2 is bound to the same user, device and restaurant, valid
30 seconds and single use; a wrong answer is `403 CARD_AUTHENTICATION_FAILED`. Failures count towards the same
lockout as failed scans (`429 PRESENTMENT_THROTTLED`). A redemption refuses a card suspended after its tap
(`PRESENTMENT_INVALID`, `card_not_active`). A `reload` tap of an `available` card (`card.state` `available`, `voucher`
`null`) is the till's "top up card" on a new card: it can only sell that card (`POST /vouchers`, `form: card`, needs
`vouchers.sell` + `cards.bind`); a reload refuses it (`PRESENTMENT_INVALID`, `card_not_active`).

### Vouchers

| Method | Path | Permission | Body / notes |
|---|---|---|---|
| GET | `/vouchers` | vouchers.view | `search` (voucher number digits, recipient, notes, customer), `status[]` or comma list (`active`, `blocked`, `expired`), `kind`, `customer_id`, `created_from/to`, `expires_from/to`, `min_balance`, `max_balance`, `sort` (±`created_at`, ±`balance`, ±`expires_at`, ±`voucher_number`, ±`last_used_at`), `page`, `per_page` |
| GET | `/vouchers/export` | vouchers.export | Same filters → streamed CSV (`;`, UTF-8 BOM, decimal comma for German locales, readable status names, formula-injection safe) |
| POST | `/vouchers` | vouchers.sell | **Idempotency-Key** · sale of a printable or card voucher, below |
| GET | `/vouchers/{id}` | vouchers.view | `Voucher` with `customer`, `issued_by`, `media[]`, `payments[]` |
| PATCH | `/vouchers/{id}` | vouchers.update | `{customer_id?, recipient_name?, notes?}` |
| POST | `/vouchers/{id}/redemptions` | vouchers.redeem | **Idempotency-Key** · below |
| GET | `/vouchers/{id}/redemptions/{idempotencyKey}` | vouchers.redeem | Outcome of one of the caller's own redemption attempts, below |
| POST | `/vouchers/{id}/reloads` | vouchers.reload | **Idempotency-Key** · `{amount, payment: {method, reference?, reason?}, note?, presentment_id?}` → `201 {data: {voucher, transaction}, replayed}`. From the app (device token) `presentment_id` is required: a fresh `reload` card presentment of this voucher by the same user and device (`422 PRESENTMENT_INVALID` otherwise, also `card_not_active`); the dashboard reloads without one |
| POST | `/vouchers/{id}/refund` | vouchers.refund (owners) | **Idempotency-Key** · `{payment: {method: cash\|card_terminal\|bank_transfer\|online, reference?}, reason}` — pays back the paid-in money still on the voucher (spending uses complimentary value first, but complimentary value added after the paid money was spent is never paid out; it is forfeited), closes the voucher (`refunded`), revokes its QR and card → `201 {data: {voucher, transaction (type refund, payment.direction out)}, replayed}`; `422 VOUCHER_NOT_REFUNDABLE` when nothing was paid for. The voucher detail carries `refundable` for owners. A voucher bought online (`online: true`) is refunded with `method: online`: the voucher is blocked first, Stripe pays the amount back to the buyer's card (same Idempotency-Key = same Stripe refund), then the refund is booked with Stripe's refund id; `422 INVALID_AMOUNT` when more than the online payment is on it (money loaded at the till goes back in cash or by transfer), `502 ONLINE_PAYMENT_FAILED` when Stripe refuses. Online sales are never cancelled (`409 INVALID_VOUCHER_STATE`, `context.reason` `online`) |
| POST | `/vouchers/{id}/cancellation` | vouchers.cancel_sale (managers, owners) | **Idempotency-Key** · `{reason, reference?}` — cancels an unused sale of today: the voucher closes (`refunded`) and the money goes back by the sale's own method (`reference`: the terminal cancellation receipt or bank reference; a complimentary sale pays nothing). The seller alone only within 15 minutes; later another manager or the owner (`409 INVALID_VOUCHER_STATE`, `context.reason` `own_sale` / `not_cancellable`). An active gift card goes back to stock (`available`) for the next sale; a refund still takes the card out of service. `can_cancel_sale` on the voucher says whether this sign-in may cancel it now |
| POST | `/vouchers/{id}/printable` | vouchers.reissue (managers, owners) | `{reason, send?}` — a new printable QR for a lost or unprinted sheet of a digital voucher; the previous QR stops at once → `201 {data: Voucher, printable: {payload, qr_svg}}` (shown once, `no-store`). `send: true` also e-mails the new voucher as a PDF to the guest (`422` on `send` when the voucher has no customer e-mail) |
| POST | `/vouchers/{id}/card-pickup` | cards.bind (managers, owners) | `{qr_presentment_id, presentment_id}` — the gift card of an online voucher whose buyer ordered one: a `pickup` presentment of the e-mailed QR and a `bind` tap of a stock card (`available`). The card takes over the voucher and its balance (`kind` `card`), the QR is revoked → `200 {data: Voucher}`. `409 INVALID_VOUCHER_STATE` with `context.reason`: `no_card_ordered`, `picked_up`, `not_paid` (refunded, disputed), `too_early` (`context.from`: not within `ONLINE_CARD_PICKUP_AFTER_HOURS`, 24 h, of the payment), `has_card`. A `pickup` presentment's `voucher.card_pickup` is `{open, from}` or null |
| GET | `/reports/cash-up?date=` | transactions.view | One local day (default today): `{methods: [{method, received, paid_out, net, payments}], staff: [{user, method, received, paid_out}], reversed_reloads, complimentary, total_received, total_paid_out, outstanding_end_of_day}`; reversed reloads are not counted as received |
| GET | `/reports/payments/export?from=&to=` | transactions.export | CSV of every payment received or paid out (direction, method, amount, reference, voucher, staff, reversed) |
| POST | `/vouchers/{id}/block` | vouchers.block | `{reason}` (3–500 characters) |
| POST | `/vouchers/{id}/unblock` | vouchers.unblock | Back to `active`, or to `expired` when the expiry date passed while it was blocked |
| POST | `/vouchers/{id}/expire` | vouchers.expire | `{reason}` — only `active` vouchers; **the balance is kept** |
| POST | `/vouchers/{id}/reinstate` | vouchers.reinstate | `{reason, expires_on?}` — only `expired` vouchers; `expires_on` (`YYYY-MM-DD`, after today) is the new last valid day in the restaurant's timezone, missing or `null` = no expiry |
| GET | `/vouchers/{id}/history` | vouchers.view | Ledger entries and status events, newest first: `{id, kind: transaction \| event, type, label, amount, balance_after, reference, note, payment_method, reversed, user, device, created_at}` |

`Voucher`: `id, kind, voucher_number, voucher_number_formatted, status, currency, initial_value, balance,
total_loaded, total_redeemed, expires_at, is_expired, blocked_at, blocked_reason, expired_at, recipient_name,
notes, customer, issued_by, media[] {id, type, role, status, created_at, revoked_at}, payments[], last_used_at,
created_at, updated_at`. `total_loaded` = sale + reloads.

**Expiry.** Without a validity setting a voucher has no expiry. With one (`validity_months`, at least 36) the last
valid day is set at the sale, in the restaurant's timezone. At expiry the voucher becomes `expired` and keeps its
balance; an owner can reinstate it.

#### Sale

```http
POST /vouchers
Idempotency-Key: 7b1c…
{ "value": 5000, "form": "printable",
  "payment": { "method": "card_terminal", "reference": "4711" },
  "customer": { "first_name": "Anna", "email": "anna@example.com" },
  "recipient_name": "Anna", "notes": "Birthday" }
```

| Field | |
|---|---|
| `value` | Minor units; within the restaurant's `min_voucher_value` and `max_voucher_balance` |
| `form` | `printable` (a digital voucher with a printable QR) or `card` (needs `cards.bind` and `presentment_id`: a fresh `bind` or `reload` presentment of the stock card tapped for this sale; `422 PRESENTMENT_INVALID` `card_state` when the card is no longer `available`, `wrong_purpose` for any other purpose) |
| `payment.method` | `cash`, `card_terminal` (needs `reference`: terminal receipt), `bank_transfer` (needs `reference`), `complimentary` (needs `reason`, 3–500 characters, and `vouchers.sell_complimentary`) |
| `customer_id` or `customer` | Optional: an existing customer, or a new one (`first_name, last_name, email, phone, marketing_consent`) |
| `recipient_name`, `notes` | Optional |

```json
→ 201 { "data": Voucher, "transaction": Transaction, "payment": Payment,
        "printable": { "payload": "GCPV1.q7Jx…", "qr_svg": "<svg …>" }, "card": null, "replayed": false }
```

A card sale answers `"card": {"card_number", "state": "active"}` and `"printable": null`: in one transaction the
presentment is consumed, the voucher (`kind: card`) and payment are booked, and the card goes `available → bound →
active`. A presentment of another user, device or purpose, used or older than 60 s, or a card that is no longer in
stock is `422 PRESENTMENT_INVALID` (`context.reason`); nothing is booked.

Without `vouchers.view` (e.g. a manager's app token) `data` is only `{id, kind, balance, currency}`.
`printable.payload` is returned only here and cannot be fetched again; the print sheet shows the QR, the
restaurant and the value sold (ADR-003), never the voucher number. A retry with the same key returns the same sale
(`"replayed": true`, 200). When the retry comes from the same user and device within 15 minutes and the voucher is
still active and unused, it carries a fresh QR and the unseen one is revoked; otherwise `printable` is `null`.

#### Redemption

```http
POST /vouchers/{voucher}/redemptions
Idempotency-Key: 3f0e…
{ "amount": 1850, "presentment_id": "…", "reference": "Bill 4711", "note": null }
```

```json
→ 201 { "data": { "voucher": Voucher | PresentedVoucher, "transaction": Transaction }, "replayed": false }
```

The voucher part is the full `Voucher` for users with `vouchers.view`, otherwise `PresentedVoucher`. In one
database transaction the server locks the presentment and the voucher row, looks the idempotency key up again
(a retry that waited on the lock replays the first result), consumes the presentment, checks status, balance,
partial redemption, the per-redemption and per-day limits and the hourly limit, and appends the ledger entry. A
redemption that is refused leaves the presentment unused; it stays valid until it expires.

#### Redemption outcome

```http
GET /vouchers/{voucher}/redemptions/{idempotencyKey}
→ 200 { "data": { "status": "not_booked" } }
→ 200 { "data": { "status": "booked", "voucher": PresentedVoucher, "transaction": Transaction } }
```

A till whose request went unanswered asks here instead of sending the debit again. Only the caller's own attempts
on that voucher are visible; asking never books anything. `not_booked` is final only once the attempt can no
longer be running on the server; clients wait 60 seconds after their last request before treating it as final.
`Cache-Control: no-store, private`.

#### Example with curl

```bash
P=$(curl -s -X POST https://app.example.com/api/v1/presentments \
  -H "Authorization: Bearer $TOKEN" -H "X-Device-Id: $DEVICE" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d "{\"purpose\":\"spend\",\"method\":\"printable_qr\",\"credential\":\"$QR\"}")
curl -X POST "https://app.example.com/api/v1/vouchers/$(echo "$P" | jq -r .data.voucher.id)/redemptions" \
  -H "Authorization: Bearer $TOKEN" -H "X-Device-Id: $DEVICE" -H "Content-Type: application/json" -H "Accept: application/json" \
  -H "Idempotency-Key: $(uuidgen)" \
  -d "{\"amount\": 1850, \"presentment_id\": \"$(echo "$P" | jq -r .data.id)\", \"reference\": \"Bill 4711\"}"
```

### Cards `[cards.view]`, `[cards.manage]`

Physical cards are addressed by their inventory number (`B-2026-0001-0042`); ids and UIDs never leave the server.

| Method | Path | Permission | Body / notes |
|---|---|---|---|
| GET | `/cards?state[]=&search=&batch=` | cards.view | `{card_number, state, state_changed_at, batch_code, voucher: {id, voucher_number, status, is_expired, balance, currency} \| null, successor, resumable}` — `is_expired`: past its end date even before the nightly job; `resumable` (suspended cards only): false for a card of a compromised batch or retired key set, which is replaced, never resumed |
| GET | `/cards/{number}` | cards.view | The card plus `history[] {from_state, to_state, reason, at}` |
| POST | `/cards/{number}/suspend` | cards.manage | `{reason}` — active → suspended (lost, stolen, check); it pays no more, earlier taps included |
| POST | `/cards/{number}/resume` | cards.manage | `{reason, presentment_id}` — suspended → active, only with the card at hand: the `resume` presentment of this very card (another card: `422 PRESENTMENT_INVALID`, `context.reason` `other_card`). A card that is not `resumable`: `409 CARD_STATE_INVALID` (`context.reason` `keys_compromised`) |
| POST | `/cards/{number}/test-reset` | cards.manage, test restaurants only | Back to stock for another test sale; refused (`not_reusable`) for a card of a compromised batch or retired key set and for a lost card of a shipped or lost batch |
| POST | `/cards/{number}/replacement` | cards.manage + cards.bind | `{presentment_id, surrender_presentment_id?, reason}` — the `bind` presentment of a stock card and, when the old card is at hand, its `surrender` presentment (without it: cards.replace_lost, owners — lost or stolen card); the guest gets a `card_replaced` e-mail; the old card (active or suspended) becomes `replaced` for good, the new one takes over the voucher and its balance. Answers the new card |
| POST | `/cards/{number}/revoke` | cards.manage | `{reason}` — a stock card (delivered, available) out of service for good; a guest's card is suspended and replaced instead |
| GET | `/card-batches` | cards.view | The restaurant's batches with `counts` |
| POST | `/card-batches/{id}/receipt` | cards.receive | `{count, presentment_id}` — for a `shipped` batch: the counted quantity and the `receive` presentment of one card of the batch. The cards become `delivered`; matching count → `in_service`, every card `available`; otherwise `on_hold` for the platform |
| GET | `/card-orders` | cards.view | The restaurant's latest 20 card orders: `{id, quantity, note, status: requested\|accepted\|declined, requested_by, created_at, decided_at, decline_reason, batch_code}` |
| POST | `/card-orders` | cards.receive | Optional **Idempotency-Key** (the app sends one: the same key returns the order already placed, no second order and no second e-mail) · `{quantity 1–1000, note?}` — asks the platform for cards (app and dashboard); the platform admins get an e-mail. At most 3 open orders: `422 CARD_ORDER_NOT_POSSIBLE` (`context.reason` = `too_many_open`). The requester and the owners get an e-mail when the order is accepted, declined and when its batch is shipped; a receipt whose count does not match raises the `card.delivery_short` alert |

A refused change is `409 CARD_STATE_INVALID` (`context.state`) and a `card.transition` security event with
outcome `refused`.

### Card batches (platform) `[platform.cards.manage]`

| Method | Path | Body / notes |
|---|---|---|
| GET | `/admin/card-batches?status=&restaurant_id=` | Batches with `counts`, `restaurant`, `key_set`, `released_by`, `qa_report` |
| POST | `/admin/card-batches` | `{restaurant_id, manufacturer, quantity, key_set?, card_design_ref?}` → `201`, `in_production` (the station can start at once); the key set defaults to the active one |
| POST | `/admin/card-batches/{id}/release` | One platform admin, from `in_production` → `accepted`: the QA-passed cards go to stock, cards not finished at the station become `qa_failed`. `409` while no card is QA-passed |
| POST | `/admin/card-batches/{id}/shipment` | `{tracking_ref?}` — from `accepted` → `shipped`; the restaurant then confirms the receipt |
| POST | `/admin/card-batches/{id}/status` | `{status, reason, production_date?}` — special transitions only: rejected (from in_production, accepted), lost (from shipped), compromised (from accepted onwards), depleted, closed. `accepted`, `shipped`, `in_service`, `on_hold` → `422` (own steps) |
| GET | `/admin/card-orders?status=` | Card orders of all restaurants, open ones first, with `restaurant` |
| POST | `/admin/card-orders/{id}/accept` | `{manufacturer?, quantity?}` — orders a batch for the restaurant (active key set, `in_production`); `409` once decided |
| POST | `/admin/card-orders/{id}/decline` | `{reason}` — the restaurant sees the reason; `409` once decided |
| POST | `/admin/card-batches/{id}/hold-resolution` | `{missing: [card_number]}` — those cards become `lost`, the other delivered cards `available` |

Key sets are created at a key ceremony on the server: `php artisan cards:key-set:create ks-2027-01` (generates the
four root keys in the keystore, records their key check values, makes the set active and the previous one
`verify_only`), `cards:key-set:status {version} retired` (only when none of its cards is in use) and the daily
`cards:key-set:verify` tamper check.

### Transactions

| Method | Path | Permission | |
|---|---|---|---|
| GET | `/transactions` | transactions.view | `type[]` or comma list (`issue`, `redemption`, `reload`, `reversal`), `voucher_id`, `user_id`, `from`, `to` (restaurant-local dates), `search` (reference or voucher number) |
| GET | `/transactions/export` | transactions.export | CSV with readable type names (`Sale`, `Redemption`, `Reload`, `Reversal`) and the payment method |
| GET | `/transactions/{id}` | transactions.view | |
| POST | `/transactions/{id}/reverse` | transactions.reverse | `{reason}` — a new, opposite entry for a redemption or reload; at most once per entry, within the balance cap → `201 {data: Transaction}` |

`Transaction`: `id, type, type_label, amount` (signed), `balance_before, balance_after, currency, reference, note,
reversed, reversed_at, reversible, related_transaction_id, payment, voucher {id, kind, voucher_number, status},
user, device, created_at`. `reversible` is for the viewer (false on a reload they booked themselves unless they may reverse their own reloads). `reversed` is derived from the reversal entry that points at the original; no entry is
ever changed. `Payment`: `id, method, method_label, amount, currency, reference, reason, created_at`.

### Dashboard `[dashboard.view]`

| Method | Path | |
|---|---|---|
| GET | `/dashboard/stats` | `currency, vouchers_sold, vouchers_sold_this_month, vouchers_active, vouchers_empty, vouchers_blocked, vouchers_expired, outstanding_balance, outstanding_vouchers, today_transactions, today_redeemed, monthly_revenue, previous_month_revenue, monthly_redeemed, expiring_soon` |
| GET | `/dashboard/charts?days=7\|30\|90` | `daily[] {date, sold, redeemed, transactions}`, `monthly[] {month, revenue, redeemed}` (12 months), `status_distribution[] {status, count, balance}` |
| GET | `/dashboard/activity?limit=10` | Latest transactions (max. 50) |
| GET | `/dashboard/loyalty?days=30` | Loyalty overview: members, visits, rewards, programs, daily series, latest stamps (loyalty module, `loyalty.view`) |
| GET | `/insights/overview?days=7\|30\|90` | Overview charts: revenue and redemptions against the period before, per weekday and month, unused vouchers |
| GET | `/insights/vouchers` | Vouchers by remaining balance and by kind |
| GET | `/insights/customers` | Most frequent guests, visits per weekday, guests who stayed away |
| GET | `/insights/loyalty?program_id=` | How full the cards are, waiting rewards, today's stamps, summary per program |
| GET | `/insights/team` | Sales per person and bookings per hour, last 30 days |
| GET | `/insights/devices` | Bookings per device, last 30 days |
| GET | `/insights/audit` | Audit log entries per area, last 30 days |
| GET | `/transactions/summary` | Totals and daily series for the filtered ledger (same filters as `/transactions`) |

### Customers

| Method | Path | Permission | |
|---|---|---|---|
| GET | `/customers` | customers.view | `search` |
| POST | `/customers` | customers.manage | `{first_name, last_name?, email?, phone?, notes?, marketing_consent?}` |
| GET | `/customers/{id}` | customers.view | `{data: Customer, vouchers: Voucher[]}` |
| PATCH | `/customers/{id}` | customers.manage | Same fields; anonymized customers cannot be edited (`409`) |
| POST | `/customers/{id}/anonymize` | customers.manage | GDPR erasure: personal data, recipient names of their vouchers and their e-mail address in the notification log are removed; the ledger stays intact |

### Team, roles, devices

| Method | Path | Permission |
|---|---|---|
| GET | `/roles` | users.view |
| GET / POST | `/users` | users.view / users.manage — POST `{name, email, role: owner \| manager \| waiter, password?, locale?}`; without a password the person gets an invitation (72 h link) |
| GET / PATCH | `/users/{id}` | users.view / users.manage |
| PUT | `/users/{id}/selling` | users.manage, owners only — `{allowed}`: whether a manager or waiter may sell and top up vouchers (`vouchers.sell`, `vouchers.reload`); effective at once, also in the app. Until the owner chooses, managers may and waiters may not; a new role starts there again. `can_sell_vouchers` in the user (null for owners) |
| POST | `/users/{id}/deactivate` · `/activate` · `/password-reset` | users.manage — deactivation revokes tokens and sessions; `password-reset` sends the invitation again to people who never signed in |
| GET | `/devices` | devices.view |
| GET | `/devices/current` | any — the device of this request, or `null` |
| PATCH | `/devices/{id}` | devices.manage — `{name?, type? (phone, tablet, desktop, pos, integration)}` |
| POST | `/devices/{id}/revoke` · `/restore` | devices.manage — revoking also ends "remember me" of its users |

### Settings `[settings.manage]`

| Method | Path | |
|---|---|---|
| GET | `/settings` | Restaurant and voucher settings (with the platform ceilings) |
| PUT | `/settings/restaurant` | Profile, address, `country`, `timezone`, `locale` (`de-AT`, `de-DE`, `de-CH`, `en-GB`, `en-US`) |
| GET | `/restaurant/logo?v=` | any signed-in staff of the restaurant: the logo PNG (`ETag`, `Cache-Control: private, immutable`; the version in `settings.logo_url`). Fetch it with the session's headers — browsers must not use it as a bare `<img src>` (no device header) |
| PUT | `/settings/vouchers` | `validity_months` (`null` = no expiry, otherwise 36–360), `min_voucher_value`, `max_voucher_balance`, `max_debit_per_transaction`, `max_debit_per_voucher_per_day` (each at most the platform ceiling), `max_redemptions_per_voucher_per_hour` (0 = off), `allow_reload`, `allow_partial_redemption`, `send_customer_emails`, `brand_color`, `receipt_footer`; voucher design: `voucher_template` (`classic`, `minimal`, `bold`, `elegant`), `voucher_format` (`a4`, `a5`, `a6`), `accent_color`, `voucher_headline` (≤ 60), `voucher_message` (≤ 240). Read back as `settings.voucher_design` and `settings.logo_url` |
| POST | `/settings/logo` | multipart `logo` (PNG or JPEG, ≤ 2 MB, ≥ 32 px): re-encoded as PNG (≤ 1200 px) and stored with the restaurant → settings |
| DELETE | `/settings/logo` | → settings (`logo_url` null) |
| GET | `/settings/notification-templates` | Effective guest e-mail templates (`voucher_issued`, `voucher_reloaded`, `voucher_expiring`) |
| PUT | `/settings/notification-templates/{key}` | `{subject, body, is_active?, locale? (en \| de)}` — creates a restaurant override |

Guest e-mails confirm a sale or reload like a receipt: amount, restaurant, date and payment method (placeholders `amount`, `date`, `payment_method`). They never contain anything that proves or spends the voucher: no QR payload, voucher number, link, token or code, and no balance.

| Method | Path | Permission | |
|---|---|---|---|
| GET / POST | `/api-tokens` | api_tokens.manage | POST `{name, abilities[], expires_at?}` → `{data: ApiToken, plain_text_token}` (shown **once**). A token can never grant more than its creator's session: called with a token, the new abilities must be a subset of that token's own, otherwise the request is refused. |
| POST | `/api-tokens/{id}/revoke` | api_tokens.manage | |
| GET | `/audit-logs` | audit.view | `action` (prefix), `user_id`, `auditable_id`, `from`, `to` |

### Public

| Method | Path | |
|---|---|---|
| GET | `/app/config?platform=android\|ios&version=2.0.0` | Waiter app start-up configuration → `{data: {min_version: {android, ios}, update_required, maintenance_notice, support_email, modules[]}}` (`modules`: what the platform offers). `update_required` is `null` without `platform` and `version`. Minimum versions are system settings (`app.min_version.*`). `Cache-Control: public, max-age=60` |
| GET | `/up` (outside `/api/v1`) | Health check: database and cache |

There is no public voucher page and no public voucher lookup.

### POS partners (decision 2026-10-07)

Till systems of POS companies redeem vouchers and gift cards inside their own app through a separate API,
`/api/partner/v1`. Two credentials: the partner key (`gcpp_…`, created by the platform under Admin › Kassen-Partner
or with `php artisan partner:manage create "<name>"`) stays in the POS company's back office and only connects
restaurants (`POST /connections` with the owner's one-time code → the restaurant's till token, shown once) and
renews till tokens (`POST /connections/{id}/token`); the till token (`gcpc_…`, one per connected restaurant, only its
hash is stored) plus `X-Terminal-Id` (the till, a device of the restaurant, type `pos`) is all a till holds. The owners
are e-mailed on every new connection. Full German documentation for
POS companies: [partner/KASSEN-SCHNITTSTELLE.md](partner/KASSEN-SCHNITTSTELLE.md), OpenAPI:
[partner/openapi.yaml](partner/openapi.yaml), Android reference module: `integrations/android-pos/`.

| Method | Path | Permission | |
|---|---|---|---|
| GET | `/partner-connections` | settings.manage | Connected POS systems with their tills `{data: [{id, partner: {name}, status, connected_at, terminals: [{id, name, status, last_seen_at}]}], open_codes: [{id, created_at, created_by, expires_at}]}` (codes not used yet; the code itself is never shown again) |
| POST | `/partner-connections/code` | settings.manage | A one-time connection code for the POS company → `201 {code: "K7QF-M2XP", expires_at}` (24 h, single use, shown once) |
| DELETE | `/partner-connections/codes/{id}` | settings.manage | Revokes a code not used yet → `204` (codes are deleted a week after they expired, `model:prune` nightly) |
| DELETE | `/partner-connections/{id}` | settings.manage | Disconnects the POS system: its tills stop at once (`403 CONNECTION_REVOKED`); a single till is revoked under Devices |

Platform (Admin › Kassen-Partner, `platform.settings.manage`): `GET /admin/partners` (`{id, name, contact_email,
status, key_prefix, last_used_at, created_at, restaurants: [{id, name, connected_at}]}`), `POST /admin/partners`
`{name, contact_email?}` and `POST /admin/partners/{id}/key` (→ `201` with `key`, shown once, `no-store`; a new key
stops the old one, the restaurants' till tokens keep working), `POST /admin/partners/{id}/suspend|activate`.

Presentments tell the till `voucher.max_amount`, the most a redemption is accepted for right now (balance, limits per
transaction and day, whole-voucher rule). Redemptions by a till carry no user, the till's device, `reference` (the POS bill number) and the note
`Kasse: <staff>` (the dashboard shows the staff name, else the till); a till cancels its own redemption within
`PARTNER_CANCEL_MINUTES` (60), and till cancellations count towards the `money.reversals` alert like staff ones.

### Online shop (public, decision 2026-10-06)

Each restaurant sells vouchers on its own page `{FRONTEND_URL}/g/{slug}`. Payment is a Stripe Checkout page of the
restaurant's **own** Stripe account (Stripe Connect, direct charges); GiftCard Pro stores only its `acct_…` id, never
keys. Only Stripe's signed webhook turns a paid order into a voucher.

| Method | Path | |
|---|---|---|
| GET | `/shop/{slug}` | The open shop: `{restaurant: {name, slug, locale, website}, currency, brand_color, logo_url, headline, intro, amounts[], custom_amount, min_amount, max_amount, card_pickup, validity_months, terms_url, imprint_url}`; `409 ONLINE_SHOP_UNAVAILABLE` when it is not open |
| GET | `/shop/{slug}/logo` | The restaurant's logo PNG |
| POST | `/shop/{slug}/orders` | `{amount, buyer_email, buyer_name?, recipient_name?, gift_message? (≤ 300), card_pickup?, locale? (de\|en\|bs), accept_terms: true}` (a filled honeypot `website` is refused) → `201 {data: {order_id, token, checkout_url}}`: send the buyer to `checkout_url`. `422 INVALID_AMOUNT` outside the shop's amounts or limits (never above the platform's online cap, `ONLINE_MAX_AMOUNT`), `429` for too many orders, `502 ONLINE_PAYMENT_FAILED` |
| GET | `/shop/orders/{order}?token=` | The buyer's order status with the `token` from the order: `{status: pending\|paid\|expired\|refunded\|disputed, amount, currency, restaurant, card_pickup, email}`; `404` with a wrong token |
| POST | `/webhooks/stripe` | Stripe Connect webhook (`Stripe-Signature`, 5-minute tolerance; `400` otherwise). Events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.expired`, `checkout.session.async_payment_failed`, `charge.dispute.created`, `charge.refunded`, `account.updated`, `account.application.deauthorized`. Each event is handled once (by its id). A paid session sells the voucher (method `online`, the payment intent as reference, no staff member) only for the order's own account, amount and currency, and mails it as a PDF to the buyer whatever `send_customer_emails` says; when the shop's limits changed meanwhile, the payment is refunded at once. A dispute blocks the voucher and mails the owners; a refund made in Stripe's dashboard blocks it too |

Orders still pending after the 30 minutes of the Stripe page expire (`online:expire-orders`, every 15 minutes); a late
payment for an expired order still gives the voucher.

### Online shop (restaurant)

| Method | Path | Permission | |
|---|---|---|---|
| GET | `/online-shop` | settings.manage | `{configured, provider, account: {charges_enabled, payouts_enabled, details_submitted, enabled_at}\|null, shop: {enabled, amounts, custom_amount, max_amount, card_pickup, headline, intro, terms_url, imprint_url}, limits, url, qr_svg}` |
| PUT | `/online-shop` | settings.manage | Any of `enabled`, `amounts[]` (1–6, sorted), `custom_amount`, `max_amount`, `card_pickup`, `headline` (≤ 120), `intro` (≤ 600), `terms_url`, `imprint_url` (https). `enabled: true` needs Stripe to allow charges and both URLs (`422` on `enabled`) |
| POST | `/online-shop/connect` | settings.manage | Creates the restaurant's Stripe account (type standard) on first use and returns Stripe's onboarding link → `{data: {url}}`; Stripe sends the owner back to `/settings?tab=online&stripe=return` |
| POST | `/online-shop/refresh` | settings.manage | Reads the account's state from Stripe → as GET |
| DELETE | `/online-shop/connection` | settings.manage | Forgets the account and closes the shop → as GET |
| GET | `/online-orders` | vouchers.view | `status?`, `pickup=open` (gift cards still to hand out) → `{data: [{id, status, amount, currency, buyer_email, buyer_name, recipient_name, card_pickup, card_pickup_from, card_picked_up_at, paid_at, created_at, voucher: {id, voucher_number, status, balance}\|null}]}` |

A `Voucher` carries `online` (bought in the shop) and, for those, `card_pickup` (`{open, from}` or null).

### Loyalty (module `loyalty`, decision 2026-12-16)

Digital stamp and points cards. A guest joins on the program's page `{FRONTEND_URL}/l/{join_code}` (QR on the table)
and keeps the card on the phone: `{FRONTEND_URL}/l/card#t={token}`. The token sits in the URL fragment, so it never
reaches a server log; the page posts it. Staff book stamps, points and rewards only by scanning the card's QR
(`GCPL1.…`): a card number alone books nothing. Every booking is an append-only, hash-chained `loyalty_events` row.
All endpoints answer `403 MODULE_DISABLED` while the module is off.

**Public** (no session)

| Method | Path | |
|---|---|---|
| GET | `/loyalty-join/{code}` | `{restaurant: {name, locale, website, logo_url}, currency, type, name, description, stamps_required, points_per_unit, welcome_bonus, color, ask_phone, ask_birthday, terms, join_open, rewards: [{name, description, cost}]}`; `422 LOYALTY_PROGRAM_UNAVAILABLE` for an unknown, archived or closed program (they look the same) |
| GET | `/loyalty-join/{code}/logo` | The restaurant's logo |
| POST | `/loyalty-join/{code}` | `{first_name, last_name?, email, phone?, birthday? (Y-m-d), marketing_consent?, accept_terms: true}` → `201 {data: {status: "created", token}}` and the card link by e-mail; an address that already has a card → `202 {data: {status: "link_sent"}}`: a new link goes to that address only and the old one stops working. `422 LOYALTY_PROGRAM_UNAVAILABLE` as GET. 10/min per IP, 5/hour per address |
| POST | `/loyalty-card` | `{token}` → `{data: {program: (as GET above), card: {number, status, balance, visits, qr, qr_svg, first_name}}}`; `422 LOYALTY_PROGRAM_UNAVAILABLE` for an unknown or replaced token |

**Restaurant**

| Method | Path | Permission | |
|---|---|---|---|
| GET | `/loyalty/programs` | loyalty.view | `{data: [Program]}`; a Program is `{id, type: stamps\|points, name, description, stamps_required, points_per_unit, welcome_bonus, color, join_code, join_url, join_qr_svg, join_enabled, ask_phone, ask_birthday, terms, status: active\|archived, rewards: [{id, name, description, cost, active}], created_at}` |
| POST | `/loyalty/programs` | loyalty.manage | `{type, name (≤ 120), description?, stamps_required (2–50, stamps only), points_per_unit (1–1000 per currency unit, points only), welcome_bonus? (0–10000), color? (#RRGGBB), join_enabled?, ask_phone?, ask_birthday?, terms? (≤ 2000), rewards?: [{name, description?, cost}] (≤ 20)}` → `201`. A stamp program without rewards gets one ("full card") |
| GET, PATCH | `/loyalty/programs/{id}` | view / manage | PATCH takes the fields of POST except `type` (never changes) and `rewards` |
| POST | `/loyalty/programs/{id}/archive` | loyalty.manage | Closes sign-up and booking for good; cards and history stay |
| POST | `/loyalty/programs/{id}/rewards` | loyalty.manage | `{name, description?, cost (1–1000000)}` |
| PATCH | `/loyalty/rewards/{id}` | loyalty.manage | `{name?, description?, cost?, active?}` |
| GET | `/loyalty/cards` | loyalty.view | `search?` (number, name, e-mail, phone), `program_id?`, `status?` (active\|blocked), paginated → Card `{id, number, status, balance, lifetime_earned, rewards_redeemed, visits, last_visit_at, birthday, created_at, program, customer: {id, full_name, email, phone}, available_rewards: [{…, affordable}]}`. A Card never carries its QR |
| POST | `/loyalty/cards` | loyalty.manage | Staff enrol a guest: `{program_id, first_name, last_name?, email, phone?}` → `201 {data: Card}`; the guest gets the card link by e-mail; `409 LOYALTY_ALREADY_MEMBER` |
| GET | `/loyalty/cards/{id}` | loyalty.view | `{data: Card, events: [Event]}` (latest 200); an Event is `{id, card_id, type: welcome\|earn\|redeem\|adjust, amount (signed), balance_before, balance_after, reward_id, reward_name, spend, note, user: {id, name}\|null, created_at}` |
| POST | `/loyalty/cards/{id}/adjust` | loyalty.manage | `Idempotency-Key`; `{amount (±, not 0), reason (3–500)}` → `{data: Event, card: Card}`; never below zero |
| POST | `/loyalty/cards/{id}/block`, `/unblock` | loyalty.manage | `{reason?}` → `{data: Card}` |
| POST | `/loyalty/cards/{id}/link` | loyalty.manage | E-mails the guest a new card link (the old one stops working) → `202` |
| POST | `/loyalty/scan` | loyalty.stamp | `{code}`: the scanned QR, or the 8-digit card number typed by staff → `{data: Card}` |
| POST | `/loyalty/earn` | loyalty.stamp | `Idempotency-Key`; `{code, count?}` for stamps (1–`LOYALTY_MAX_STAMPS_PER_VISIT`, default 1) or `{code, spend}` for points (bill in minor units, ≤ `LOYALTY_MAX_SPEND`; points = ⌊spend × points_per_unit / 100⌋) → `{data: Event, card: Card}` |
| POST | `/loyalty/redeem` | loyalty.stamp | `Idempotency-Key`; `{code, reward_id}` → `{data: Event, card: Card}`; `422 LOYALTY_BALANCE_INSUFFICIENT` |

**Apple Wallet** (when `APPLE_PASS_*` is set; see DEPLOYMENT.md)

| Method | Path | |
|---|---|---|
| POST | `/loyalty-card/apple-wallet` | `{token}` (the card link's) → `{data: {url}}`: a signed link, valid 5 minutes, to the `.pkpass`; `404` when Wallet is not set up or the token is unknown. The card view (`POST /loyalty-card`) says `wallet.apple: true\|false` |
| GET | `/loyalty-card/{card}/apple-wallet?expires&signature` | The pass (`application/vnd.apple.pkpass`): the card's QR, balance, the stamp strip, rewards and terms, signed with the Pass Type ID certificate; `403` without a valid signature |
| POST, DELETE | `/wallet/v1/devices/{deviceLibraryId}/registrations/{passType}/{serial}` | Apple's PassKit web service (`Authorization: ApplePass <token>` from the pass; `401` otherwise). POST `{pushToken}` → `201` new, `200` known |
| GET | `/wallet/v1/devices/{deviceLibraryId}/registrations/{passType}?passesUpdatedSince=` | `{serialNumbers, lastUpdated}` or `204` |
| GET | `/wallet/v1/passes/{passType}/{serial}` | The latest pass; `304` with `If-Modified-Since` |
| POST | `/wallet/v1/log` | Wallet's error log → `200` |

Every change of a card's balance, visits or status, and of its program's name, colour, rule, terms or rewards,
pushes the iPhones holding the pass (APNs, queued); a token Apple reports gone is forgotten. A blocked card or an
archived program shows the pass as void.

**Google Wallet** (when `GOOGLE_WALLET_*` is set; see DEPLOYMENT.md)

| Method | Path | |
|---|---|---|
| POST | `/loyalty-card/google-wallet` | `{token}` (the card link's) → `{data: {url}}`: the "Add to Google Wallet" link (`https://pay.google.com/gp/v/save/<JWT>`, RS256 with the service account, carrying the program's LoyaltyClass and the card's LoyaltyObject); `404` when not set up or the token is unknown. Marks the card as in Google Wallet. The card view says `wallet.google: true\|false` |
| GET | `/wallet/google/programs/{program}/logo.png?v&signature` | The program logo Google shows (660×660: the restaurant logo on white, or the stamp icon); `403` unsigned |
| GET | `/wallet/google/cards/{card}/hero.png?v&signature` | The stamp row (1032×336, stamp programs); `403` unsigned |

Ids: class `<issuer>.program-<uuid>`, object `<issuer>.card-<uuid>`. After a booking, block or program change the
object (and on a program change the class) is written with the Wallet REST API (queued, `PUT`); Google updates the
phone. Cards never added (`404`) are skipped.

The same `Idempotency-Key` with the same request answers the first booking again; scan, earn and redeem share the
presentment rate limits, and failed scans count towards `PRESENTMENT_THROTTLED`. Roles: owners have all three
permissions, managers `loyalty.view` and `loyalty.stamp`, waiters `loyalty.stamp`.

### Platform administration `[platform.restaurants.manage]`

Platform administrators operate restaurants; they never act inside a restaurant and never touch vouchers.

| Method | Path | |
|---|---|---|
| GET | `/admin/stats` | `restaurants_total, restaurants_active, restaurants_archived, vouchers_total, vouchers_active, transactions_this_month, volume_sold_this_month` |
| GET | `/admin/restaurants?search=&status=active\|suspended\|archived` | Each with `owner {…, invitation}` and `archived_at` |
| POST | `/admin/restaurants` | `{name, slug?, …, currency? (EUR, CHF, USD, GBP), owner: {name, email, password?}}` — creates the restaurant and the owner account and sends the invitation → `201 {data, owner}` |
| GET | `/admin/restaurants/{id}` | Also archived ones: `{data, users[], business_data {vouchers, transactions, customers}}` |
| PATCH | `/admin/restaurants/{id}` | Profile fields, `plan`, `currency` |
| POST | `/admin/restaurants/{id}/suspend` `{reason}` · `/reactivate` | "Disable" / "Enable" |
| POST | `/admin/restaurants/{id}/archive` `{reason?}` · `/restore` | Archive = soft delete: hidden, users and devices locked out, data kept |
| DELETE | `/admin/restaurants/{id}` | `{confirm: "<slug>"}` — permanent; `409 RESTAURANT_NOT_DELETABLE` (counts in `context`) when vouchers, transactions or customers exist. The audit trail is kept |
| POST | `/admin/restaurants/{id}/invitation` · `/admin/restaurants/{id}/users/{user}/invitation` | `{name?, email?}` — a new invitation (the previous link stops working; corrects a mistyped address). Sent from the queue: `202` while queued, `200` when sent, `422 INVITATION_NOT_DELIVERED` when the mail server refused it or the platform only logs e-mails; `409 INVITATION_NOT_POSSIBLE` for accepted, disabled or archived accounts |
| POST | `/admin/restaurants/{id}/owners` | platform.restaurants.manage | `{name, email}` — invites a new owner (handover, or the only owner lost access); the previous owner stays until the new one deactivates them → `201 {data: User}` |
| GET | `/admin/api-tokens?restaurant_id=&active=` | Every restaurant's tokens, integration and device (`kind`) |
| POST | `/admin/api-tokens/{id}/revoke` | Incident response |
| GET | `/admin/audit-logs?restaurant_id=&action=` | `[platform.audit.view]`, action = prefix |
| GET | `/admin/security-alerts?status=open\|acknowledged&severity=warning\|high\|critical` | `[platform.audit.view]` — fraud and attack alerts (`rule`, `severity`, `subject`, `occurrences`, first/last event `seq` for the JSONL export); open ones first |
| POST | `/admin/security-alerts/{id}/acknowledge` | `[platform.audit.view]` `{note}` |
| GET / PUT | `/admin/system-settings` | `[platform.settings.manage]` — PUT `{settings: [{key, value}]}` |
| GET | `/admin/modules` | `[platform.settings.manage]` → `{modules: [{key, setting, enabled}], outstanding_voucher_balance {<currency>: minor}}`; switch with PUT `/admin/system-settings` (`modules.<key>`) |
| PUT | `/admin/restaurants/{id}/modules` | `{vouchers?, cards?, loyalty?}` (booleans) → `{modules {…}, enabled[], outstanding_voucher_balance}`; audited as `restaurant.modules_updated` |
| GET | `/admin/mail` | `[platform.settings.manage]` → `{mailer, delivers, from_address, from_name, host, port, problem}` (no credentials) |
| POST | `/admin/mail/test` | `[platform.settings.manage]` `{to?}` — test e-mail to `to` or the signed-in administrator; the recipient is validated first (with `MAIL_VERIFY_DOMAINS`, its domain must have a mail server). `422 MAIL_RECIPIENT_REJECTED` (550–553), `422 MAIL_NOT_DELIVERED` for other failures |

Invitations: the account exists from the start with an unknown random password. The e-mail carries a single-use
token of the `invitations` password broker (own table `invitation_tokens`, stored hashed, valid 72 h; a new
invitation replaces it). Choosing a password with `POST /auth/reset-password` activates the account
(`user.invitation_accepted` in the audit log). Every attempt is recorded in `notification_logs`
(`template_key = staff_invitation`). The e-mail uses the restaurant's language when a translation exists
(`de-*` → `de`, `en-*` → `en`), otherwise `MAIL_LOCALE` (default `de`). Wording:
`backend/lang/<locale>/invitation.php` and `backend/lang/<locale>.json`; a new language is added to
`giftcard.mail_locales`.

### Personalisation station `[platform.cards.personalize]`

The internal station personalises the blank NTAG 424 DNA chips of a batch while the batch is `in_production`
(every batch is personalised in house: card keys never leave the key provider). The server builds every APDU (keys never
leave it); the phone relays them round by round and stops at the first answer whose status word is not `9000`,
`9100` or `91AF`, sending the answers it has.

```http
POST /admin/card-batches/{batch}/personalizations
{ "rf_uid": "04A39493CC8680" }                       // the chip's 7-byte UID from anticollision
→ 200 { "data": { "personalization": "01J…", "stage": "auth", "commands": ["00A4…", "908D…", "9071…"],
                  "expires_in": 60, "card": { "card_number": "B-2026-001-0001", "state": "manufactured" } } }

POST /admin/personalizations/{personalization}
{ "responses": ["9000", "9100", "<16 bytes>91AF"] } // hex, with status words, same order as `commands`
→ 200 next round (`stage` auth2, versions, script, qa) … until `stage: done`, `personalization: null`,
      `card.state: qa_passed`
```

`GET /admin/station/batches` lists the batches the station may take:
`[{id, batch_code, restaurant, quantity_ordered, registered, qa_passed}]`.

Rounds: register the chip (`manufactured`), check NXP's originality signature of its UID (Read_Sig, ECDSA
secp224r1; a chip that is not a genuine NTAG 424 DNA becomes `qa_failed` with reason `not_genuine` and never gets
keys), write the NDEF tap URL, AuthenticateEV2First K0 (factory key, or the
card's own K0 when the chip was keyed before), GetKeyVersion 1–3, ChangeFileSettings (SDM: encrypted PICCData
under K1, MAC under K2) and ChangeKey K1, K2, K3, K0 (only keys not yet at version 01; K0 last) → `personalized`;
then a guest-style read (SUN verified, counter stored) and a K3 challenge → `qa_passed`. Each round is valid 60 s
and single use. A failed round is `422 CARD_PERSONALIZATION_FAILED` (`context.reason`, e.g. `auth:91AE` for a chip
with unknown keys, `expired`, `already_personalized`, `batch_not_in_production`); tapping the chip again resumes
safely. Every step is a `card.personalize` security event.
