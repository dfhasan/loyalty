# Loyalty

Digital stamp cards for small businesses: customers keep their card in **Apple Wallet** or
**Google Wallet**, staff stamp it with a phone scanner, and owners run everything from a bilingual
(English / Arabic, right-to-left) admin panel.

- **Businesses and teams:** owner, manager and staff roles; email invitations; an audit log.
- **Programs:** stamps per reward, services, cooldowns, daily caps, start and end dates, card colours
  with a live preview of the real pass.
- **Customers:** public sign-up page with a printable QR poster, and a customer card page with live
  progress and wallet buttons.
- **Scanner:** a phone web app that adds stamps and redeems rewards, with the same rules and error
  codes as the API.
- **Wallets:** signed `.pkpass` passes with automatic updates (APNs), and Google Wallet loyalty
  objects with save links.
- **Dashboard:** KPIs and charts in the business's time zone.
- **Platform admin:** every business at a glance, with suspend and restore.
- **API:** `/api/v1` (Sanctum tokens) for scanning and integrations.

Built with Laravel 13, Inertia + Vue 3, Tailwind, MySQL and Redis.

## Quick start

```powershell
composer install; npm install
copy .env.example .env; php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan queue:work redis --queue=wallet,default   # separate terminal
```

Open `http://loyalty.test` and sign in as `owner@brewlab.test` / `password`. The seeder prints the other
demo accounts, and `admin@loyalty.test` is the platform admin.

Wallet credentials, HTTPS tunnels, production and what needs live credentials are covered in
**[docs/SETUP.md](docs/SETUP.md)**. Check the wallet set-up at any time with `php artisan wallet:doctor`.

## Tests

```powershell
php artisan test
```

Tests run on in-memory SQLite and never touch the network.
