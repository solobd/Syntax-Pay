<p align="center">
  <img src="src/assets/img/logo-transparent.png" alt="Syntax Pay" width="240">
</p>

<h1 align="center">Syntax Pay</h1>

<p align="center">
  <strong>Self-hosted payment verification gateway for bKash, Nagad, Rocket and Upay</strong><br>
  by Syntax Studio BD
</p>

<p align="center">
  <img src="https://img.shields.io/badge/license-MIT-green" alt="MIT License">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/MySQL%20%2F%20MariaDB-supported-4479A1" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/hosting-shared%20hosting-blue" alt="Shared hosting">
</p>

The customer sends money via bKash / Nagad / Rocket / Upay, an SMS arrives on
the merchant phone, the companion app forwards it to this server, the server
matches method + merchant account + TrxID + amount, and once verified it
notifies the integrating site through an HMAC-signed webhook. It works with
any system through a generic REST API — nothing is hardcoded to a specific
site. No Composer, no Node, no daemons: ordinary PHP/MySQL shared hosting is
enough.

> The design was inspired by PipraPay. No PipraPay code, schema or
> templates are used.

## Screenshots

<p align="center">
  <img src="docs/screenshots/checkout-mobile.png" alt="Checkout page on mobile" width="300">
  &nbsp;&nbsp;
  <img src="docs/screenshots/dashboard-mobile.png" alt="Admin dashboard on mobile" width="300">
</p>

<p align="center"><em>Checkout page (Bengali/English) and admin dashboard on mobile. Sample data.</em></p>

![Checkout page on desktop](docs/screenshots/checkout-desktop.png)

*Checkout page on desktop — method cards, exact amount, countdown and TrxID submission.*

![Admin dashboard](docs/screenshots/dashboard-desktop.png)

*Admin dashboard — verified totals, pending payments and recent activity.*

![Payments](docs/screenshots/payments-desktop.png)

*Payments — filter, search and manual verify / reject / expire / delete actions.*

![Documentation](docs/screenshots/documentation-desktop.png)

*Built-in integration documentation with copyable curl and PHP examples.*

![Settings](docs/screenshots/settings-desktop.png)

*Settings — site options, checkout expiry, method toggles and maintenance mode.*

## Features


- Installer (creates database + admin, then locks itself)
- Admin panel: dashboard, payments, review queue, Paste SMS, gateway
  accounts, devices, API keys, webhooks, audit logs, Documentation and
  Settings (site name/URL, checkout expiry, default language, method
  on/off toggles, maintenance mode, session and cron status). The
  in-panel Documentation page explains step by step, in Bengali with
  copyable curl/PHP examples, the integration steps, API requests and
  webhook handling
- Checkout page in Bengali and English (method cards with logos, merchant
  number + copy, exact amount, TrxID submission, countdown, live status)
- REST API: create payment, payment status, device pairing, device config,
  signed SMS submission, health
- SMS parsers for bKash and Nagad written from real sample SMS; strict
  generic parsers for Rocket and Upay (doubtful SMS go to manual review,
  never auto-verified)
- Admin **Paste SMS**: paste an SMS, it is parsed for method / amount /
  TrxID and matched with the same rules as a device-forwarded SMS
- Webhook with HMAC signature, `event_id` idempotency and cron retries,
  plus a sample receiver in `examples/webhook-receiver.php`
- Cron: payment expiry, webhook retries, nonce/rate-limit cleanup
- Fonts bundled locally (no CDN): Anek Bangla for Bengali text, Noto Sans
  for English and digits, selected per character with `unicode-range`
- Admin login session lasts 30 days (secure, HttpOnly cookie; session data
  in `storage/sessions/`, outside the web root)
- Admin actions with a polished confirmation popup (no browser dialogs):
  payments can be verified, rejected, expired or deleted by hand from
  Payments, the Review Queue and the dashboard; gateway accounts,
  devices (revoke + delete), API keys (disable/enable + delete),
  webhooks and SMS records can be removed the same way. Deleting a
  verified payment warns that a delivered webhook cannot be recalled,
  queued webhook deliveries are cancelled, and every action is
  audit-logged with a snapshot of what was removed

## Android companion app

The merchant phone runs the **Syntax Pay Companion** Android app. When a
money-received SMS from bKash, Nagad, Rocket or Upay arrives on that
phone, the app forwards it to the Syntax Pay server with a signed
request, and the server verifies the matching payment automatically.
Only new SMS from the approved payment sender IDs are forwarded — the
existing inbox is never read or uploaded. Forwarding can be switched
off inside the app at any time; while it is off, no SMS leaves the
phone.

**Download:** [Syntax-Pay-Companion-v6.0.0.apk](https://github.com/solobd/Syntax-Pay/releases/download/v1.0.3/Syntax-Pay-Companion-v6.0.0.apk)
(5.4 MB, Android 8.0 or newer) — also listed on the
[Releases](https://github.com/solobd/Syntax-Pay/releases) page.

Install and pair:

1. Download the APK on the merchant phone and install it. Android may
   ask to allow installs from the browser or file manager — this is
   normal for an APK installed outside Google Play, because Play
   restricts SMS permissions.
2. In the Syntax Pay admin panel, open **Devices** and generate a
   pairing code (valid for 10 minutes, single use). The page shows the
   server address and the code together, with copy buttons.
3. Open the app, enter the server address and the pairing code, and
   grant the SMS and notification permissions when asked. The SMS
   permission is needed so the app can detect incoming payment SMS;
   the notification permission is used for the forwarding status and
   delivery results.
4. In admin **Devices**, tick the trusted gateway accounts for that
   phone. SMS from a trusted account can verify payments; anything
   else waits in the Review Queue.
5. Keep the phone online and exclude the app from battery
   optimisation, so Android does not stop it in the background. The
   app shows connection status, last sync and pending count, queues
   SMS while offline and retries automatically.

Without the companion app, payments can still be verified from admin
**Paste SMS** by submitting the merchant phone SMS there.

## Requirements

- PHP 8.1+ with pdo_mysql, openssl, curl, mbstring
- MySQL 5.7+ / MariaDB 10.3+
- Ordinary shared hosting. No Composer, no Node, no daemons.
- HTTPS strongly recommended (required for webhook URLs).

## Install

1. Upload the files and point the (sub)domain document root to `public/`.
   Example: subdomain `pay.example.com` with document root
   `/home/USER/pay/public`, files extracted into `/home/USER/pay/`.
2. Create a MySQL database and user in the hosting panel.
3. Open `https://pay.example.com/install` and complete the installer
   **immediately after uploading** — until installation finishes, the
   installer is open to whoever reaches it first. It creates the tables
   and admin account, writes `config/config.php` and locks itself.
   Use a long, unique admin password. To reinstall deliberately, delete
   both `config/config.php` and `config/install.lock` by hand first.
4. Add a cron job **every minute**:

   ```
   php /home/USER/pay/cron/run.php
   ```

   Or call the web trigger from a cron service, sending the key from
   `config/config.php` in an `X-Cron-Key` header (preferred, because
   query strings are written to server logs):
   `https://pay.example.com/cron/run` — `?key=CRON_KEY` also works for
   services that cannot set headers.

   Cron expires overdue payments and retries failed webhooks
   (after 1m, 5m, 15m, 1h, 6h).
5. In admin, add gateway accounts (bKash/Nagad/Rocket/Upay numbers),
   create a webhook, create an API key, and pair the merchant phone
   from **Devices** with the Android companion app (see
   "Android companion app" above).
6. Without the companion app, payments can be verified from
   **Paste SMS** by submitting the merchant phone SMS there.
7. The admin **Documentation** page contains the integration reference;
   site options are under admin **Settings**. Maintenance mode blocks
   checkout payment for everyone (including a signed-in admin) and new
   API payments; payment status and webhooks keep working. Admin login
   and the whole admin panel always stay open (with a red warning banner).

### Updating

Extract the new ZIP over the existing folder. `config/config.php` and the
install lock are not in the ZIP, so settings and data stay intact.
If file permissions become 660/770 after extraction and the site shows
404 or unstyled pages, set folders to 755 and files to 644.

## How verification works

1. The integrating site creates a payment through the API (a payment
   link can also be created in admin) and redirects the customer to the
   checkout URL.
2. The customer sends the exact amount to the merchant number shown and
   submits the Transaction ID on the checkout page.
3. The money-received SMS reaches the server (companion app or Paste SMS).
4. The payment is verified only when method, merchant account, TrxID and
   amount all match. Matching works whether the SMS arrives before or
   after the customer submits the TrxID.
5. The integrating site is notified through the webhook.

Only money-received SMS are accepted (Cash In, received, Money Received,
Add Money). Send Money, Cash Out, OTP and promo messages are ignored.
Anything mismatched or doubtful goes to the Review Queue for a human
decision — it is never auto-verified. The same TrxID can never verify
two payments, and a duplicate SMS never credits twice.

## API

Auth: `Authorization: Bearer sp_live_...` (create keys in admin → API Keys;
the plain key is shown once).

```http
POST /api/v1/payments
{
  "amount_paisa": 1550,
  "order_id": "INV-1001",
  "method": "bkash",
  "customer_name": "Customer Name",
  "customer_phone": "01712345678",
  "description": "Order INV-1001",
  "success_url": "https://example.com/thanks",
  "cancel_url": "https://example.com/cart",
  "webhook_url": "https://example.com/syntaxpay-webhook",
  "webhook_secret": "whsec_...",
  "expiry_minutes": 30
}
```

- `amount_paisa` is an integer (1550 = ৳15.50). `amount_taka: "15.50"`
  as a string is also accepted.
- `method` is optional; omit it to let the customer choose at checkout.
- `success_url` (alias `redirect_url`) is optional: after the payment is
  verified, the checkout page shows the success state and redirects the
  customer there automatically after a few seconds (with a "Go now"
  button). If it is omitted, the customer is redirected to the home page
  instead. `cancel_url` is shown as a return link if the payment expires
  unpaid. Both must be absolute `http://`/`https://` URLs (max 500
  characters, no credentials) — anything else is rejected with
  `400 VALIDATION`. The same fields exist on the admin **New Payment
  Link** form.
- Webhook: send `webhook_url` + `webhook_secret`, or `webhook_id` of a
  saved webhook, or set a default webhook on the API key.
- Returns `201` with `id`, `public_id`, `checkout_url`, `status`,
  `expires_at`. Same API key + `order_id` is idempotent: a repeat call
  returns the existing payment instead of creating a duplicate.

```http
GET /api/v1/payments/{id-or-public_id}   payment status (own payments only)
GET /api/v1/health                      { name, version, status, time }
```

One error format everywhere:
`{ "ok": false, "error": { "code": "...", "message": "..." } }`
Success: `{ "ok": true, "data": { ... } }`.

## Companion app contract

Everything the Android app needs is implemented on the server.

### 1. Pairing

Admin → Devices → **Generate pairing code** (single-use, valid 10 minutes).
The app sends the code once:

```http
POST /api/v1/devices/pair
{ "code": "A1B2C3D4E5", "device_name": "Merchant phone" }
```

Response `201`:

```json
{
  "ok": true,
  "data": {
    "device_id": "dev_...",
    "device_secret": "...",
    "device_name": "Merchant phone",
    "methods": ["bkash", "nagad", "rocket", "upay"],
    "sender_ids": ["bKash", "16247", "Nagad", "16216", "Rocket", "upay"],
    "server_time": "2026-12-31T10:00:00+06:00"
  }
}
```

Store `device_id` and `device_secret` in Android Keystore. The secret is
shown only here. A used or expired code returns `401 INVALID_PAIRING_CODE`.

### 2. Forwarding SMS

The app watches only new SMS from `sender_ids` and forwards each one:

```http
POST /api/v1/sms
X-Device-Id: dev_...
X-Timestamp: 1798686000
X-Nonce: unique-random-string
X-Signature: hex(HMAC-SHA256(device_secret, timestamp + "." + nonce + "." + rawBody))

{
  "sender": "bKash",
  "body": "You have received Tk 165.00 from 01XXXXXXXXX. ... TrxID ABC123XYZ0 ...",
  "client_id": "app-generated-unique-id",
  "received_at": 1798686000
}
```

- `client_id` makes retries safe: resending the same SMS returns
  `{ "duplicate": true }` instead of recording it twice. Keep the same
  `client_id` when retrying from the offline queue, but use a fresh
  `nonce` and timestamp for every attempt.
- Response `201` with `status`: `matched` (payment verified),
  `unmatched` (waiting for the customer to submit the TrxID),
  `review` (needs a human decision), or `ignored` (not money-received).
- Errors: `401` unknown/revoked device or bad signature,
  `401 STALE_TIMESTAMP` (clock skew over 5 minutes — sync device time),
  `409 REPLAY` (nonce reused), `429` rate limited (retry later).

### 3. Config refresh / revoke check

```http
GET /api/v1/devices/config
(signed like above, with an empty body)
```

Returns the current `methods` and `sender_ids`. Poll it occasionally and
on app start. `401` means the device was revoked in admin — stop
forwarding and ask the merchant to pair again.

### 4. Trusted accounts

SMS bodies do not name the merchant number, so in admin → Devices the
merchant ticks which gateway accounts each phone is trusted for. An SMS
from a paired phone then counts as received on those numbers. Without a
trusted account, matched SMS wait in the Review Queue instead of
auto-verifying.

## Webhook

On verification, Syntax Pay POSTs JSON to the webhook URL:

```json
{
  "event_id": "evt_...",
  "type": "payment.verified",
  "payment_id": 123,
  "public_id": "...",
  "order_id": "INV-1001",
  "amount_paisa": 1550,
  "currency": "BDT",
  "method": "bkash",
  "trx_id": "ABC123XYZ0",
  "verified_at": "2026-12-31T10:00:00+06:00"
}
```

Headers: `X-SyntaxPay-Event: payment.verified`,
`X-SyntaxPay-Timestamp`, and
`X-SyntaxPay-Signature: sha256=HMAC(secret, timestamp + "." + body)`.

Answer any 2xx quickly. Failed deliveries retry via cron after
1m, 5m, 15m, 1h, 6h, then are marked failed (see admin → Webhooks).
Treat `event_id` as an idempotency key: never credit twice.
Webhook URLs must be HTTPS on the standard port (443) and point to a
public address; private, reserved and IPv4-mapped addresses are
rejected, and delivery pins the validated IP so DNS cannot change
between check and connection. Custom webhook secrets must be at least
16 characters. See `examples/webhook-receiver.php` for a
complete sample receiver for PHP systems.

## SMS parsers

One folder per method in `plugins/` (`plugin.json` + a class implementing
`PaymentPlugin`); adding a method needs no core changes.

- **bKash** (`bKash`, `16247`): Cash In and "You have received" formats,
  written from real sample SMS.
- **Nagad** (`Nagad`): Money Received, Cash In Received and
  Add Money from Bank formats, written from real sample SMS.
- **Rocket** (`16216`, `Rocket`) and **Upay** (`upay`): no real sample
  yet, so the parsers are strict and generic — a clear money-received
  phrase, an amount next to that phrase, and a TxnID/TrxID are all
  required. Anything doubtful goes to manual review. When a real sample
  is available, tighten the parser to that exact format.

Device-forwarded SMS are parsed only when the sender ID belongs to a
known method; an SMS from an unknown sender goes to review, so a fake
SMS from a personal number cannot auto-verify a payment.

## Security

- Amounts are integer paisa, never float.
- `UNIQUE (method, trx_id)`; matching in a transaction with row locks.
- Verify only when method, merchant account, TrxID and amount all match;
  mismatches go to manual review, never auto-verified.
- Passwords hashed with `password_hash`; API keys stored hashed, shown once.
- Webhook/device secrets encrypted (AES-256-GCM), key in `config/config.php`
  outside the web root. Never commit or share `config/config.php`.
- Device pairing codes are single-use and expire in 10 minutes; devices can
  be revoked. HMAC + timestamp + nonce blocks replay.
- CSRF tokens on every admin/checkout form, output escaping everywhere,
  prepared statements for every query (no string-built SQL with input).
- Rate limiting on login, checkout TrxID submission, pairing, API keys
  and device SMS; request bodies are size-capped.
- Admin session cookie is HttpOnly, SameSite=Lax, Secure on HTTPS, with
  strict session-id mode and a hard 30-day expiry from sign-in.
- Security headers on every response, including a Content-Security-Policy
  that only allows this site's own scripts/styles.
- The installer stays locked while either `config/config.php` or
  `config/install.lock` exists, and installer errors do not expose
  database details.
- Secrets are never written to logs; admin actions are audit-logged.
- The code being public does not expose a live site: every secret
  (database password, encryption key, cron key, API keys, webhook and
  device secrets, admin password hash) is generated per installation
  and lives only on that server. Keep `config/config.php` backed up
  privately, keep HTTPS on, and apply updates promptly.

## License

MIT — see [LICENSE](LICENSE).

Copyright (c) 2026 Md Golam Rasul (Syntax Studio BD).

bKash, Nagad, Rocket and Upay names and logos are trademarks of their
respective owners. They are included only to identify the payment
methods at checkout and are not covered by the MIT license above.
Syntax Pay is not affiliated with or endorsed by those providers.

## Local development

```bash
php -S localhost:8000 -t public public/router.php
```

## Nginx

```nginx
root /path/to/syntax-pay/public;
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```
