# Digital Loyalty Platform: Design

Date: 2026-12-04
Status: draft, awaiting approval
Home once scaffolded: `C:\laragon\www\loyalty\docs\superpowers\specs\2026-12-04-loyalty-platform-design.md`

## 1. Intent

A multi-business SaaS for digital stamp cards. A business signs up, brands a loyalty
program, invites staff and enrolls customers. Each customer gets one card per program as a
real Apple Wallet pass and a real Google Wallet pass. Staff scan the card's QR code with a
phone to add a stamp. When the customer reaches the threshold (for example 4 stamps for a free
service), a reward is issued and the wallet passes update and notify the customer by themselves.

Success means a salon owner can go from signup to a customer holding a working wallet pass,
and adding a stamp at the counter takes under five seconds.

### Goals
- Self-serve business registration with branding: logo, background, foreground and label colors.
- Configurable programs: stamps required, reward text, validity dates, active flag, eligible
  services or products.
- Customer enrollment by staff in the admin panel, and by the customer through a public
  enrollment page per program (a link or a QR poster at the counter).
- A real signed `.pkpass` with the Apple Wallet web service (register, unregister, list
  updates, fetch the latest pass, log) and APNs push on change.
- Real Google Wallet loyalty classes and objects through the official REST API, a signed
  "Save to Google Wallet" JWT link, and updates by PATCH.
- A secure QR token, validated on the backend, protected against duplicates, rate-limited and audited.
- A mobile-first staff scanner page.
- A CRM-style admin panel: dashboard KPIs and charts, businesses, customers, programs,
  transactions, employees and audit log.
- A REST API under `/api/v1` with Sanctum tokens for the scanner and for integrations.
- Feature and unit tests, migrations, factories, seeders, and setup docs covering certificates
  and credentials.
- **Bilingual English and Arabic with full right-to-left support** in the admin panel, scanner,
  public pages, emails and both wallet passes (user's decision, 2026-12-04).
- **An original, premium card design.** No reference screenshot exists. The user asked for "the
  best card ever", designed by Claude (section 10.1).

### Non-goals (v1)
- Billing or subscription plans for businesses.
- Customer login accounts. Customers reach their card through an unguessable link.
- Points-based programs. Only stamps.
- Google Wallet save and delete callbacks. They need Google's ECv2 signature verification,
  which has no official PHP library, and the platform doesn't need them because it patches
  objects directly. This could be added later.
- Native mobile apps. The scanner is a responsive web page.
- SMS notifications.

### Anti-goals (failure even if it "works")
- A static image or a fake success standing in for a wallet pass. If credentials are missing,
  the UI says "Apple Wallet not configured" and the API returns a clear error.
- QR payloads that contain IDs, names or anything guessable.
- One business seeing another business's data, anywhere.
- Double stamps from a double-tap, a retried request or two staff scanning at once.

## 2. Constraints and environment

- Laragon on Windows 10: PHP 8.4 (with curl HTTP/2, gd, openssl, sodium, intl and zip), MySQL 8.4,
  Redis 5.0.14, Node 22+ and Mailpit for local mail. The `phpredis` extension isn't installed,
  so the app uses **predis**, as the user's other projects do.
- Horizon needs `pcntl`, which Windows doesn't have, so the app uses a plain `queue:work` on the
  Redis connection. Horizon can be added on a Linux server.
- Apple Wallet needs a paid Apple Developer account, a Pass Type ID certificate and the Apple
  WWDR G4 intermediate. `webServiceURL` must be public HTTPS. Locally that means ngrok, which
  Laragon includes.
- Google Wallet needs a Google Cloud service account with the Wallet API enabled and an issuer
  account in the Google Pay & Wallet Console. Until the issuer is approved for publishing, only
  test accounts can save passes ("demo mode").
- None of these credentials are present now. Both integrations are built in full and
  documented. Live verification waits for the user's credentials.
- There's no visual reference. The card is Claude's design, within what each wallet allows:
  Apple's `storeCard` has fixed regions (logo, header field, strip image, field rows, barcode),
  and Google's loyalty template has fixed regions (logo, program name, points, hero image,
  barcode). The "design" is whatever can be expressed inside those regions.

## 3. Approaches considered (frontend)

| | Approach | Trade-off |
|---|---|---|
| A | Reuse the Pixinvent Bootstrap admin theme from the user's CRMs (Blade, jQuery, DataTables) | Fastest and familiar, but it's a commercial template whose license may cover only one product, and jQuery suits a mobile camera scanner poorly |
| **B (chosen)** | Laravel 13 + Inertia 2 + Vue 3 + Tailwind, following the user's `safebrief` project | No license question, follows the user's newest conventions, natural for the camera scanner and reactive UI. Tables, filters and charts are built in-house |
| C | Blade + Livewire + Tailwind | Little JavaScript, but a stack the user doesn't use, and the scanner still needs custom JavaScript |

The user chose B on Claude's recommendation.

## 4. Stack (Claude's calls, following `safebrief`)

- Laravel 13, created by `composer create-project` in `C:\laragon\www\loyalty`, with Breeze
  (Vue + Inertia) for auth scaffolding, Ziggy and PHPUnit 12.
- MySQL database `loyalty`. Tests use in-memory SQLite, as safebrief does, so migrations stay
  portable: no MySQL-only column types except where a test guards them.
- Redis (predis) for queues, cache and rate limiting.
- Sanctum for API tokens. The web panel uses the session.
- `google/auth`, Google's official PHP library, for service-account OAuth tokens. Guzzle (Laravel's
  HTTP client) handles the Wallet REST calls. `firebase/php-jwt`, which `google/auth` already
  depends on, signs the save-to-wallet JWT.
- Apple pass signing uses PHP's built-in `openssl_pkcs7_sign` with no third-party pass package.
  APNs uses the curl HTTP/2 client with the pass certificate.
- QR images for the web card page come from `bacon/bacon-qr-code`, already used in the user's
  other projects. Wallet passes render the QR natively from the barcode value.
- Scanner camera: `html5-qrcode` or `@zxing/browser`, whichever proves more reliable on iOS Safari.
  This is the builder's call.
- Charts: Chart.js through a small Vue wrapper.

## 5. Domain model

All tenant-owned tables carry `business_id`. A `BelongsToBusiness` trait, modeled on safebrief's
`BelongsToCompany`, adds a fail-closed global scope and stamps `business_id` on create. Paths
used by guests and wallets (Apple web service, public card page, enrollment page) look records
up explicitly by token and never rely on the scope.

| Table | Purpose / key columns |
|---|---|
| `businesses` | name, slug (unique), logo_path, icon_path, background_color, foreground_color, label_color, theme_preset, stamp_icon, default_locale (en or ar), timezone, contact email/phone, soft deletes |
| `users` | Breeze users plus `is_platform_admin` (bool) |
| `employees` | user_id (unique in v1: one business per user), business_id, role enum `owner, manager, staff`, `can_scan` bool, `last_active_at`, soft deletes. Invites: `invitation_token_hash`, `invited_at`, `accepted_at` |
| `customers` | business_id, name, email (nullable), phone (nullable), locale (en or ar), unique (business_id, email) and (business_id, phone) where not null, marketing consent flag, soft deletes |
| `loyalty_programs` | business_id, name, description, stamps_required (1 to 50), reward_title, reward_description, starts_at, ends_at (nullable), `is_active`, `stamp_cooldown_minutes` (default 60), `max_stamps_per_day` (nullable),
`reward_validity_days` (nullable; sets `loyalty_rewards.expires_at`), per-program colors overriding the business colors (nullable), soft deletes |
| `loyalty_program_items` | program_id, name, `is_active`. These are the eligible services or products. If a program has no items, every visit counts |
| `loyalty_cards` | business_id, program_id, customer_id, `serial` (UUID, public pass serial), `qr_token_hash` (sha256, unique index), `qr_token_encrypted` (Laravel encrypter, so the pass can be re-rendered), `public_token_hash` (for the customer's card page link), stamps_count, rewards_available, lifetime_stamps, status enum `active, suspended, expired`, `last_stamped_at`, unique (program_id, customer_id), soft deletes |
| `loyalty_transactions` | business_id, card_id, employee_id (nullable for system), type enum `stamp, reward_issued, reward_redeemed, adjustment, void`, quantity (signed int), program_item_id (nullable), `idempotency_key` (unique per business), ip, user_agent, note, created_at. Append-only: no updates or deletes |
| `loyalty_rewards` | business_id, card_id, program_id, title, status enum `available, redeemed, expired`, issued_transaction_id, expires_at (nullable) |
| `reward_redemptions` | business_id, reward_id (unique), card_id, employee_id, transaction_id, redeemed_at |
| `wallet_passes` | card_id, platform enum `apple, google`, `pass_type_identifier` / `google_object_id`, `authentication_token_hash` (Apple web service token), `last_updated_at` (drives `passesUpdatedSince` and If-Modified-Since), `last_synced_at`, `last_error`, unique (card_id, platform) |
| `wallet_devices` | Apple `device_library_identifier` (unique), `push_token` |
| `wallet_device_registrations` | device_id, wallet_pass_id, unique pair. Apple's device-to-pass relation is many-to-many, so this table is needed on top of the user's list |
| `audit_logs` | business_id (nullable for platform), actor user_id (nullable), action string, subject type and id, `changes` JSON (before and after), ip, user_agent, created_at. Indexed on (business_id, created_at) and (subject_type, subject_id) |

Indexes cover every foreign key, (business_id, created_at) on transactions, (business_id, status)
on cards, and a unique `qr_token_hash`. Soft deletes apply to businesses, employees, customers,
programs and cards. Ledger tables (transactions, redemptions, audit logs) never delete.

**Reward rule (Claude's call):** when a stamp brings `stamps_count` to `stamps_required`, a
`loyalty_rewards` row is issued and `stamps_count` resets to 0 in the same database transaction.
The card shows "0/4 · 1 reward ready" and the customer keeps collecting toward the next one.
Holding the card at 4/4 until redemption would block stamping and slow the counter.
If an owner later lowers `stamps_required` below a card's current count, the next stamp issues
the reward (the check is `>=`, not `==`). The program edit form warns about this (Claude's call).

## 6. Core flows

### 6.1 Stamp (the heart of the system)

`POST /api/v1/scan/stamp` (also used by the web scanner through the session) with
`{ qr_token, program_item_id?, idempotency_key }`. `StampService::addStamp()`:

1. **Throttle:** a named rate limiter allows about 30 scans per minute per employee and about 10
   failed lookups per minute per employee and IP. The builder may tune these numbers.
2. **Authorize:** the user is an active employee with `can_scan`. Policy: `ScanPolicy`.
3. **Resolve:** sha256 the token and look up `loyalty_cards.qr_token_hash`. A miss returns a
   generic `invalid_card` error and counts toward the failure limiter.
4. **Tenant check:** the card's business must equal the employee's business. Otherwise the
   response is the same generic `invalid_card`, so card existence doesn't leak across tenants.
5. **Eligibility:** program active and inside its dates, card active, item belongs to the program
   (when the program has items), `stamp_cooldown_minutes` passed since `last_stamped_at`, and
   `max_stamps_per_day` not exceeded.
6. **Idempotency:** a repeated `idempotency_key` returns the original result with HTTP 200 and
   `replayed: true` instead of adding a stamp.
7. **Write:** inside `DB::transaction` with `lockForUpdate()` on the card row, re-check the
   cooldown, insert the transaction, increment the counts, and possibly issue a reward. This
   makes concurrent scans serialize.
8. **Events:** `StampAdded` and possibly `RewardEarned` fire after commit. Listeners queue
   `SyncWalletPasses(card)`, write the audit log and send the reward email if the customer has an email.

The response is a `ScanResultResource` with the customer's first name and last initial, stamps
(for example 3/4), rewards available, and a message. The scanner shows only that, never contact details.

### 6.2 Redeem
`POST /api/v1/scan/redeem` with `{ qr_token, reward_id?, idempotency_key }`. It uses the same
throttle, authorization and resolve steps, locks the reward row, marks it redeemed, writes
`reward_redemptions` and a `reward_redeemed` transaction, then syncs the wallets.

### 6.3 Enrollment
- Staff fill a customer form in the admin panel and choose a program, which creates the card.
- Public enrollment: `/join/{business:slug}/{program}`. The customer enters name and email or
  phone, a honeypot field and IP rate limit block spam, and the card is created (or the existing
  card is found for the same email or phone). The customer is redirected to the card page.
- Card page: `/c/{public_token}` shows the branded card preview with the live count, the QR code,
  an **Add to Apple Wallet** button (served as `.pkpass` with
  `Content-Type: application/vnd.apple.pkpass`), and an **Add to Google Wallet** button (a
  `https://pay.google.com/gp/v/save/{jwt}` link). Each button is hidden and replaced by a note
  when its platform isn't configured.
- The QR token (32 random bytes, base64url) and the public token are different secrets. The QR
  token is only ever shown as a QR code. Rotating the QR token (an admin action) invalidates the
  old one and pushes updated passes.

### 6.4 Wallet sync job
`SyncWalletPasses` runs on queue `wallet`, is unique per card for 10 seconds (debounce), and
uses exponential backoff with 5 tries:
- **Apple:** bump `wallet_passes.last_updated_at`, then send an APNs push to every registered
  device's push token through `ApplePushService`. The device then calls the web service and
  `ApplePassBuilder` builds a fresh pass.
- **Google:** `GoogleWalletService::upsertObject(card)` sends a PATCH to the loyalty object. On
  `RewardEarned` it also sends `addMessage` with `TEXT_AND_NOTIFY`. Google limits notifications
  to about 3 per pass per 24 hours, so stamps update silently and only rewards notify.

## 7. Apple Wallet (separate service namespace `App\Services\Wallet\Apple`)

- `ApplePassBuilder` builds `pass.json` with formatVersion 1, passTypeIdentifier, teamIdentifier,
  serialNumber = card serial, `authenticationToken` (32+ random characters, stored hashed),
  webServiceURL, organizationName, description, logoText, colors as `rgb()`, a `storeCard` style
  with primary field "Stamps 2/4", secondary fields for the reward and rewards ready, back fields
  for terms and business contact, and a barcode in `PKBarcodeFormatQR` holding the QR token. The
  rewards field carries `changeMessage: "%@"` so Wallet shows a lock-screen notification when
  a reward becomes available. `expirationDate` and `voided` follow the program end and card status.
- `StripImageRenderer` uses GD to draw the stamp row: filled and empty circles in brand colors,
  with an optional stamp icon. It renders `strip.png` at @1x, @2x and @3x (375×123, 750×246,
  1125×369). This gives the visible "stamp collection area" on the pass.
- `PassSigner` writes `manifest.json` with SHA-1 hashes of every file, creates a detached PKCS#7
  signature with the Pass Type ID certificate and key plus the WWDR G4 intermediate
  (`openssl_pkcs7_sign` with `PKCS7_BINARY | PKCS7_DETACHED`, converted from PEM/SMIME to DER),
  and zips everything into `.pkpass`.
- `AppleWebServiceController` handles the Apple web service routes under `/api/apple/v1/...`:
  register and unregister a device, list serials updated since a tag, fetch the latest pass
  (honoring If-Modified-Since with 304, `Last-Modified` header), and log. Requests are verified
  by the `Authorization: ApplePass <token>` header against the stored hash with a
  constant-time compare.
- `ApplePushService` sends APNs over HTTP/2 to `api.push.apple.com` (sandbox endpoint
  configurable) with `apns-topic` = passTypeIdentifier and payload `{}`. It authenticates with
  the pass certificate and removes registrations whose push token APNs reports as invalid (410).
- Certificates live outside `public/`, in `storage/app/private/wallet/apple/` or at a path from
  env. The key password comes from env. Nothing certificate-related is committed (`.gitignore`).

## 8. Google Wallet (separate service namespace `App\Services\Wallet\Google`)

- `GoogleWalletClient` obtains an access token with `google/auth` (scope
  `https://www.googleapis.com/auth/wallet_object.issuer`) from the service-account JSON path in
  env, and calls `https://walletobjects.googleapis.com/walletobjects/v1/`.
- `GoogleLoyaltyClassMapper` maps one class per program (`{issuerId}.program_{id}`) with
  issuerName, programName, programLogo (a public HTTPS URL), hexBackgroundColor and reviewStatus
  `UNDER_REVIEW`. The class is upserted when a program is created or changed.
- `GoogleLoyaltyObjectMapper` maps one object per card (`{issuerId}.card_{serial}`) with
  `loyaltyPoints` (label "Stamps", balance string "2/4"), `secondaryLoyaltyPoints` (rewards
  ready), a barcode of type `QR_CODE` holding the QR token, a hero image (the same rendered
  stamp strip, served at a public URL), `textModulesData` for the reward text, and state
  `ACTIVE` or `EXPIRED`.
- `GoogleSaveLinkFactory` signs the RS256 JWT (`iss` = service account email, `aud` = `google`,
  `typ` = `savetowallet`, `origins` = app URL, `payload.loyaltyObjects` = the object reference)
  and returns the save URL.
- Images Google fetches must be public HTTPS. Locally this goes through the same ngrok URL.

## 9. Authorization

- Roles: platform admin (all businesses, read-mostly support view), **owner** (everything in
  their business, including employees and branding), **manager** (customers, programs, scanning,
  transactions, but not employees or branding), **staff** (scanner only, plus a read-only view of
  their own scans).
- Laravel Policies per model plus Gates `scan` and `manage-employees`. Role checks sit in one
  `BusinessRole` enum with capability methods. There's no permissions package, because the role
  set is small and fixed.
- Employee invitations: the owner enters an email, a signed invite link is sent (Mailpit
  locally), and accepting it creates the user and sets the password.
- Every state change (business, program, customer, card, employee, reward, QR rotation, manual
  stamp adjustment) writes `audit_logs` through an `AuditLogger` service called from services
  and listeners, not from model observers, so the actor and intent are explicit.

## 10. UI

- The admin layout has a left sidebar (Dashboard, Customers, Programs, Transactions, Employees,
  Settings and Branding; Businesses for platform admins), a top bar with search and the user
  menu, and Tailwind with a neutral slate palette and one accent color. The business brand color
  appears only in card previews.
- Shared components: DataTable (server-side search, filters, sort, pagination through query
  string), StatCard, EmptyState, Skeleton loaders, Toast notifications (Inertia flash), Modal,
  ConfirmDialog, ColorPicker, ImageUpload, and **LoyaltyCardPreview**. The preview is the
  in-browser rendering of the pass, used in program setup (live while editing colors) and on
  the customer card page.
- Dashboard: KPI cards (customers, active cards, stamps in the selected period, rewards redeemed),
  a line chart of stamps per day for 30 days, a bar chart of rewards issued versus redeemed,
  a top programs table and a recent activity feed.
- Scanner `/scan`: a full-screen camera viewfinder with a large result panel ("✓ Sarah K. · 3/4"
  or a red error), an optional service selector when the program has items, a big **Redeem
  reward** button when one is available, a manual token entry fallback, haptic and sound
  feedback, and no sidebar. It can be installed as a PWA (manifest plus icon).
### 10.1 The card (Claude's design)

The principle: the stamp row is the hero. A customer should read their progress in half a
second, and the reward should always be visible as the goal.

```
┌────────────────────────────────────┐
│ [logo] Lumière Salon     READY  1  │  ← header field (rewards ready), shown only if > 0
│╭──────────────────────────────────╮│
││  ●✓   ●✓   ○    🎁               ││  ← strip image: filled, empty, reward slot
││  soft gradient from brand color  ││
│╰──────────────────────────────────╯│
│ STAMPS          REWARD              │  ← secondary fields
│ 2 / 4           Free blow-dry       │
│ 2 more visits to your reward        │  ← auxiliary field, friendly progress copy
│            ┌────────┐               │
│            │ ▓▓ QR  │  LC-7Q4K      │  ← QR with short display code (not the token)
│            └────────┘               │
└────────────────────────────────────┘
```

- **Strip image** (Apple `strip.png`, and Google `heroImage`): a gentle diagonal gradient made
  from the brand background (±6% lightness) with a faint noise texture for depth.
  - Stamps are evenly spaced circles: up to 10 in one row, two rows for 11 to 20, and above 20
    a segmented progress bar.
  - A **filled** stamp is a solid circle in the foreground color with the stamp icon cut out,
    plus a soft drop shadow.
  - An **empty** stamp is a 2px ring at 35% opacity.
  - The **last slot is always the reward**: a gift icon in a ring. It fills with a subtle glow
    once the reward is earned.
  - The strip carries **no text**. That keeps GD free of Arabic shaping problems, and both
    languages share one image.
- **Stamp icons:** a curated set of about 12 icons (check, star, heart, scissors, coffee, cup,
  burger, paw, sparkle, leaf, dumbbell, crown), pre-rasterized at @1x, @2x and @3x. Owners can
  also upload their own monochrome PNG.
- **Theme presets** give owners a polished start, and each can be customized: Noir, Rose, Sage,
  Ocean, Sand, Plum.
  - A contrast guard computes the WCAG contrast of foreground and label against the background.
    Below 4.5:1, the editor warns and offers the nearest compliant color.
- **Header field** "READY n" appears only when a reward is waiting. Its `changeMessage` produces
  the lock-screen notification ("🎁 Your free blow-dry is ready!").
- **Display code** under the QR (`altText`) is a short code such as `LC-7Q4K`, derived from the
  card serial. It isn't the QR secret, so staff can find the customer by hand if the camera fails.
- **Google pass:** the same strip as the hero image, the program logo, `loyaltyPoints` "2 / 4",
  `secondaryLoyaltyPoints` "Rewards ready", and the reward text in a text module.
- **Web preview** (`LoyaltyCardPreview.vue`): an HTML and CSS card frame (rounded 16px corners,
  layered shadow, glass highlight) built around the **server-rendered strip PNG**, so the
  preview and the real pass can't drift. It's used live in the branding and program editor,
  with an Apple/Google toggle to see both, and on the customer card page.
- **Customer card page** (`/c/{token}`):
  - The card sits centered and tilts slightly with the device (respecting reduced-motion).
  - It refreshes when the page regains focus, and a newly added stamp animates in.
  - The copy shows progress ("2 more visits to your free blow-dry").
  - It uses the official **Add to Apple Wallet** and **Add to Google Wallet** badges in the
    visitor's language. Both companies require their official badge artwork, so it's downloaded
    from their brand pages (documented in SETUP), with a text button as fallback.

### 10.2 Language and right-to-left support

- Laravel translations live in `lang/en.json` and `lang/ar.json`. The Vue side reads the same
  files through `laravel-vue-i18n`, so there's one source of truth.
- The active locale comes from the user's preference, then the business default, then the
  browser's `Accept-Language`. The `<html dir>` and `lang` attributes are set from it.
- The layout uses **logical Tailwind utilities only** (`ms-`, `me-`, `ps-`, `pe-`, `start-`,
  `end-`, `text-start`). Sidebar, tables, charts, toasts and the scanner mirror in RTL.
  Direction-dependent icons (arrows, chevrons) flip.
- Fonts: Inter for Latin and Tajawal for Arabic (scaled up one step for legibility), self-hosted through
  `@fontsource`. Both are open-licensed.
- Numerals use Western digits (0 to 9) in both languages, so counts like "2 / 4" look the same
  on the pass, scanner and dashboard (Claude's call, common in Gulf apps; switchable later).
- Business-entered content (program name, reward title and description) has optional Arabic
  versions stored as JSON translatable columns. `spatie/laravel-translatable` is already in the
  user's other projects.
- **Apple pass:** `pass.json` labels and values use localization keys. `en.lproj/pass.strings`
  and `ar.lproj/pass.strings` (UTF-16) carry the text, so Wallet shows the device language.
- **Google pass:** every `LocalizedString` sets `defaultValue` (business default language) plus
  `translatedValues` for the other language.
- `customers.locale` (en or ar) decides the language of reward emails and the card page.
- Tests cover RTL rendering (the `dir` attribute), translation-key parity between `en.json` and
  `ar.json` (no missing keys), and the presence of both `.lproj` folders in the pass.

## 11. API (`/api/v1`, Sanctum, JSON:API-ish Resources)

`POST auth/token` (issue a scanner token) · `GET me` · `POST scan/lookup` (preview a card
without stamping) · `POST scan/stamp` · `POST scan/redeem` · CRUD for `customers`, `programs` and
`programs/{id}/items` · `GET cards/{serial}` · `POST cards/{serial}/rotate-qr` ·
`GET transactions` (filters) · `GET dashboard/stats`.
All endpoints use Form Requests and API Resources, and return errors as
`{ error: { code, message } }` from a single exception handler mapping (domain exceptions such as
`CardNotEligible`, `CooldownActive` and `InvalidCard` map to 422, 403 or 404 with stable codes).

## 12. Testing

- **Feature:** tenant isolation across every resource, stamp flow (happy path, cooldown, daily
  cap, inactive or expired program, wrong business, ineligible item, idempotent replay, reward
  issue and reset, concurrent stamping through a lock assertion), redeem flow, enrollment
  (dedupe, honeypot, throttle), the Apple web service endpoints (auth header, 401, 304, the
  `passesUpdatedSince` tag), policies per role, and the API resource shapes.
- **Unit:** `PassSigner` against a **test-only self-signed certificate chain** generated in the
  test. This checks that the signature verifies with `openssl_pkcs7_verify` and that the manifest
  hashes match. It proves the package format and signing, not Apple's acceptance. It also covers
  the pass.json mapper, strip renderer dimensions, Google object and class mappers, the save-JWT
  claims (verified with a test key), and the APNs request builder (HTTP faked).
- External calls (APNs, Google) are faked with `Http::fake` or an interface binding. No test
  touches the network.

## 13. Delivery and verification

1. Run migrations and seeders on MySQL. The demo seed has 2 businesses, programs, customers,
   cards, transactions and employees for each role, so the dashboard isn't empty.
2. Run the whole test suite to green.
3. Exercise the API endpoints by hand with curl, and the scanner in a mobile-sized browser.
4. Generate a `.pkpass` with the test certificate and inspect its structure. Label it "format
   verified, not Apple-validated" until real certificates exist.
5. Write `docs/SETUP.md` covering every env variable, the Apple steps (Pass Type ID, CSR,
   `.cer` to `.p12` to PEM, WWDR G4, team ID, ngrok for webServiceURL, testing on an iPhone),
   the Google steps (Cloud project, enable the Wallet API, service account plus key, link it in
   the Pay & Wallet Console, issuer ID, demo mode and test users, publishing approval), queue
   worker, Redis and scheduler setup.
6. Initialize git in the new project and commit in logical steps.

## 14. Left to the builder

The exact rate-limit numbers, the scanner library choice, chart styling details, factory data,
file and class names beyond those named here, and how the scheduler expires rewards and
programs (a daily command is expected).
