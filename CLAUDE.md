# CLAUDE.md — Aristo Restaurant (Web + API)

Laravel 13 + Filament 5 restaurant management (menu, tables, orders, KOT, GST billing). Serves the admin panel
(`/resturant/admin`), the restaurant panel (`/resturant/app`) and the REST API for the Flutter app (`akashramolia/Restaurant-app`).

## Hard rules

- No float for money or quantity: `brick/math` + `DECIMAL`. API sends money as strings.
- Tenant safety: models with `BelongsToRestaurant` are scoped to the current restaurant; never trust `restaurant_id` from input. Every new endpoint needs a tenant-isolation test.
- Business logic lives in `app/Domain` (`OrderService`, `BillCalculator`, `Reports`). Filament and API call it; no billing maths in controllers or pages.
- Bill numbers are allocated under the restaurant row lock and never reused.
- In Filament closures, name injected arguments by Filament's names (`$query`, `$record`, `$state`, `$data`, `$get`): a different name with a `Builder` type gets an empty builder.
- Must run on Hostinger shared hosting: pure PHP, database queue/cache/session, cron. Never touch the main `aristo.org.in` site or `/billing`.
- Never commit `.env` or secrets.

## Commands

```bash
vendor/bin/pint && vendor/bin/pest && vendor/bin/phpstan analyse
```
