# Digital Loyalty Platform Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a multi-business stamp-card loyalty SaaS with real Apple Wallet and Google Wallet passes, a secure QR scanner, and a bilingual (EN/AR, RTL) CRM admin panel.

**Architecture:** A Laravel 13 monolith. The admin panel, scanner and public pages are Inertia + Vue 3. A Sanctum-protected `/api/v1` serves the scanner and integrations. The domain logic lives in service classes (`StampService`, `RedemptionService`, `CardIssuer`). Wallet integrations sit in separate namespaces (`Services\Wallet\Apple`, `Services\Wallet\Google`) behind a `WalletPlatform` interface and are driven by queued `SyncWalletPasses` jobs fired from domain events. Tenancy is a single database with a fail-closed `BelongsToBusiness` global scope.

**Tech Stack:** PHP 8.4, Laravel 13, Breeze (Vue + Inertia), Tailwind, Ziggy, MySQL 8.4, Redis via predis, Sanctum, PHPUnit 12, `google/auth`, `firebase/php-jwt`, `bacon/bacon-qr-code`, `spatie/laravel-translatable`, `laravel-vue-i18n`, `chart.js` + `vue-chartjs`, `@fontsource/inter`, `@fontsource/ibm-plex-sans-arabic`, and a QR camera library (`html5-qrcode` or `@zxing/browser`).

**Spec:** `docs/superpowers/specs/2026-12-04-loyalty-platform-design.md` (sections cited as §n)

## Global Constraints

- The project lives at `C:\laragon\www\loyalty` in a git repo on branch `main`, with a feature branch per task group if the executor prefers. Database: `loyalty` on Laragon MySQL (root, empty password).
- Every commit message ends with the trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Commits use a PowerShell here-string (`git commit -F -` or `-m @'...'@`).
- Tests run on in-memory SQLite (`phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), with `QUEUE_CONNECTION=sync` and `Http::preventStrayRequests()` in `TestCase::setUp`. No test touches the network.
- Migrations must run on both SQLite and MySQL. Avoid MySQL-only column types.
- The Redis client is `predis` (`REDIS_CLIENT=predis`). The queue connection is `redis`, and wallet jobs run on queue `wallet`. No Horizon, because there's no `pcntl` on Windows.
- Every tenant-owned model uses `BelongsToBusiness`. Guest and wallet paths look records up explicitly by token hash.
- QR token: 32 random bytes, base64url without padding (43 chars). The database stores `sha256` hex in `qr_token_hash` and Laravel-encrypted text in `qr_token_encrypted`. The raw token never appears in logs, API resources, audit `changes` or URLs.
- API errors always look like `{ "error": { "code": "<snake_code>", "message": "<translated>" } }`.
- All user-visible strings use `__()` or `$t()` with keys present in both `lang/en.json` and `lang/ar.json`. Layout CSS uses logical utilities only (`ms-/me-/ps-/pe-/start-/end-/text-start/text-end`). Never `ml-/mr-/pl-/pr-/left-/right-/text-left/text-right`.
- Numerals use Western digits in both locales.
- Apple and Google features must never claim success when unconfigured. `WalletPlatform::isConfigured()` gates buttons and jobs. An unconfigured platform returns error code `wallet_not_configured` (HTTP 503).
- Certificates and keys are never committed. `.gitignore` includes `storage/app/private/wallet/`.
- Defaults from the spec: `stamp_cooldown_minutes` 60, `stamps_required` 1 to 50, Apple strip sizes 375×123 / 750×246 / 1125×369, the APNs topic is the passTypeIdentifier with payload `{}`, the Google scope is `https://www.googleapis.com/auth/wallet_object.issuer`, Google IDs are `{issuerId}.program_{id}` and `{issuerId}.card_{serial}`, and the contrast minimum is 4.5.

## Review Focus

1. **Arabic text in passes.** A business or customer name in Arabic must survive into `pass.json` unescaped (`JSON_UNESCAPED_UNICODE`), into `ar.lproj/pass.strings` as UTF-16 with a BOM, and into Google `translatedValues`. Covered by tests in Task 11 and Task 13.
2. **Messy scanner input.** A token with surrounding whitespace or a newline is trimmed and resolves. A value over 128 chars, or one that looks like a URL, is rejected as `invalid_card` without a database lookup. Covered by a test in Task 9.
3. **The same phone in different formats.** `+965 9999-1234`, `0096599991234` and `+96599991234` normalize to one customer per business. Covered by tests in Task 6 and Task 19.
4. **The daily cap in the business's timezone.** With the business timezone `Asia/Kuwait` (UTC+3), a stamp at 23:30 local time and one at 00:30 local time the next day fall on different days, even though both are on the same UTC date. Covered by a test in Task 7.
5. **A deleted card still on a phone.** Apple's GET of the latest pass for a soft-deleted card returns a pass with `"voided": true`, not 404, so it greys out on the device. The Google object becomes `state: INACTIVE`. Covered by tests in Task 12 and Task 13.

---

### Task 1: Scaffold the project

**Files:**
- Create: the whole project at `C:\laragon\www\loyalty` (`composer create-project laravel/laravel loyalty`)
- Create: `docs/superpowers/specs/2026-12-04-loyalty-platform-design.md` and `docs/superpowers/plans/2026-12-04-loyalty-platform-plan.md`, copied from `C:\Users\hasan\Documents\loyalty-design\`
- Modify: `.env`, `.env.example`, `phpunit.xml`, `tests/TestCase.php`, `.gitignore`, `config/database.php` (predis)

**Interfaces:**
- Produces: a booted app, Breeze Vue + Inertia auth, a green `php artisan test`, and git history.

- [ ] **Step 1:** In `C:\laragon\www`, run `composer create-project laravel/laravel loyalty "^13.0"`, then `composer require laravel/breeze --dev` and `php artisan breeze:install vue` (no SSR, PHPUnit). Then `composer require laravel/sanctum predis/predis spatie/laravel-translatable google/auth bacon/bacon-qr-code`, then `npm install`.
- [ ] **Step 2:** Create the MySQL database. Run `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -uroot -e "CREATE DATABASE IF NOT EXISTS loyalty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`. Set `.env` to `DB_CONNECTION=mysql`, `DB_DATABASE=loyalty`, `REDIS_CLIENT=predis`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis` and `APP_URL=http://loyalty.test`. Mirror the keys (no secrets) in `.env.example`.
- [ ] **Step 3:** In `phpunit.xml`, set `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`. In `tests/TestCase::setUp` call `Http::preventStrayRequests()`. Add `/storage/app/private/wallet/` to `.gitignore`.
- [ ] **Step 4:** Run `php artisan migrate` (MySQL), then `php artisan test`. Expected: migrations OK and all Breeze tests PASS.
- [ ] **Step 5:** Run `npm run build`. Expected: the build succeeds.
- [ ] **Step 6:** Copy the spec and plan into `docs/superpowers/`. Run `git init -b main`, then `git add -A`, then commit `chore: scaffold Laravel 13 + Breeze Vue loyalty project`.

---

### Task 2: Localization and RTL foundation

**Files:**
- Create: `lang/en.json`, `lang/ar.json`, `app/Http/Middleware/SetLocale.php`, `tests/Feature/LocalizationTest.php`, `tests/Unit/TranslationParityTest.php`
- Modify: `bootstrap/app.php` (web middleware), `app/Http/Middleware/HandleInertiaRequests.php` (share `locale`, `dir`), `resources/views/app.blade.php` (`<html lang dir>`), `resources/js/app.js` (`i18nVue`), `vite.config.js` (`laravel-vue-i18n/vite`), `resources/css/app.css` (font stacks), migration adding `users.locale` (string 2, nullable)
- Route: `POST /locale` named `locale.update`

**Interfaces:**
- Produces: `App\Support\Locale::SUPPORTED = ['en','ar']`, `Locale::direction(string $locale): 'ltr'|'rtl'`. Inertia shared props `locale` and `dir`. In JS, `$t('key')` / `trans('key')`.
- The locale is resolved in this order: authenticated `user.locale`, then the session `locale`, then the current business `default_locale` (when it exists after Task 4; guard with `?->`), then `Accept-Language` best match, then `en`.

- [ ] **Step 1: Write failing tests.**
  - `LocalizationTest::test_arabic_user_gets_rtl_document`: a user with `locale='ar'` GETs `/dashboard`, and the response contains `<html lang="ar" dir="rtl"`.
  - `test_accept_language_ar_for_guest`: a guest GETs `/login` with `Accept-Language: ar-KW,ar;q=0.9`, and the response contains `dir="rtl"`.
  - `test_locale_switch_persists`: POST `/locale` with `{locale:'ar'}` while authenticated stores `users.locale = 'ar'`. With `{locale:'fr'}` it returns 422.
  - `TranslationParityTest::test_en_and_ar_have_identical_keys`: `array_keys(json_decode(en))` equals `array_keys(json_decode(ar))`.
- [ ] **Step 2:** Run `php artisan test --filter=Localization`. Expected: FAIL.
- [ ] **Step 3:** Implement `SetLocale` (calls `app()->setLocale()`), `Locale::direction`, the Blade `<html>` attributes, the Inertia share, and the locale route and controller. Add the fonts with `npm i @fontsource/inter @fontsource/ibm-plex-sans-arabic laravel-vue-i18n`. CSS: `html[lang=ar] body { font-family: 'IBM Plex Sans Arabic', 'Inter', sans-serif }`.
- [ ] **Step 4:** Replace Breeze's hard-coded strings and physical-direction utilities (`ml-`, `mr-`, `left-`, …) in the Breeze Vue files with keys and logical utilities.
- [ ] **Step 5:** Run `php artisan test` and `npm run build`. Expected: all PASS and the build succeeds. Then run `rg -n "\b(ml|mr|pl|pr)-[0-9]|\b(left|right)-[0-9]|text-(left|right)" resources/js`. Expected: no matches.
- [ ] **Step 6:** Commit `feat: EN/AR localization with RTL support`.

---

### Task 3: Admin UI shell and design-system components

**Files:**
- Create in `resources/js/Layouts/`: `AdminLayout.vue` (sidebar, top bar, locale switch, user menu, toast host), `ScannerLayout.vue` (full screen, no sidebar), `PublicLayout.vue`
- Create in `resources/js/Components/ui/`: `DataTable.vue`, `StatCard.vue`, `EmptyState.vue`, `Skeleton.vue`, `Toast.vue` + `useToast.js`, `Modal.vue`, `ConfirmDialog.vue`, `ColorPicker.vue`, `ImageUpload.vue`, `Badge.vue`, `PageHeader.vue`, `FilterBar.vue`, `Pagination.vue`
- Modify: `HandleInertiaRequests.php` (share `flash.success` and `flash.error`), `tailwind.config.js` or `app.css` theme (slate neutrals with one accent, `indigo-600`)

**Interfaces:**
- Produces:
  - `DataTable` props: `rows: Array`, `columns: Array<{key,label,sortable?}>`, `meta: {current_page,last_page,total}`, `loading: Boolean`, slot `cell-<key>`. It emits `sort` and `page`, and syncs `?search=&sort=&dir=&page=` through `router.get(..., {preserveState:true, replace:true})`.
  - `useToast().success(msg)` and `.error(msg)`. Flash props automatically become toasts.
  - Navigation items are filtered by the shared prop `auth.abilities` (an object of booleans, filled in Task 4).

- [ ] **Step 1:** Write the failing test `tests/Feature/AdminShellTest::test_flash_is_shared`: a route that redirects with `->with('success','Saved')`, followed, gives `assertInertia(fn($p)=>$p->where('flash.success','Saved'))`.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement the shared flash and the layouts and components above. The visual language is a premium SaaS look: 8px spacing grid, `rounded-xl` cards with a `ring-1 ring-slate-900/5` border, skeletons with `animate-pulse`, empty states with an icon, a title, a hint and a call-to-action button.
- [ ] **Step 4:** Move the Breeze `Dashboard.vue` onto `AdminLayout`. Run `php artisan test` and `npm run build`. Expected: PASS and the build succeeds.
- [ ] **Step 5:** Commit `feat: admin layout and UI component kit`.

---

### Task 4: Businesses, employees, roles, tenancy and business sign-up

**Files:**
- Migrations: `businesses` (§5 columns, `name` plain string), `employees` (§5, with `user_id` **nullable** unique so pending invitations can exist (Task 17), plus `email` string), `users.is_platform_admin` bool default false
- Create: `app/Models/Business.php`, `app/Models/Employee.php`, `app/Models/Concerns/BelongsToBusiness.php`, `app/Enums/BusinessRole.php`, `app/Policies/EmployeePolicy.php`, `app/Policies/BusinessPolicy.php`, `app/Http/Middleware/EnsureEmployee.php`, `app/Services/Business/BusinessRegistrar.php`, `app/Support/Branding/ThemePresets.php`, `database/factories/BusinessFactory.php`, `EmployeeFactory.php`
- Modify: Breeze `RegisteredUserController` + `Register.vue` (add `business_name`, `default_locale`), `User.php` (`employee()` hasOne, `business()`, `currentBusinessId(): ?int`, `isPlatformAdmin(): bool`), `AppServiceProvider` (Gates `scan`, `manage-employees`, `manage-branding`, `manage-programs`, `manage-customers`, `platform-admin`), `HandleInertiaRequests` (share `auth.abilities`, `auth.business`)
- Tests: `tests/Feature/BusinessRegistrationTest.php`, `tests/Feature/TenantIsolationTest.php`, `tests/Unit/BusinessRoleTest.php`

**Interfaces:**
- Produces:
  - `trait BelongsToBusiness`: a fail-closed scope `business` keyed on `Auth::user()?->currentBusinessId()`. A platform admin is **not** exempt; admin views call `withoutGlobalScope('business')` explicitly. Creating a record fills `business_id`.
  - `enum BusinessRole: string { Owner='owner'; Manager='manager'; Staff='staff'; }` with methods `canManageEmployees()`, `canManageBranding()` (owner only), `canManagePrograms()`, `canManageCustomers()`, `canViewAllTransactions()` (owner and manager), and `canScan()` (all three, combined with `employees.can_scan`).
  - `BusinessRegistrar::register(array $data): User` creates the user, the business (unique slug from the name, default preset `noir`) and an owner employee with `can_scan=true`, in one transaction.
  - `ThemePresets::all(): array<string, array{background:string, foreground:string, label:string}>` with keys `noir, rose, sage, ocean, sand, plum`, all hex `#RRGGBB`.

- [ ] **Step 1: Write failing tests.**
  - `test_registration_creates_business_and_owner`: POST `/register` with name, email, password, `business_name='Lumière Salon'` and `default_locale='ar'`. Then the business `slug` is `'lumiere-salon'`, the employee role is `owner`, and `can_scan` is true.
  - `TenantIsolationTest::test_scope_hides_other_business_rows`: two businesses, each with an employee. Acting as A, `Employee::count()` equals A's count only.
  - `test_user_without_employee_sees_nothing`: `Employee::count() === 0`.
  - `test_staff_cannot_manage_employees`: `Gate::forUser($staff)->denies('manage-employees')`.
  - `BusinessRoleTest`: the capability matrix, with exact booleans per role as listed above.
  - `test_presets_are_valid_hex`: every value matches `/^#[0-9A-F]{6}$/i`.
- [ ] **Step 2:** Run `php artisan test --filter="Business|Tenant"`. Expected: FAIL.
- [ ] **Step 3:** Implement the items above. `EnsureEmployee` returns 403 with the view `errors/no-business` for authenticated users without an employee row who aren't platform admins. It also updates `employees.last_active_at` at most once per 5 minutes (cache key).
- [ ] **Step 4:** Run the tests. Expected: PASS. Run `npm run build` too.
- [ ] **Step 5:** Commit `feat: businesses, employees, roles and tenant scoping`.

---

### Task 5: Audit log

**Files:**
- Migration: `audit_logs` (§5, `changes` JSON nullable, `created_at` only, indexes `(business_id, created_at)` and `(subject_type, subject_id)`)
- Create: `app/Models/AuditLog.php` (no `updated_at`; `booted()` throws `LogicException` on `updating` and `deleting`), `app/Services/Audit/AuditLogger.php`, `tests/Feature/AuditLoggerTest.php`
- Modify: `BusinessRegistrar` (log `business.registered`)

**Interfaces:**
- Produces: `AuditLogger::log(string $action, ?Model $subject = null, array $changes = [], ?int $businessId = null): AuditLog`. The actor is `Auth::id()`. IP and user agent come from `request()` when bound. `businessId` defaults to `$subject->business_id`, then to the actor's current business. Keys in `changes` matching `/token|password|secret/i` are replaced with `'[redacted]'`. Action names use `noun.verb` (`program.updated`, `card.qr_rotated`, `stamp.added`, …).

- [ ] **Step 1:** Write failing tests. `test_logs_actor_subject_and_business`. `test_redacts_token_keys`: `changes = ['qr_token'=>'abc','name'=>'x']` stores `['qr_token'=>'[redacted]','name'=>'x']`. `test_audit_rows_are_immutable`: `->update()` throws `LogicException`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: append-only audit logger`.

---

### Task 6: Customers, programs, items and card issuing (domain)

**Files:**
- Migrations: `customers`, `loyalty_programs` (`name`, `description`, `reward_title`, `reward_description` as JSON-translatable text columns; the program color overrides; `stamp_icon` nullable, falling back to the business icon), `loyalty_program_items` (`name` translatable), `loyalty_cards` (§5, plus `public_token_encrypted` text and `display_code` string(9) indexed)
- Create: `app/Models/Customer.php`, `LoyaltyProgram.php`, `LoyaltyProgramItem.php`, `LoyaltyCard.php`, `app/Enums/CardStatus.php`, `app/Support/Cards/CardTokens.php`, `app/Support/Cards/DisplayCode.php`, `app/Support/PhoneNumber.php`, `app/Services/Cards/CardIssuer.php`, `app/Services/Customers/CustomerRegistrar.php`, factories for each model
- Tests: `tests/Unit/CardTokensTest.php`, `tests/Unit/PhoneNumberTest.php`, `tests/Feature/CardIssuerTest.php`, `tests/Feature/CustomerRegistrarTest.php`

**Interfaces:**
- Produces:
  - `CardTokens::generate(): string` (43-char base64url) and `CardTokens::hash(string $raw): string` (sha256 hex).
  - `DisplayCode::fromSerial(string $uuid): string`, formatted `LC-` plus 6 Crockford base32 chars from the first 30 bits of `sha256(serial)`, for example `LC-7Q4K9X`. Not unique; used for search only.
  - `PhoneNumber::normalize(?string $raw): ?string` strips spaces, dashes and parentheses, turns a leading `00` into `+`, and returns `null` when fewer than 7 digits remain. `+965 9999-1234`, `0096599991234` and `+96599991234` all become `+96599991234`.
  - `LoyaltyCard` accessors `qrToken(): string` and `publicToken(): string` decrypt the stored values. `LoyaltyCard::findByQrToken(string $raw): ?LoyaltyCard` (unscoped, by hash) and `findByPublicToken(string $raw): ?LoyaltyCard`. `LoyaltyCard::rotateQrToken(): string` returns the new raw token.
  - `CardIssuer::issue(Customer $customer, LoyaltyProgram $program): LoyaltyCard` is idempotent: it returns the existing card for the pair. Otherwise it generates the serial UUID, both tokens and the display code.
  - `CustomerRegistrar::findOrCreate(Business $business, array $data): Customer` matches on the normalized phone, then the lowercased email. It throws `ValidationException` if both are empty.
  - `LoyaltyProgram::isRunning(?CarbonInterface $at = null): bool` checks `is_active`, `starts_at <= at` and that `ends_at` is null or later than `at`.

- [ ] **Step 1: Write failing tests.**
  - `test_token_length_and_alphabet`: `strlen === 43` and matches `/^[A-Za-z0-9_-]+$/`. Also `generate() !== generate()`.
  - `test_phone_variants_normalize_equal`, using the three spec strings.
  - `test_issue_is_idempotent`: issuing twice gives the same `id`, and the card count is 1.
  - `test_qr_token_round_trips_and_is_not_stored_raw`: `findByQrToken($card->qrToken())->is($card)`, and the raw token doesn't appear in `DB::table('loyalty_cards')->first()` serialized.
  - `test_rotate_invalidates_old_token`: after rotating, `findByQrToken($old)` is `null`.
  - `test_customer_dedupes_by_phone_format`: `findOrCreate` with `+965 9999-1234` and then `0096599991234` gives one customer.
  - `test_program_is_running_window`, covering before start, inside the window, after end, and inactive.
- [ ] **Step 2:** Run `php artisan test --filter="CardTokens|PhoneNumber|CardIssuer|CustomerRegistrar"`. Expected: FAIL.
- [ ] **Step 3:** Implement. All four models use `BelongsToBusiness` and `SoftDeletes`. Programs and items use `HasTranslations`.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: customers, programs, items and secure card issuing`.

---

### Task 7: The stamp engine

**Files:**
- Migrations: `loyalty_transactions` (§5, unique `(business_id, idempotency_key)`, index `(business_id, created_at)`, `created_at` only), `loyalty_rewards` (§5)
- Create: `app/Models/LoyaltyTransaction.php` (append-only like `AuditLog`), `LoyaltyReward.php`, `app/Enums/TransactionType.php`, `app/Enums/RewardStatus.php`, `app/Services/Loyalty/CardResolver.php`, `StampService.php`, `ScanResult.php`, `app/Exceptions/Loyalty/{LoyaltyException, InvalidCardException, CardNotEligibleException, CooldownActiveException, DailyLimitReachedException}.php`, `app/Events/{StampAdded, RewardEarned}.php`
- Test: `tests/Feature/StampServiceTest.php`

**Interfaces:**
- Consumes: `LoyaltyCard::findByQrToken`, `LoyaltyProgram::isRunning`, `AuditLogger::log`.
- Produces:
  - `abstract class LoyaltyException extends RuntimeException { abstract public function errorCode(): string; abstract public function status(): int; public function context(): array }`. The concrete codes and statuses are `invalid_card` 404, `card_not_eligible` 422 (`context.reason` ∈ `program_inactive|card_inactive|item_not_eligible`), `cooldown_active` 422 (`context.retry_after_seconds`) and `daily_limit_reached` 422.
  - `CardResolver::resolve(Employee $employee, string $rawToken): LoyaltyCard` trims the token. It throws `InvalidCardException` when the length is over 128, when the token contains `://`, when there's no card, or when the card's `business_id` differs from the employee's. The same exception and message apply in every case.
  - `StampService::addStamp(Employee $employee, string $rawToken, string $idempotencyKey, ?int $programItemId = null): ScanResult`.
  - `final class ScanResult { public function __construct(public LoyaltyCard $card, public string $action /* 'stamp'|'redeem' */, public bool $replayed, public ?LoyaltyReward $reward, public LoyaltyTransaction $transaction) }`.
  - Events `StampAdded(LoyaltyCard $card, LoyaltyTransaction $transaction)` and `RewardEarned(LoyaltyCard $card, LoyaltyReward $reward)`, both `ShouldDispatchAfterCommit`.
- Algorithm (§6.1, order matters):
  1. Resolve the card.
  2. Look up the replay: an existing transaction with the same `(business_id, idempotency_key)` returns `ScanResult(replayed: true)` for it.
  3. Check eligibility: the program is running, the card status is `active`, and when the program has active items, `programItemId` belongs to them.
  4. Inside `DB::transaction`, run `lockForUpdate` on the card again, check the cooldown against `last_stamped_at`, and count today's stamps in `business.timezone`.
  5. Insert the `stamp` transaction, increment `stamps_count` and `lifetime_stamps`, and set `last_stamped_at`.
  6. If `stamps_count >= stamps_required`: create a reward (`expires_at = now + reward_validity_days` when set), insert a `reward_issued` transaction with quantity 1, set `stamps_count -= stamps_required` and increment `rewards_available`.
  7. Write audit `stamp.added`, plus `reward.issued` when a reward was created.

- [ ] **Step 1: Write failing tests** (Carbon frozen with `$this->travelTo`):
  - `test_adds_stamp_and_records_transaction`: from 1/4, `stamps_count=2`, one `stamp` transaction with `employee_id` set, and `StampAdded` dispatched (`Event::fake`).
  - `test_fourth_stamp_issues_reward_and_resets`: from 3/4, `stamps_count=0`, `rewards_available=1`, one `available` reward, and `RewardEarned` dispatched.
  - `test_lowered_threshold_issues_on_next_stamp`: at 5 with required lowered to 4, the next stamp gives a reward and `stamps_count=2`.
  - `test_cooldown_blocks_second_scan`: a second stamp 10 minutes later throws `CooldownActiveException` with `retry_after_seconds=3000`.
  - `test_zero_cooldown_allows_back_to_back`.
  - `test_daily_cap_uses_business_timezone`: timezone `Asia/Kuwait`, cap 1, cooldown 0. A stamp at `2026-12-04 20:30 UTC` (23:30 local) and one at `21:30 UTC` (00:30 local next day) both succeed. A third at `21:45 UTC` throws `DailyLimitReachedException`.
  - `test_replayed_key_returns_original_without_new_stamp`: `replayed=true`, and the count is unchanged.
  - `test_other_business_card_is_invalid`: throws `InvalidCardException`.
  - `test_inactive_program_and_ineligible_item_rejected`: `reason` is `program_inactive` or `item_not_eligible`.
  - `test_suspended_card_rejected`: `reason=card_inactive`.
- [ ] **Step 2:** Run `php artisan test --filter=StampServiceTest`. Expected: FAIL.
- [ ] **Step 3:** Implement following the algorithm above.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: stamp engine with cooldown, caps, idempotency and rewards`.

---

### Task 8: Redemption and reward expiry

**Files:**
- Migration: `reward_redemptions` (§5)
- Create: `app/Models/RewardRedemption.php`, `app/Services/Loyalty/RedemptionService.php`, `app/Exceptions/Loyalty/NoRewardAvailableException.php` (`no_reward_available`, 422), `app/Events/RewardRedeemed.php`, `app/Console/Commands/ExpireRewards.php` (`loyalty:expire-rewards`, scheduled daily in `routes/console.php`)
- Test: `tests/Feature/RedemptionServiceTest.php`

**Interfaces:**
- Consumes: `CardResolver`, `ScanResult`, `TransactionType`.
- Produces: `RedemptionService::redeem(Employee $employee, string $rawToken, string $idempotencyKey, ?int $rewardId = null): ScanResult`. With no `rewardId`, it takes the oldest `available` unexpired reward. It locks the reward row, sets it `redeemed`, creates the `reward_redemptions` row and a `reward_redeemed` transaction (quantity −1), decrements `rewards_available`, fires `RewardRedeemed(LoyaltyCard, LoyaltyReward)` after commit, and writes audit `reward.redeemed`. `loyalty:expire-rewards` marks rewards past `expires_at` as `expired` and decrements `rewards_available`.

- [ ] **Step 1: Write failing tests.** `test_redeems_oldest_available_reward`. `test_no_reward_throws`. `test_expired_reward_not_redeemable`. `test_double_redeem_same_key_replays`. `test_expire_command_updates_counts`: two rewards, one past expiry, gives `rewards_available` 1 and one `expired` reward.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: reward redemption and expiry`.

---

### Task 9: Scan API, rate limits and error mapping

**Files:**
- Create: `routes/api.php` v1 group, `app/Http/Controllers/Api/V1/{AuthTokenController, MeController, ScanController}.php`, `app/Http/Requests/Api/{IssueTokenRequest, ScanRequest}.php`, `app/Http/Resources/{ScanResultResource, CardSummaryResource}.php`
- Modify: `bootstrap/app.php` (API routes, render `LoyaltyException` and `ValidationException` into the error envelope for `api/*` and for `expectsJson()`), `AppServiceProvider` (rate limiters)
- Test: `tests/Feature/Api/ScanApiTest.php`

**Interfaces:**
- Consumes: `StampService::addStamp`, `RedemptionService::redeem`, `CardResolver::resolve`.
- Produces routes (all `auth:sanctum` except `auth/token`; all scan routes `can:scan` + `throttle:scan`):
  - `POST /api/v1/auth/token` with `{email,password,device_name}` returns `{token}` (`throttle:6,1`).
  - `GET /api/v1/me`.
  - `POST /api/v1/scan/lookup` with `{qr_token}` returns `CardSummaryResource`, with no side effects.
  - `POST /api/v1/scan/stamp` with `{qr_token, idempotency_key (uuid), program_item_id?}`.
  - `POST /api/v1/scan/redeem` with `{qr_token, idempotency_key, reward_id?}`.
- Rate limiters: `scan` allows 30/min per user id. `scan-failures` allows 10/min per user id and IP; it's hit on every `InvalidCardException`, and exceeding it returns 429 `too_many_failed_scans` before any database lookup.
- `ScanResultResource` returns `{ action, replayed, customer: { display_name: "Sarah K." }, card: { display_code, stamps_count, stamps_required, rewards_available, program: { name } }, reward_issued: bool, available_rewards: [{id,title,expires_at}] }`. No email, phone, token or IDs other than reward IDs.

- [ ] **Step 1: Write failing tests.**
  - `test_staff_can_stamp_via_api` returns 200 with JSON `card.stamps_count=1`.
  - `test_response_never_contains_contact_or_token`: the body doesn't contain the customer email, phone or raw token.
  - `test_whitespace_wrapped_token_is_trimmed`: `"  {$token}\n"` gives 200.
  - `test_overlong_or_url_token_rejected_without_query`: a 200-char token and `https://evil/x` both return 404 with `error.code=invalid_card`, and `DB::getQueryLog()` has no `loyalty_cards` select.
  - `test_cooldown_maps_to_422_envelope`: `error.code=cooldown_active`.
  - `test_eleventh_failed_lookup_is_429`.
  - `test_employee_without_can_scan_gets_403`.
  - `test_lookup_has_no_side_effects`.
  - `test_token_issue_rejects_bad_password`.
- [ ] **Step 2:** Run `php artisan test --filter=ScanApiTest`. Expected: FAIL.
- [ ] **Step 3:** Implement. Error messages use `__("errors.{code}")`, with keys added to both lang files.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: scan API with rate limiting and error envelope`.

---

### Task 10: Card visuals (strip renderer, icons, presets, contrast)

**Files:**
- Create: `app/Support/Branding/Contrast.php`, `app/Services/Wallet/CardDesign.php`, `app/Services/Wallet/StripImageRenderer.php`, `resources/wallet/icons/{check,star,heart,scissors,coffee,cup,burger,paw,sparkle,leaf,dumbbell,crown,gift}@{1x,2x,3x}.png` (white glyph on transparent; draw them from an open-licensed icon set such as Tabler Icons, MIT, and record the license in `resources/wallet/icons/LICENSE`), `app/Http/Controllers/CardImageController.php`
- Routes: `GET /img/strip/{card:serial}/{scale}.png` (public, `scale` in 1|2|3, `Cache-Control: public, max-age=300`, ETag from `updated_at`), `GET /img/preview-strip.png?program=&stamps=&scale=` (auth, used by the editor)
- Tests: `tests/Unit/ContrastTest.php`, `tests/Unit/StripImageRendererTest.php`

**Interfaces:**
- Produces:
  - `Contrast::ratio(string $hexA, string $hexB): float` (WCAG 2.1). `Contrast::nearestCompliant(string $fg, string $bg, float $min = 4.5): string` adjusts the lightness of `$fg` toward white or black until the ratio is at least `$min`.
  - `final class CardDesign { background, foreground, label: string(hex); icon: string; customIconPath: ?string; stampsRequired: int; stampsCount: int; rewardReady: bool }`. `CardDesign::fromCard(LoyaltyCard $card): self` (program colors override business colors). `CardDesign::preview(LoyaltyProgram $program, int $stamps): self`.
  - `StripImageRenderer::render(CardDesign $design, int $scale): string` returns PNG bytes, sized 375×123 times scale.
- Layout (§10.1):
  - Slots = `stampsRequired`; the last slot is the gift reward slot.
  - Up to 10 slots sit in one centered row, and 11 to 20 in two rows.
  - Above 20, draw a rounded progress bar of `stampsRequired` segments instead.
  - Filled slots: a foreground circle with the icon cut out in the background color, plus a 2px blurred shadow at 25% black.
  - Empty slots: a ring at 35% opacity of the foreground.
  - The reward slot is a gift icon in a ring. When `rewardReady` is true, it fills and gets a soft glow.
  - Background: a diagonal gradient between the background color lightened by 6% and darkened by 6%, plus 2% alpha noise.
  - **No text.**

- [ ] **Step 1: Write failing tests.**
  - `test_contrast_black_white_is_21`, with a tolerance of 0.01.
  - `test_nearest_compliant_meets_minimum`: `ratio(nearestCompliant('#777777','#888888'),'#888888') >= 4.5`.
  - `test_render_dimensions_per_scale`: `getimagesizefromstring` gives 375×123, 750×246 and 1125×369.
  - `test_render_is_deterministic`: two renders of the same design have an identical `md5`, with the noise seeded from a design hash.
  - `test_filled_slot_pixel_uses_foreground`: with design 1/4, the pixel at the first slot's center (computed by `StripImageRenderer::slotCenters($design, 1)[0]`, a public static method) is the icon cut-out color or the foreground, not the background.
  - `test_over_twenty_renders_without_error`, for 30/50.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement with GD (`imagecreatetruecolor`, `imagealphablending`, and supersampling at 2× then `imagecopyresampled` down for anti-aliasing).
- [ ] **Step 4:** Run. Expected: PASS. Save a sample to `storage/app/private/strip-sample.png` and inspect it with the Read tool for visual quality.
- [ ] **Step 5:** Commit `feat: branded stamp strip renderer with contrast guard`.

---

### Task 11: Apple pass builder and signer

**Files:**
- Create: `config/wallet.php`, `app/Services/Wallet/WalletPlatform.php` (interface), `app/Services/Wallet/Apple/{AppleWalletConfig, ApplePassBuilder, PassSigner, PassStrings, AppleWalletPlatform}.php`, `app/Exceptions/Wallet/WalletNotConfiguredException.php` (`wallet_not_configured`, 503)
- Migration: `wallet_passes` (§5, plus `authentication_token_encrypted` text nullable)
- Create: `app/Models/WalletPass.php`, `app/Http/Controllers/Wallet/ApplePassDownloadController.php`
- Route: `GET /c/{publicToken}/apple.pkpass`
- Tests: `tests/Unit/Wallet/PassSignerTest.php`, `tests/Unit/Wallet/ApplePassBuilderTest.php`, `tests/Support/TestCertificates.php`

**Interfaces:**
- Produces:
  - `config('wallet.apple')`: `pass_type_identifier`, `team_identifier`, `certificate_path` (PEM cert), `key_path` (PEM key), `key_password`, `wwdr_path` (PEM), `web_service_url` (defaults to `APP_URL.'/api/apple'`), `apns_host` (`https://api.push.apple.com`), `organization_name`. Env keys `APPLE_PASS_TYPE_ID`, `APPLE_TEAM_ID`, `APPLE_PASS_CERT`, `APPLE_PASS_KEY`, `APPLE_PASS_KEY_PASSWORD`, `APPLE_WWDR_CERT`, `APPLE_WEB_SERVICE_URL`, `APPLE_APNS_HOST`.
  - `interface WalletPlatform { public function isConfigured(): bool; public function sync(LoyaltyCard $card, bool $notifyReward = false): void; }`
  - `PassSigner::__construct(string $certPath, string $keyPath, string $keyPassword, string $wwdrPath)`. `PassSigner::package(array $files): string` takes `$files` as relative path ⇒ bytes and returns the `.pkpass` zip bytes, containing `manifest.json` (sha1 per file) and `signature` (DER detached PKCS#7).
  - `ApplePassBuilder::build(LoyaltyCard $card): string` returns `.pkpass` bytes. It creates or loads the `WalletPass(platform=apple)` and issues `authenticationToken` (32 chars `Str::random`, stored as `authentication_token_hash` sha256) on first build only; the raw token lives in `wallet_passes.authentication_token_encrypted` (an added column) for rebuilds.
  - `PassStrings::encode(array $pairs): string` returns UTF-16LE with a BOM, using `"key" = "value";` lines with escaped quotes.
- pass.json (§7, §10.1):
  - `formatVersion: 1`, `serialNumber = card.serial`, colors as `rgb(r, g, b)`, `logoText = business.name`, `sharingProhibited: true`.
  - `storeCard`:
    - `headerFields` holds `[{key:'ready', label:'READY_LABEL', value: rewards_available, changeMessage:'READY_CHANGE'}]` when `rewards_available > 0`, otherwise empty.
    - `primaryFields` is `[]`.
    - `secondaryFields` holds `stamps` (`"2 / 4"`, `changeMessage: 'STAMPS_CHANGE'`) and `reward` (the reward title).
    - `auxiliaryFields` holds `progress` ("2 more visits to your reward", localized and pluralized).
    - `backFields` holds terms, the business contact and the program validity.
  - `barcodes: [{format:'PKBarcodeFormatQR', message: qrToken, messageEncoding:'iso-8859-1', altText: display_code}]`.
  - `expirationDate` is the program `ends_at` (ISO 8601). `voided` is true when the card is trashed, not active, or the program has ended.
  - Files: `pass.json`, `icon.png`/`@2x`/`@3x` (from the business icon, else the logo, resized), `logo.png`/`@2x`/`@3x` (fit inside 160×50 at 1×), `strip.png`/`@2x`/`@3x`, `en.lproj/pass.strings`, `ar.lproj/pass.strings`.
  - The business-entered program name and reward title go into the strings files too (`REWARD_VALUE`), with the Arabic translation falling back to English.
- JSON is encoded with `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`.

- [ ] **Step 1: Write failing tests.**
  - `TestCertificates::make(): array{cert,key,wwdr,password}` generates a throwaway CA (the "wwdr") and a leaf certificate signed by it, with `openssl_pkey_new` and `openssl_csr_sign`, into a temp directory.
  - `PassSignerTest::test_package_contains_manifest_and_valid_signature`: unzip, check that the manifest's sha1 values match each file, then write `manifest.json` and the signature (DER converted to PEM) to temp files. Expected: `openssl_pkcs7_verify($sigPemPath, PKCS7_BINARY | PKCS7_DETACHED, null, [$testCaPath], null, $manifestPath)` returns `true`. Don't use `PKCS7_NOVERIFY`. The chain must verify against the test CA.
  - `ApplePassBuilderTest::test_pass_json_fields`: `serialNumber`, `barcodes[0].message === $card->qrToken()`, `altText === display_code`, `secondaryFields[0].value === '2 / 4'`, and `webServiceURL` and `authenticationToken` have length 32 or more.
  - `test_arabic_business_name_unescaped`: with `business.name='صالون لوميير'`, the raw `pass.json` bytes contain the UTF-8 Arabic, not `\u0635`.
  - `test_ar_lproj_strings_are_utf16_with_bom`: `ar.lproj/pass.strings` starts with `\xFF\xFE`, and `mb_convert_encoding(..., 'UTF-8', 'UTF-16LE')` contains `"READY_LABEL" =`.
  - `test_header_ready_only_when_reward_available`.
  - `test_voided_when_card_trashed`.
  - `test_unconfigured_download_returns_503_envelope`.
  - `test_download_has_pkpass_mime`: with a test certificate config, the response is 200 with `Content-Type: application/vnd.apple.pkpass`.
- [ ] **Step 2:** Run `php artisan test --filter="PassSigner|ApplePassBuilder"`. Expected: FAIL.
- [ ] **Step 3:** Implement. Signing: `openssl_pkcs7_sign($manifestFile, $outFile, $cert, [$key, $pass], [], PKCS7_BINARY|PKCS7_DETACHED, $wwdrPath)`, then strip the S/MIME headers, base64-decode the body to DER, and write it as `signature`. Zip with `ZipArchive` into a temp file and return the bytes.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: signed Apple Wallet pkpass builder with EN/AR localization`.

---

### Task 12: Apple web service and APNs push

**Files:**
- Migrations: `wallet_devices` (§5), `wallet_device_registrations` (§5)
- Create: `app/Models/WalletDevice.php`, `app/Models/WalletDeviceRegistration.php`, `app/Http/Controllers/Wallet/AppleWebServiceController.php`, `app/Http/Middleware/VerifyApplePassToken.php`, `app/Services/Wallet/Apple/ApplePushService.php`
- Routes (no Sanctum and no CSRF, under `/api/apple/v1`, `throttle:120,1` per IP):
  - `POST devices/{deviceId}/registrations/{passTypeId}/{serial}` returns 201 when new and 200 when it exists.
  - `DELETE devices/{deviceId}/registrations/{passTypeId}/{serial}` returns 200.
  - `GET devices/{deviceId}/registrations/{passTypeId}?passesUpdatedSince=` returns 200 `{serialNumbers, lastUpdated}` or 204.
  - `GET passes/{passTypeId}/{serial}` returns 200 with the pkpass and `Last-Modified`, or 304 for `If-Modified-Since`.
  - `POST log` returns 200 and writes to `Log::channel('wallet')`.
- Tests: `tests/Feature/Wallet/AppleWebServiceTest.php`, `tests/Unit/Wallet/ApplePushServiceTest.php`

**Interfaces:**
- Consumes: `ApplePassBuilder::build`, `WalletPass`.
- Produces:
  - `VerifyApplePassToken` checks the header `Authorization: ApplePass <token>` against the pass with that `serial` (looked up `withTrashed`) with `hash_equals(sha256(token), authentication_token_hash)`. A failure returns 401. It doesn't apply to the device-list GET or the log route, which Apple calls without a pass token.
  - `lastUpdated` is the unix timestamp string of the max `wallet_passes.last_updated_at` among the returned passes.
  - `ApplePushService::pushForPass(WalletPass $pass): int` returns the number of devices notified. It sends one HTTP/2 POST per device to `{apns_host}/3/device/{pushToken}` with header `apns-topic: {passTypeIdentifier}` and body `{}`, using curl options `CURLOPT_SSLCERT`, `CURLOPT_SSLKEY`, `CURLOPT_SSLKEYPASSWD` and `CURL_HTTP_VERSION_2_0` through Laravel `Http::withOptions`. A 410 response deletes that device's registrations.
  - `AppleWalletPlatform::sync(card)` sets `last_updated_at = now()` and calls `pushForPass`.

- [ ] **Step 1: Write failing tests.**
  - `test_register_requires_valid_token`: a wrong token returns 401, the correct one returns 201, and repeating it returns 200.
  - `test_updated_since_filters_serials`: two passes updated at T1 and T3. `passesUpdatedSince=T2` returns only the second. Nothing newer returns 204.
  - `test_latest_pass_honors_if_modified_since`: 304 when not modified.
  - `test_trashed_card_returns_voided_pass`: soft-delete the card, then GET the pass. Expected: 200, and the unzipped `pass.json` has `voided=true`.
  - `test_unregister_removes_registration`.
  - `ApplePushServiceTest::test_pushes_to_each_device_with_topic` (`Http::fake`): the request URL ends with the push token, the header `apns-topic` equals the configured pass type ID, and the body is `{}`.
  - `test_410_removes_registration`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Add a `wallet` log channel to `config/logging.php`.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: Apple Wallet web service and APNs push`.

---

### Task 13: Google Wallet integration

**Files:**
- Create: `app/Services/Wallet/Google/{GoogleWalletConfig, GoogleWalletClient, GoogleLoyaltyClassMapper, GoogleLoyaltyObjectMapper, GoogleSaveLinkFactory, GoogleWalletPlatform}.php`, `app/Http/Controllers/Wallet/GoogleSaveController.php`
- Route: `GET /c/{publicToken}/google` redirects 302 to the save URL (503 envelope when unconfigured)
- Modify: `config/wallet.php` (`google`: `issuer_id`, `service_account_path`, `origins` (array, default `[APP_URL]`), `base_uri` = `https://walletobjects.googleapis.com/walletobjects/v1/`). Env keys `GOOGLE_WALLET_ISSUER_ID`, `GOOGLE_WALLET_SERVICE_ACCOUNT`.
- Tests: `tests/Unit/Wallet/GoogleMappersTest.php`, `tests/Unit/Wallet/GoogleSaveLinkFactoryTest.php`, `tests/Feature/Wallet/GoogleWalletPlatformTest.php`

**Interfaces:**
- Produces:
  - `GoogleWalletClient::request(string $method, string $path, array $body = []): array`. It gets the bearer token from `Google\Auth\Credentials\ServiceAccountCredentials` with the scope, cached for 50 minutes. It throws `RuntimeException` with the API error message on 4xx/5xx, except 404 on GET, which returns `[]`.
  - `GoogleLoyaltyClassMapper::map(LoyaltyProgram $program): array` produces `id`, `issuerName`, `programName` (a `LocalizedString`), `programLogo.sourceUri.uri` (absolute HTTPS URL of the logo), `hexBackgroundColor`, `reviewStatus: 'UNDER_REVIEW'` and `localizedIssuerName`.
  - `GoogleLoyaltyObjectMapper::map(LoyaltyCard $card): array` produces `id`, `classId`, `state` (`ACTIVE`, or `INACTIVE` when trashed or suspended, or `EXPIRED` when the program ended), `loyaltyPoints: {label, localizedLabel, balance: {string: '2 / 4'}}`, `secondaryLoyaltyPoints` for rewards ready, `barcode: {type:'QR_CODE', value: qrToken, alternateText: display_code}`, `heroImage.sourceUri.uri` (the absolute strip @3x URL), `textModulesData` with the reward title and description as `localizedHeader` and `localizedBody`, and `accountName`.
  - Every `LocalizedString` is `{defaultValue:{language: business.default_locale, value}, translatedValues:[{language: other, value}]}`.
  - `GoogleSaveLinkFactory::make(LoyaltyCard $card): string` returns `https://pay.google.com/gp/v/save/{jwt}`. The JWT is RS256 with `iss` = client_email, `aud` = `google`, `typ` = `savetowallet`, `iat`, `origins` and `payload.loyaltyObjects` = `[{id}]`.
  - `GoogleWalletService` methods sit on `GoogleWalletPlatform`: `upsertClass(LoyaltyProgram $program): void` (GET, then POST or PATCH), `upsertObject(LoyaltyCard $card): void`, and `sendRewardMessage(LoyaltyCard $card, LoyaltyReward $reward): void`. The last sends POST `loyaltyObject/{id}/addMessage` with `message: {header, body, id: 'reward-'.$reward->id, messageType:'TEXT_AND_NOTIFY'}`.
  - `sync(card, notifyReward)` calls `upsertClass` (once per program per hour, cached), then `upsertObject`, then `sendRewardMessage` when `notifyReward`.

- [ ] **Step 1: Write failing tests** (with a test service-account JSON from a generated RSA key in `tests/Support/TestCertificates::googleServiceAccount()`):
  - `test_object_mapping_values`: the balance string is `'2 / 4'`, `barcode.value === qrToken`, and the ID is `"{issuer}.card_{serial}"`.
  - `test_trashed_card_object_inactive`.
  - `test_localized_strings_carry_arabic`: with `default_locale='en'` and the Arabic reward title `'تجفيف مجاني'`, `translatedValues[0]` has `language='ar'` and that value.
  - `test_save_jwt_claims`: decode with `Firebase\JWT\JWT::decode` using the test public key, then check the `aud`, `typ`, `payload.loyaltyObjects[0].id` and `origins` values.
  - `test_sync_creates_class_then_patches_object` (`Http::fake` with the OAuth token endpoint, a class GET 404, a class POST, an object GET 200 and an object PATCH): the PATCH hits `loyaltyObject/{id}`.
  - `test_reward_notification_uses_text_and_notify`.
  - `test_unconfigured_isConfigured_false_and_route_503`.
- [ ] **Step 2:** Run `php artisan test --filter=Google`. Expected: FAIL.
- [ ] **Step 3:** Implement. Fetch the token with `ServiceAccountCredentials::fetchAuthToken(HttpHandlerFactory::build(Http::buildClient()))`, so the OAuth call goes through Laravel's client and `Http::fake` intercepts it.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: Google Wallet loyalty classes, objects and save links`.

---

### Task 14: Wallet sync job and reward notifications

**Files:**
- Create: `app/Jobs/SyncWalletPasses.php`, `app/Listeners/{QueueWalletSync, NotifyRewardEarned}.php`, `app/Notifications/RewardEarnedNotification.php` (mail, localized to `customer.locale`), `app/Events/CardDesignChanged.php` (fired when program or business branding changes; queues a sync for every card of the program, chunked)
- Modify: `AppServiceProvider` or event discovery
- Test: `tests/Feature/Wallet/SyncWalletPassesTest.php`

**Interfaces:**
- Consumes: `WalletPlatform` (tagged `wallet.platforms`: Apple, Google), and the events `StampAdded`, `RewardEarned`, `RewardRedeemed`, `CardDesignChanged`.
- Produces: `SyncWalletPasses(int $cardId, bool $notifyReward = false)` with `ShouldQueue`, `ShouldBeUnique` (`uniqueId` = cardId, `uniqueFor` 10), `$tries = 5`, `backoff()` = `[10, 30, 60, 120, 300]`, and `onQueue('wallet')`. It loads the card `withTrashed`. For each configured platform it calls `sync()`. Per-platform exceptions are caught and written to `wallet_passes.last_error` (truncated to 1000 chars), then the exception is rethrown after all platforms ran, so a retry happens. On success it sets `last_synced_at` and nulls `last_error`.
- A platform is skipped when the card has no `WalletPass` row for it. Apple rows are created on first download. Google rows are created on the first save-link render. So nothing syncs for passes the customer never added.

- [ ] **Step 1: Write failing tests.** `test_stamp_queues_sync_on_wallet_queue` (`Queue::fake`, with assert pushed on queue `wallet`). `test_reward_earned_passes_notify_flag_and_mails_customer` (`Notification::fake`, locale `ar`). `test_platform_failure_recorded_and_other_platform_still_runs`: a fake Apple platform throws, so the Google fake is still called and `last_error` is set. `test_skips_platforms_without_wallet_pass_row`. `test_design_change_queues_all_program_cards`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat: queued wallet sync and reward notifications`.

---

### Task 15: Branding and programs admin (with live card preview)

**Files:**
- Create: `app/Http/Controllers/Admin/{BrandingController, ProgramController, ProgramItemController}.php`, `app/Http/Requests/Admin/{UpdateBrandingRequest, StoreProgramRequest, UpdateProgramRequest, ProgramItemRequest}.php`, `app/Policies/LoyaltyProgramPolicy.php`, `app/Services/Branding/LogoProcessor.php`, `resources/js/Pages/Settings/Branding.vue`, `resources/js/Pages/Programs/{Index, Form}.vue`, `resources/js/Components/LoyaltyCardPreview.vue`
- Tests: `tests/Feature/Admin/BrandingTest.php`, `tests/Feature/Admin/ProgramAdminTest.php`

**Interfaces:**
- Consumes: `ThemePresets`, `Contrast`, the preview-strip route, `GoogleWalletPlatform::upsertClass` (through `CardDesignChanged` and the job), `AuditLogger`.
- Produces:
  - `LogoProcessor::store(UploadedFile $file, Business $business, string $kind /* logo|icon|stamp_icon */): string` accepts PNG, JPG or WebP up to 2 MB (rejecting SVG), converts to PNG, trims transparent borders, fits within 480×150 for a logo or 3× of 29×29 (87×87) for an icon, and stores to `public` disk `businesses/{id}/{kind}.png`.
  - `LoyaltyCardPreview.vue` props: `design: {background, foreground, label, logoUrl, businessName}`, `stripUrl: string`, `stampsCount`, `stampsRequired`, `rewardTitle`, `rewardsAvailable`, `displayCode`, `platform: 'apple'|'google'`, `qrValue?: string` (a placeholder pattern when absent). It renders per §10.1: 16px radius, layered shadow, and a glass highlight. The tilt follows device orientation and pointer, and is disabled under `prefers-reduced-motion`.
  - Program routes: resource `programs` (index, create, store, edit, update, destroy as soft delete) plus nested `programs.items` (store, update, destroy).
  - Validation: `stamps_required` integer 1 to 50, `stamp_cooldown_minutes` 0 to 10080, `max_stamps_per_day` nullable 1 to 50, `ends_at` after `starts_at`, colors `/^#[0-9A-Fa-f]{6}$/`, translatable fields `name.en` required and `name.ar` nullable.

- [ ] **Step 1: Write failing tests.**
  - `test_owner_updates_branding_and_low_contrast_is_rejected_with_suggestion`: foreground `#777777` on `#888888` gives a 422 on `foreground_color` with `suggested_foreground` in the error bag.
  - `test_manager_cannot_update_branding` returns 403.
  - `test_svg_logo_rejected`.
  - `test_logo_converted_to_png_within_bounds`: a 2000×2000 JPG is stored as PNG with height 150 or less.
  - `test_program_crud_with_arabic_translation`.
  - `test_lowering_stamps_required_returns_warning_flash` when cards exceed the new value (spec §5).
  - `test_branding_change_dispatches_card_design_changed`.
  - `test_staff_cannot_view_programs` returns 403.
  - `test_other_business_program_404`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement the backend, then the pages. The program form shows a two-column layout: the form on the start side, and a sticky live preview on the end side that updates `stripUrl` with a debounce of about 250ms on color or stamp changes, plus an Apple/Google toggle and a theme preset picker.
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS and the build succeeds.
- [ ] **Step 5:** Commit `feat: branding and program management with live card preview`.

---

### Task 16: Customers, cards and transactions admin

**Files:**
- Create: `app/Http/Controllers/Admin/{CustomerController, CardController, TransactionController, AuditLogController}.php`, the matching Form Requests, `app/Policies/{CustomerPolicy, LoyaltyCardPolicy}.php`, `app/Http/Resources/{CustomerResource, CardResource, TransactionResource}.php`, `resources/js/Pages/Customers/{Index, Show, Form}.vue`, `resources/js/Pages/Transactions/Index.vue`, `resources/js/Pages/Audit/Index.vue`, API controllers `Api/V1/{CustomerController, ProgramController, CardController, TransactionController}.php`
- Tests: `tests/Feature/Admin/CustomerAdminTest.php`, `tests/Feature/Api/CrudApiTest.php`

**Interfaces:**
- Consumes: `CustomerRegistrar`, `CardIssuer`, `LoyaltyCard::rotateQrToken`, `AuditLogger`, `DataTable`.
- Produces:
  - Customer index search covers name, email, phone (normalized) and `display_code`. Filters: program and card status. It's paginated at 15.
  - The customer Show page has a profile, a card per program (each with a `LoyaltyCardPreview`, a "copy card link" button, "rotate QR" with a confirm dialog, "suspend or activate", and a manual stamp adjustment that requires a note and writes an `adjustment` transaction plus audit), and timelines for stamp and reward history.
  - The transactions index filters by type, employee, program and date range. Staff see only their own rows (`canViewAllTransactions`). CSV export of the filtered rows is streamed (owner and manager).
  - Audit index: owner only.
  - API v1 resources follow §11: `customers`, `programs`, `programs/{id}/items`, `GET cards/{serial}`, `POST cards/{serial}/rotate-qr` and `GET transactions`.

- [ ] **Step 1: Write failing tests.** `test_search_by_display_code`. `test_search_by_phone_in_other_format`. `test_manual_adjustment_requires_note_and_audits`. `test_rotate_qr_changes_token_and_queues_sync`. `test_staff_sees_only_own_transactions`. `test_csv_export_streams_rows`. `test_api_customer_create_issues_card_when_program_given`. `test_api_resources_hide_tokens` (no `qr_token`, `public_token` or `*_hash` keys anywhere in the JSON).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: customer, card, transaction and audit management`.

---

### Task 17: Employees and invitations

**Files:**
- Create: `app/Http/Controllers/Admin/EmployeeController.php`, `app/Http/Controllers/Auth/AcceptInvitationController.php`, `app/Notifications/EmployeeInvitation.php`, `app/Services/Business/EmployeeInviter.php`, `resources/js/Pages/Employees/Index.vue`, `resources/js/Pages/Auth/AcceptInvitation.vue`
- Test: `tests/Feature/Admin/EmployeeAdminTest.php`

**Interfaces:**
- Produces:
  - `EmployeeInviter::invite(Business $business, string $email, BusinessRole $role, bool $canScan): Employee` creates the employee with `user_id = null` and `invitation_token_hash`. It mails a link to the route `invitations.accept` with `{token}`, valid for 7 days.
  - Accepting creates the user with a password, links the employee and sets `accepted_at`. It rejects an email that's already an employee elsewhere (one business per user, §5).
  - The owner can change a role or `can_scan` and deactivate (soft delete). The last owner can't be demoted or removed.
  - The employees page shows the last active time and scans in the last 30 days, as activity tracking.

- [ ] **Step 1: Write failing tests.** `test_owner_invites_and_invitee_accepts`. `test_expired_invitation_rejected`. `test_cannot_remove_last_owner`. `test_manager_cannot_invite`. `test_user_already_in_other_business_cannot_accept`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: employee invitations, roles and activity`.

---

### Task 18: Dashboard

**Files:**
- Create: `app/Services/Reporting/DashboardStats.php`, `app/Http/Controllers/Admin/DashboardController.php`, `app/Http/Controllers/Api/V1/DashboardController.php`, `resources/js/Pages/Dashboard.vue` (replace), `resources/js/Components/charts/{LineChart, BarChart}.vue`
- Test: `tests/Feature/Admin/DashboardStatsTest.php`

**Interfaces:**
- Produces: `DashboardStats::for(Business $business, CarbonPeriod $period): array{kpis: array{customers:int, active_cards:int, stamps:int, rewards_redeemed:int, deltas: array<string, float|null>}, stamps_per_day: list<array{date:string, count:int}>, rewards: list<array{date:string, issued:int, redeemed:int}>, top_programs: list<array{id:int, name:string, stamps:int, redemptions:int}>, recent: list<array{type:string, customer:string, employee:?string, at:string}>}`. Days are grouped in the business timezone, and missing days are zero-filled. The cache lasts 60 seconds per business and period. Deltas compare against the previous period of equal length.
- Period presets: 7, 30 or 90 days, with 30 the default (`?period=30`).

- [ ] **Step 1: Write failing tests.** `test_kpis_count_only_own_business`. `test_stamps_per_day_zero_filled_in_business_timezone`. `test_delta_vs_previous_period`. `test_dashboard_page_props_shape` (`assertInertia`).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement, using `chart.js` + `vue-chartjs`. Charts read colors from CSS variables, mirror the x-axis in RTL (`reverse: dir==='rtl'`), and show a skeleton while Inertia reloads the period.
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: dashboard KPIs and charts`.

---

### Task 19: Public enrollment and customer card page

**Files:**
- Create: `app/Http/Controllers/Public/{EnrollmentController, CardPageController}.php`, `app/Http/Requests/Public/EnrollRequest.php`, `resources/js/Pages/Public/{Join, Card}.vue`, `public/wallet-badges/README.md` (the steps to download the official badges, per SETUP), `app/Http/Controllers/Admin/ProgramPosterController.php` (a printable page with the join QR)
- Routes:
  - `GET|POST /join/{business:slug}/{program}` with `throttle:enroll` (5/min per IP).
  - `GET /c/{publicToken}` (public; `X-Robots-Tag: noindex`; a 404 page for unknown tokens).
  - `GET /c/{publicToken}/state` returns JSON `{stamps_count, rewards_available, updated_at}` for the refresh-on-focus behavior.
  - `GET /programs/{program}/poster` (auth).
- Tests: `tests/Feature/Public/EnrollmentTest.php`, `tests/Feature/Public/CardPageTest.php`

**Interfaces:**
- Consumes: `CustomerRegistrar::findOrCreate`, `CardIssuer::issue`, `LoyaltyCard::findByPublicToken`, `AppleWalletPlatform::isConfigured`, `GoogleWalletPlatform::isConfigured`, `LoyaltyCardPreview`.
- Produces:
  - Enrollment takes name, phone or email (at least one), locale and a hidden honeypot field `website`. A filled honeypot gets a fake 302 success to a generic thank-you page with no record. It redirects to `/c/{publicToken}`. A program that isn't running shows a friendly "program unavailable" page.
  - The card page props are `{ card: {...summary, qr_svg: string (bacon SVG of the qr token)}, design, wallet: { apple_url: ?string, google_url: ?string } }`, with null URLs when unconfigured. Wallet buttons render the official badge images from `public/wallet-badges/{apple,google}-{en,ar}.svg` when present, and otherwise a styled text button.
  - The page sets no cookies other than session and CSRF.

- [ ] **Step 1: Write failing tests.** `test_enroll_creates_customer_and_card_and_redirects`. `test_enroll_same_phone_other_format_reuses_card`. `test_honeypot_creates_nothing`. `test_sixth_enroll_per_minute_throttled`. `test_inactive_program_shows_unavailable`. `test_card_page_hides_wallet_buttons_when_unconfigured`. `test_card_page_noindex_header`. `test_unknown_token_404`. `test_state_endpoint_returns_counts_only`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. The card page is mobile-first: the card is centered, a progress sentence is rendered with `trans_choice` ("2 more visits to your free blow-dry"), wallet buttons are stacked, and the card refreshes on `visibilitychange` through `/state`. A count increase animates the newest stamp in (scale 0.6 to 1 with an overshoot, skipped under reduced motion).
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: public enrollment and customer card page`.

---

### Task 20: Staff scanner page

**Files:**
- Create: `app/Http/Controllers/ScannerController.php` (renders the page), web routes `POST /scan/lookup|stamp|redeem` reusing `ScanController` actions under the `web` + `auth` + `can:scan` + `throttle:scan` middleware, `resources/js/Pages/Scanner/Index.vue`, `resources/js/Composables/useQrScanner.js`, `public/manifest.webmanifest`, scanner icons
- Test: `tests/Feature/ScannerPageTest.php`

**Interfaces:**
- Consumes: the Task 9 controller actions and resources (the same JSON over the session), and `ScannerLayout`.
- Produces: `useQrScanner(videoEl): { start(), stop(), onDecode(cb), error: Ref<string|null>, torch: { supported, toggle() } }`. The underlying library is the executor's choice (§4). It ignores repeat decodes of the same value for 3 seconds.
- Flow:
  1. Decode, then lookup. The result sheet shows the name, the stamp dots and the reward badge.
  2. The **Add stamp** primary button (auto-submit after decode, as a toggle stored in localStorage, default off) is a single tap.
  3. The item selector appears only when the program has items.
  4. **Redeem reward** appears when `available_rewards` is not empty and asks for confirmation.
  5. Results show as green or red full-width banners with `navigator.vibrate` and a short beep.
  6. A fresh `idempotency_key = crypto.randomUUID()` is used per user action, and the same key is reused on network retry.
  7. A manual entry fallback accepts a pasted token or a display code. A display code leads to a customer search link for manager and owner, and for staff shows "ask a manager".

- [ ] **Step 1: Write failing tests.** `test_scanner_page_requires_scan_ability`. `test_web_stamp_endpoint_uses_session_auth_and_csrf`. `test_web_stamp_same_envelope_as_api` (the error code `cooldown_active` looks the same in both).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Touch targets are 48px or more, the base font is 18px or more, there's no sidebar, and there are camera-permission states (prompt, denied with instructions, no camera, which falls back to manual entry).
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: mobile staff scanner`.

---

### Task 21: Platform admin businesses view

**Files:**
- Create: `app/Http/Controllers/Platform/BusinessController.php`, `resources/js/Pages/Platform/Businesses/{Index, Show}.vue`, a `platform-admin` gate middleware group under `/platform`
- Test: `tests/Feature/Platform/PlatformBusinessTest.php`

**Interfaces:**
- Produces: list, search and show (counts, owner, created) for all businesses through `withoutGlobalScope('business')`, plus suspend and restore (`businesses.suspended_at`, an added nullable column). When suspended, `EnsureEmployee` shows the business as suspended and scans return 403 `business_suspended`. Every action is audited with `business_id = null`.

- [ ] **Step 1: Write failing tests.** `test_non_admin_forbidden`. `test_admin_lists_all_businesses`. `test_suspended_business_cannot_scan`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `php artisan test` and `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat: platform admin business oversight`.

---

### Task 22: Demo data, setup docs and end-to-end verification

**Files:**
- Create: `database/seeders/DemoSeeder.php` (called from `DatabaseSeeder` when `app()->isLocal()`), `docs/SETUP.md`, `app/Console/Commands/WalletDoctor.php` (`wallet:doctor`)
- Modify: `README.md`

**Interfaces:**
- Produces:
  - `DemoSeeder` creates 2 businesses: "Lumière Salon" (preset `rose`, locale `ar`, Arabic translations) and "Brew Lab Coffee" (preset `sand`, locale `en`). Each gets an owner, a manager and staff (password `password`, emails `owner@lumiere.test` and so on, printed by the seeder), 2 programs with items, 40 customers with cards at varied progress, and 60 days of transactions spread with realistic weekday peaks, so the charts look alive. Platform admin: `admin@loyalty.test`.
  - `wallet:doctor` reports for each platform whether it's configured, then checks that files exist and are readable, that the key matches the certificate (`openssl_x509_check_private_key`), the certificate expiry date, that the WWDR subject contains "Apple Worldwide Developer Relations", whether the web service URL is HTTPS, and whether the Google service-account JSON parses and gets a token (only with `--live`). It exits non-zero on any failure. It never prints secrets.
  - `docs/SETUP.md` (§13.5) covers every env key with its meaning, the local run (Laragon, `npm run dev`, `php artisan queue:work redis --queue=wallet,default`, `php artisan schedule:work`), ngrok for a public HTTPS `APP_URL`, the Apple steps (Identifiers → Pass Type IDs; the CSR from Keychain or the OpenSSL commands given; download the `.cer`; convert `.cer` + key into the PEM files with the exact `openssl` commands; WWDR G4 download and conversion; team ID; install on an iPhone over ngrok; Console logs for debugging), the Google steps (Cloud project → enable the Google Wallet API → service account + JSON key → Pay & Wallet Console → issuer ID → add the service account as a user → demo mode test accounts → request publishing access), the official badge downloads, a production checklist (HTTPS, queue supervisor, Horizon on Linux, `storage/app/private/wallet` permissions, backups), and a "what is verified vs. what needs live credentials" table.

- [ ] **Step 1:** Write `test_demo_seeder_runs` (`$this->seed(DemoSeeder::class)` with no errors, and the business count is 2) and `test_wallet_doctor_reports_unconfigured_without_crashing` (`artisan('wallet:doctor')->assertExitCode(1)` with "Apple Wallet: not configured" in the output).
- [ ] **Step 2:** Run. Expected: FAIL. Implement. Run. Expected: PASS.
- [ ] **Step 3:** End-to-end on MySQL: run `php artisan migrate:fresh --seed`. Expected: no errors.
- [ ] **Step 4:** Run the full suite with `php artisan test`. Expected: all PASS. Record the count in the final report.
- [ ] **Step 5:** API smoke test with curl against `http://loyalty.test` (Laragon) or `php artisan serve`. Get a token for `staff@lumiere.test`, then lookup, stamp (200), stamp again (422 `cooldown_active`), stamp with the same idempotency key (200 `replayed:true`), then a bogus token (404 `invalid_card`). Capture the outputs.
- [ ] **Step 6:** Generate a `.pkpass` with test certificates: `php artisan tinker` with `TestCertificates` config, writing to `storage/app/private/sample.pkpass`. Unzip it and list the files (`pass.json`, `manifest.json`, `signature`, images, both `.lproj`). Verify the signature with `openssl smime -verify -inform DER -in signature -content manifest.json -noverify` → "Verification successful", and report it as **format-verified, not Apple-validated**.
- [ ] **Step 7:** Visual check. Run `npm run build`, open the dashboard, the program editor, the card page and the scanner in EN and AR at mobile and desktop widths (through the `run` skill or Playwright screenshots), and fix layout issues found.
- [ ] **Step 8:** Commit `docs: setup guide, demo data and wallet doctor`.
