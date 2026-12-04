# Setup guide

How to run the loyalty platform locally, connect real Apple Wallet and Google Wallet credentials,
and go to production. Commands are for Windows + Laragon unless noted; they work the same on
macOS/Linux with the usual path changes.

## 1. Local run

Requirements: PHP 8.4 (with `gd`, `openssl`, `zip`, `intl`), Composer, Node 20+, MySQL 8, Redis.
Laragon ships all of them.

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed   # demo data when APP_ENV=local
npm run build                       # or `npm run dev` while editing the UI
```

Open `http://loyalty.test` (Laragon) or run `php artisan serve`.

Two background processes do the asynchronous work. Keep them running in their own terminals:

```powershell
php artisan queue:work redis --queue=wallet,default   # wallet sync, reward emails, card-link emails
php artisan schedule:work                             # nightly reward expiry (loyalty:expire-rewards)
```

### Demo accounts

`php artisan db:seed` (or `migrate:fresh --seed`) prints these. The password for all of them is `password`.

| Email | Role |
|---|---|
| `admin@loyalty.test` | Platform admin (sees every business under **Businesses**) |
| `owner@lumiere.test`, `manager@lumiere.test`, `staff@lumiere.test` | Lumière Salon (Arabic by default) |
| `owner@brewlab.test`, `manager@brewlab.test`, `staff@brewlab.test` | Brew Lab Coffee (English) |

Each business has 2 programs with services, 40 customers and 60 days of stamps and rewards.

### Email in development

With `MAIL_MAILER=smtp` and `MAIL_PORT=1025`, run a local catcher such as Mailpit and open its web
inbox. Or set `MAIL_MAILER=log` to write mails to `storage/logs/laravel.log`.

### The scanner camera needs HTTPS

Browsers only open the camera on `https://` pages (or `localhost`). On a phone, reach the app
through a tunnel (section 4). Without one the scanner still works by typing the code.

## 2. Environment keys

| Key | Meaning |
|---|---|
| `APP_URL` | Public base URL. Used in card links, poster QR codes, the Apple web service URL and Google origins. |
| `DB_*` | MySQL connection (`loyalty` database). |
| `REDIS_CLIENT=predis`, `REDIS_*` | Redis for queue and cache. `predis` avoids needing the phpredis extension on Windows. |
| `QUEUE_CONNECTION=redis` | Wallet jobs run on the `wallet` queue, mail on `default`. |
| `CACHE_STORE=redis` | Rendered strip images, Google tokens, rate limits. |
| `MAIL_*` | Outgoing mail: reward emails, card links, staff invitations. |
| `APPLE_PASS_TYPE_ID` | Pass Type ID, e.g. `pass.com.example.loyalty`. |
| `APPLE_TEAM_ID` | 10-character Apple Developer Team ID. |
| `APPLE_PASS_CERT`, `APPLE_PASS_KEY`, `APPLE_PASS_KEY_PASSWORD` | PEM certificate and private key of the Pass Type ID certificate. Default location `storage/app/private/wallet/apple/`. |
| `APPLE_WWDR_CERT` | Apple WWDR G4 intermediate, PEM. |
| `APPLE_WEB_SERVICE_URL` | Defaults to `${APP_URL}/api/apple`. Must be HTTPS for devices to register for updates. |
| `APPLE_APNS_HOST` | `https://api.push.apple.com` (production passes). |
| `APPLE_ORGANIZATION_NAME` | Shown on the pass and in Wallet's settings. |
| `GOOGLE_WALLET_ISSUER_ID` | Numeric issuer ID from the Google Pay & Wallet Console. |
| `GOOGLE_WALLET_SERVICE_ACCOUNT` | Path to the service-account JSON key. Default `storage/app/private/wallet/google/service-account.json`. |
| `GOOGLE_WALLET_ORIGINS` | Comma-separated sites allowed to show the Save button. Defaults to `APP_URL`. |

A platform with any key missing is **off**: its button is hidden, its endpoints answer `503 wallet_not_configured`,
and no sync jobs run for it. Check the state at any time:

```powershell
php artisan wallet:doctor          # offline checks; exit code 1 if anything is missing or wrong
php artisan wallet:doctor --live   # also gets a Google token and reads the issuer
```

It never prints keys, passwords or certificate contents.

## 3. Apple Wallet

You need a paid Apple Developer account.

1. **Pass Type ID.** In [Certificates, Identifiers & Profiles](https://developer.apple.com/account/resources/identifiers/list/passTypeId),
   go to Identifiers → **+** → Pass Type IDs and register e.g. `pass.com.example.loyalty`.
   Put it in `APPLE_PASS_TYPE_ID`.
2. **Team ID.** Shown under Membership details. Put it in `APPLE_TEAM_ID`.
3. **Private key and CSR.** Create them with OpenSSL (or with Keychain Access → Certificate Assistant
   on a Mac, then skip to step 5's `.p12` variant):
   ```bash
   mkdir -p storage/app/private/wallet/apple && cd storage/app/private/wallet/apple
   openssl req -new -newkey rsa:2048 -nodes -keyout pass.key -out pass.csr \
     -subj "/emailAddress=you@example.com/CN=Loyalty Pass/C=KW"
   ```
4. **Certificate.** Certificates → **+** → *Pass Type ID Certificate*, choose your Pass Type ID, upload
   `pass.csr`, download `pass.cer`.
5. **Convert to PEM:**
   ```bash
   openssl x509 -inform DER -in pass.cer -out pass.pem
   ```
   If you exported a `.p12` from Keychain instead:
   ```bash
   openssl pkcs12 -legacy -in Certificates.p12 -clcerts -nokeys -out pass.pem
   openssl pkcs12 -legacy -in Certificates.p12 -nocerts -out pass.key   # asks for a key password → APPLE_PASS_KEY_PASSWORD
   ```
6. **WWDR G4.** Download *Worldwide Developer Relations – G4* from
   [apple.com/certificateauthority](https://www.apple.com/certificateauthority/) and convert:
   ```bash
   openssl x509 -inform DER -in AppleWWDRCAG4.cer -out wwdr.pem
   ```
7. Run `php artisan wallet:doctor`. Apple should show all green except, locally, the HTTPS warning.
8. **Try it on an iPhone.** Start a tunnel (section 4), set `APP_URL` to the tunnel's `https://` URL, run
   `php artisan config:clear`, open a customer's card page on the iPhone in Safari and tap
   **Add to Apple Wallet**. Stamp the card in the scanner: within seconds the pass updates and
   shows a notification when a reward is earned.
9. **Debugging.** On a Mac, open Console.app, select the iPhone and filter by `passd`. Rejected passes
   and web-service errors appear there. The app logs Apple's own error reports to the `wallet` log
   channel (`storage/logs/wallet-YYYY-MM-DD.log`, kept 14 days).

## 4. A public HTTPS URL for testing (ngrok)

```powershell
ngrok http --host-header=loyalty.test 80
```

Copy the `https://….ngrok-free.app` URL into `APP_URL`, then `php artisan config:clear`. Restart
`queue:work` so jobs pick up the new URL. Apple devices, Google's servers and phone cameras all need this.

## 5. Google Wallet

1. In [Google Cloud Console](https://console.cloud.google.com/), create a project and **enable the
   Google Wallet API**.
2. IAM → Service accounts → create one, then Keys → *Add key* → JSON. Save it as
   `storage/app/private/wallet/google/service-account.json`.
3. In the [Google Pay & Wallet Console](https://pay.google.com/business/console), open Google Wallet API
   and copy the **issuer ID** into `GOOGLE_WALLET_ISSUER_ID`.
4. In the same console, Users → invite the service account's email with the *Developer* role.
5. While the issuer is in **demo mode**, only accounts added under *Test accounts* can save passes. Add
   your Google account there.
6. Run `php artisan wallet:doctor --live`. It should get a token and read the issuer.
7. Open a card page and tap **Add to Google Wallet**. The app creates the class and object, then
   sends you to Google's save page.
8. When ready for real customers, request **publishing access** in the console (Google reviews the
   pass design and your site).

## 6. Wallet badges

Apple and Google require their official badge artwork. Download it as described in
[`public/wallet-badges/README.md`](../public/wallet-badges/README.md). Until then, the card page shows
a plain text button.

## 7. Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, `php artisan optimize`.
- [ ] `php artisan wallet:doctor` exits 0 (Apple web service URL is HTTPS).
- [ ] Queue worker under a supervisor (systemd/Supervisor) with `--queue=wallet,default`. On Linux,
      Laravel Horizon is a good replacement (it needs `pcntl`, so not on Windows).
- [ ] Scheduler: a cron entry `* * * * * php artisan schedule:run`.
- [ ] `storage/app/private/wallet` readable only by the web/queue user (`chmod 700`), never in git
      (already in `.gitignore`), and included in encrypted backups.
- [ ] Database and `storage/app/public` (logos) backed up daily. Keep `APP_KEY` safe: card tokens are
      encrypted with it and cannot be recovered without it.
- [ ] Apple certificate expiry in your calendar (`wallet:doctor` warns 30 days before).
- [ ] Real mail transport (SES, Postmark, SMTP) with SPF/DKIM for the from-domain.

## 8. What is verified here, and what needs live credentials

| Area | Verified in this repo | Needs live credentials / devices |
|---|---|---|
| Stamps, rewards, redemption, cooldowns, daily caps, idempotency | Automated tests (MySQL and SQLite) | — |
| Scanner (web) and scan API | Automated tests + manual run | Camera on a phone needs HTTPS |
| `.pkpass` structure and signature | Built and signed with a test certificate chain; `openssl smime -verify` succeeds | Install on an iPhone with your real Pass Type ID certificate |
| Apple web service (register, updates, log) | Automated tests of every endpoint | A device calling it over HTTPS |
| APNs push | Request format tested with a fake HTTP client | Real push with your certificate |
| Google class/object/save link | Requests and JWT tested against fakes | Issuer, service account and a test account |
| Emails | Content tested; sent through the queue | A real mail transport |
