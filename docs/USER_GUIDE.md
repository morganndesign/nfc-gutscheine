# User guide

One page per role. Print the waiter page and leave it at the till for the first week.

A guest pays with a **voucher**: a printed sheet (or a photo or PDF of it on their phone) with a QR code. The QR
code is the voucher: whoever holds it can spend it, like cash. The sheet shows the restaurant, not the voucher
number and not the value.

**Signing in to the dashboard:** e-mail and password, then a **6-digit code** sent to your e-mail address (valid
for 10 minutes; **Send a new code** if it does not arrive). After the code, that browser does not ask for a code
for 15 days. A new password signs you out everywhere and every browser asks for a code again.

**Signing in to the waiter app:** e-mail and password, then the **6-digit code** from the e-mail — on every sign-in,
for every role. The phone then stays signed in until the app is **updated**: after each update the app asks for
the password and a new code again. 15 wrong codes within an hour lock the account for 60 minutes. If e-mail is down,
the platform team can hand out a code from the server (`php artisan auth:login-code`, see DEPLOYMENT).

**Changing an e-mail address** in Team signs that person out everywhere (browsers and app); changing your own
address needs your current password.

---

## Waiter: redeem a voucher

In the **GiftCard Waiter** app (Android or iPhone), or in a browser under **Redeem** (`/waiter`) on a device with a
camera:

1. Press **Scan voucher** and point the camera at the QR code — printed or on the guest's phone.
2. The app shows the balance. **Type the amount** on the keypad (`2 4 9 0` → € 24,90) or use the full balance.
3. Press **Redeem**. The green check mark shows the remaining balance for the guest.
4. Press **Scan next voucher**.

A scan is valid for 60 seconds. If it takes longer, the app asks you to **Scan again**; the amount you typed is kept.

| You see | What to do |
|---|---|
| **More than the balance** | Redeem the balance and collect the rest in cash or by card. |
| **Not a voucher of this restaurant** | The code is not valid here. Ask the guest for another voucher or get a manager. |
| **Voucher blocked** / **Voucher expired** | Do not accept the voucher. Get a manager. |
| **Limit for this voucher reached** / **At most … more with this voucher today** | The restaurant's limits apply. Get a manager. |
| **Too many scans** | Wait a moment, then scan again. |
| **Connection interrupted – checking …** | Keep the guest waiting a moment. The app checks whether the redemption was booked. Nothing is ever booked twice. |
| **Redemption not confirmed yet** | The app checks it automatically. The same voucher can be redeemed again only after the check. |
| **Service not available right now** | The problem is not the voucher. Try again in a moment. |

**Recent** (top bar) lists this phone's redemptions of the day. A wrong amount is reversed by a manager in the
dashboard.

---

## Manager: everyday voucher work

| Task | Where |
|---|---|
| Sell a voucher at the desk | **Vouchers → Sell voucher**. Value, how the guest paid (**Cash**, **Card terminal** with the receipt number, **Bank transfer** with the reference), optionally the customer, the recipient ("for Anna"), a personal message from the buyer (up to 300 characters, printed on the voucher and its PDF) and internal notes → **Sell voucher** → **Print voucher**. Print it (or save it as PDF) right away: the QR code is shown only once. |
| Sell a voucher in the app | Managers and owners: **Sell voucher** on the ready screen → value → payment → optional guest e-mail → print with the phone's print dialog (AirPrint or the Android print service). |
| Find a voucher | **Vouchers**, then search by voucher number, customer, recipient or note, or filter by status. |
| Reload a voucher | Open the voucher → **Reload** → amount and payment. |
| Lost printout, stolen or suspicious voucher | Open the voucher → **⋯ → Block voucher** with a reason. From then on it cannot be redeemed. **Unblock** is in the same menu. |
| Wrong amount booked | **Transactions** or the voucher's history → **Reverse**. The correction is a new line; nothing is changed or deleted. |
| Edit customer, recipient, message, notes | Open the voucher → **⋯ → Edit details**. |
| Guest lost the e-mailed voucher | Open the voucher → **⋯ → New QR code**, tick **Also e-mail the new voucher to the guest**: the new voucher goes out as a PDF, the old QR stops at once. |
| Hand out a gift card bought online | App: **Menu → Hand out an online card** → scan the QR from the guest's e-mail → hold a new card from stock to the phone. The card takes over the balance; the e-mailed QR stops working. Not within 24 hours of the payment (the app says from when), and only once. **Settings → Online-Shop** lists the cards still to hand out. |

---

## Owner: the numbers and the rules

- **Outstanding balance**: money guests can still spend with you (your open liability), and on how many vouchers.
- **Revenue this month**: vouchers sold plus reloads, compared with last month.
- **Redeemed this month**: what guests paid with vouchers (and today's amount).
- **Vouchers**: sold in total and this month; active, empty, blocked and expired.
- **Recent activity**: the latest bookings. **Transactions** is the full ledger.
- **Exports**: **Vouchers → Export CSV** and **Transactions → Export CSV** open directly in Excel (Austrian number
  format); the transaction export includes the payment method.
- **Loyalty** (dashboard and app): value for regulars without payment, always with a reason (e.g. "regular guest, October"). A voucher becomes a loyalty voucher only when it is **sold** as Loyalty (a new voucher or a new card); only a loyalty voucher can be topped up with Loyalty again, and a loyalty voucher or card is topped up with Loyalty only — no payment and no receipt number, just the reason (only owners and the managers they allow). A paid voucher or card never becomes a loyalty one — the server refuses it. Owners always give loyalty; in **Team → Loyalty vergeben** the owner chooses which managers may too (effective at once, recorded in the audit log). Waiters never. Loyalty vouchers carry a **Loyalty** badge and can be filtered in **Vouchers**; loyalty value is not revenue, is listed separately in the cash-up and is never paid out.
- **Expiry**: vouchers have no expiry unless you set a validity (at least 36 months) under **Settings → Vouchers**.
  An expired voucher keeps its balance. **⋯ → Expire now** (with a reason) and **⋯ → Reinstate** (with a new last
  valid day or none) are for owners.
- **Lost phone**: **Devices → Revoke**. That phone is signed out and can no longer redeem, effective immediately.
- **Team**: invite managers and waiters. Each person gets their own 72-hour invitation link. Never share logins:
  every booking carries the person's name and the device.
- **Who sells vouchers** (**Team → Gutscheine verkaufen**): owners always; for every manager and waiter the owner has a
  switch. It covers selling and topping up, in the dashboard and the app, takes effect at once and is recorded in the
  audit log. Unless changed, managers may sell and waiters may not. A new role starts from that default again.
- **Settings → Vouchers**: minimum value, maximum balance, maximum per redemption, maximum per voucher and day,
  redemptions per voucher and hour, validity, reloads, partial redemption, customer e-mails, brand color, e-mail
  footer.
  With partial redemption off, the maximum per redemption must be at least the maximum balance (otherwise a
  voucher could never be redeemed); the form refuses anything else.
- **Cancel a sale** (voucher page ⋯, booked by mistake): offered only while the voucher is unused and sold today;
  the seller themself only within 15 minutes, after that another manager or the owner. If the answer is lost,
  confirm again with the same reason — it is never booked twice. A cancelled loyalty sale sends the guest no
  "refunded" e-mail.
- **Gift cards** (app **Cards → Find card**, dashboard **Cards**): **Suspend** a lost or stolen card at once — it
  no longer pays. A found card is **resumed only in the app, with the card held to the phone** (nobody can resume
  a card that is not at the till). A card of a compromised batch cannot be resumed: **Replace** it, the balance
  moves to the new card. A lost or stolen card is replaced by the owner. When the card's voucher is blocked or
  expired, the card says so; topping it up is refused right after the tap, before any amount is typed.
- **Cancelled card sale**: the card goes back to stock and can be sold again (a refund takes it out of service).
- **Card orders**: you get an e-mail when GiftCard Pro accepts or declines an order and when the cards are shipped.
- **Sign out everywhere** (**Account**): ends every other sign-in of yours (phones and browsers), e.g. after a
  lost phone or a shared computer. This browser stays signed in.
- **Online shop** (**Settings → Online-Shop**, owners): **Connect with Stripe** opens Stripe's own setup for your
  restaurant's Stripe account (you never enter keys here; the money goes straight to your account, Stripe pays it
  out). Once Stripe allows payments, choose the amounts (at most 250 €), whether guests may type their own amount and
  order a gift card to pick up, add the links to your terms and imprint, and switch the shop on. The share card has
  your shop link (`…/g/your-restaurant`), a button snippet for your website and a QR code for flyers or the table.
  Online vouchers carry an **Online** badge. They are never cancelled at the till: **Refund** sends the money back
  to the guest's card through Stripe (money loaded later at the till goes back in cash or by transfer). If a guest
  disputes the payment with their bank, the voucher is blocked at once and you get an e-mail.
- **POS systems** (**Settings → POS systems**, owners): if your till system works with GiftCard Pro, waiters
  redeem vouchers and gift cards right in the till app (tap the card at the till, the balance comes off the bill).
  **Create connection code** and give the code to your POS provider (valid 24 hours, once). You get an e-mail as soon
  as a POS system is connected. Codes not used yet are listed there: **Revoke** one you gave to the wrong company.
  Each till then appears under **Devices**; rename it or revoke a lost one there. **Disconnect** stops all tills of
  that system at once. In the transactions the waiter's name from the till is shown, else the till.
- **Cash-up**: "Korrigierte bezahlte Aufladungen" is a correction of a booking error, not a payout. Loyalty value
  is never counted as money (also not in the CSV exports, which show it in their own "Loyalty value" column).

---

## Guests

Guests keep the printed sheet (or a photo of it) and show it when they pay. If they gave an e-mail address at the
sale of a printed voucher, the receipt (value, restaurant, date, how it was paid) carries the voucher itself as a PDF
attachment with its QR code — treat that e-mail like cash. A gift card sale only gets the receipt: the card is the
voucher. Before a validity ends, guests get a reminder. The e-mail text never contains the QR code, the voucher
number, a link or the current balance. If a QR code may have been copied, issue a new one: the old one stops working.
To learn the balance, guests ask the restaurant.

**Buying online**: on the restaurant's shop page the guest picks an amount, optionally a recipient and a message,
enters their e-mail, accepts the restaurant's terms and pays on Stripe's page (card, Apple Pay, Google Pay, EPS).
The voucher arrives as a PDF by e-mail within seconds. A guest who ordered a gift card shows that e-mail's QR code at
the restaurant (from the next day) and gets the card; from then on only the card pays.
