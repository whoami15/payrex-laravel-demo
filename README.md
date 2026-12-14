# PayRex Laravel Demo

Demo application for [PayRex for Laravel](https://github.com/whoami15/payrex-laravel), showing every feature of the package against your PayRex test account.

## Requirements

- PHP 8.3+
- Node.js 22.13+
- MySQL or SQLite
- [PayRex](https://dashboard.payrexhq.com/signin) account with test API keys

## Quick Setup

The demo installs the package from a `payrex-laravel` folder next to it, so clone both:

```sh
git clone git@github.com:whoami15/payrex-laravel.git
git clone git@github.com:whoami15/payrex-laravel-demo.git
cd payrex-laravel-demo
composer run setup
```

Add your PayRex **test** keys to `.env`:

```sh
PAYREX_SECRET_KEY=sk_test_...
PAYREX_PUBLIC_KEY=pk_test_...
```

Verify your configuration with Artisan:

```sh
php artisan about --only=payrex
```

## Webhooks

To receive webhooks locally, expose the app with a tunnel (for example `cloudflared tunnel --url http://localhost:8000`), create a test-mode webhook endpoint for the tunnel's URL plus `/payrex/webhook` (on the demo's Webhooks page or with `php artisan payrex:webhook-create`), and set its secret:

```sh
PAYREX_WEBHOOK_SECRET=whsk_...
```

The package's webhook route turns on once the secret is set.

## Demo Environment Flags

- `DEMO_AUTO_RESET=false` — When `true` on a public hosted demo, resets and re-seeds the SQLite/database tables daily via the scheduler. Keep `false` locally.
- `DEMO_ALLOW_WEBHOOK_DELETE=true` — Set to `false` on a public hosted demo to prevent visitors from deleting shared webhook endpoints.

## Running Locally

Log in with the seeded demo account from `database/seeders/DatabaseSeeder.php`, then start the dev server:

```sh
composer run dev
```

Run code quality and test checks:

```sh
composer run test
```
