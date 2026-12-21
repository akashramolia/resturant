# Aristo Restaurant — Web + API

Restaurant management for Indian restaurants: menu, tables, orders, kitchen tickets (KOT) and GST billing.
Laravel 13 + Filament 5, same setup as Aristo Billing & GST. Runs on Hostinger shared hosting at
**https://aristo.org.in/resturant**. The Flutter app lives in [Restaurant-app](https://github.com/akashramolia/Restaurant-app).

## What v1 includes

| Area | Web panel | App API |
|---|---|---|
| Admin → Restaurants (`/resturant/admin`) | Add restaurant + owner login, plan, suspend / activate, staff logins, usage | – |
| Menu | Categories, items, veg / non-veg / egg, price, GST %, HSN, in stock toggle | `GET /menu`, `PATCH /menu/items/{id}/availability` |
| Tables & orders | Live table board, dine-in / takeaway / delivery orders, add items, merge tables, move to another table | `GET /tables`, `GET/POST /orders`, `POST /orders/{id}/items`, `POST /orders/{id}/merge` (`order_ids`), `POST /orders/{id}/move` (`dining_table_id`) |
| Kitchen (KOT) | Send to kitchen, printable KOT, kitchen screen (start / ready / served) | `POST /orders/{id}/kot`, `GET /kitchen/kots`, status endpoints |
| GST billing | Discount (% or ₹), coupon codes (flat or %, cap, minimum bill, dates, usage limit; owner/manager set them in Settings → Coupons), service charge, CGST + SGST per rate, round off, cash / UPI / card / split, printable 80 mm bill, cancel bill | `POST /orders/{id}/preview-bill`, `POST /orders/{id}/bill` (both take `coupon_code`), `GET /coupons`, `GET /invoices` |
| Reports | Sales, bills, average bill, payment modes, GST summary, item-wise, by type, by hour | `GET /reports/summary` |
| Staff & roles | Owner, manager, cashier, waiter, kitchen | Same roles enforced in the API |

API base: `https://aristo.org.in/resturant/api/v1` (Bearer token from `POST /auth/login`). Money is always a string with 2 decimals.

## Rules

- Money uses `brick/math` and `DECIMAL` columns, never float.
- Every tenant table has `restaurant_id`; the `BelongsToRestaurant` global scope filters by the signed-in user's restaurant. Never take `restaurant_id` from request input.
- Bill numbers: `PREFIX/2627/0001`, one series per restaurant per financial year (April–March), allocated under a row lock, never reused. A cancelled bill keeps its number.
- GST: restaurant sales are intra-state, so tax is split CGST / SGST per line (CGST = half rounded half up, SGST = rest).
- Web panel and API call the same `App\Domain\OrderService`.

## Local setup

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoRestaurantSeeder   # owner@demo.test / password
php artisan serve
```

Tests (MySQL): `vendor/bin/pest`, style: `vendor/bin/pint`, static analysis: `vendor/bin/phpstan analyse`.

## Deploy

Pull-based, like Aristo Billing: a Hostinger cron runs `deploy/hostinger-deploy.sh` every 2 minutes and deploys
`main` when it has a new commit (composer, migrate, optimize). Merging a PR into `main` is the release.

- App: `~/restaurant_app`, shared env: `~/restaurant_shared/.env`, web entry: `public_html/resturant` → `~/restaurant_app/public`.
- Admins: `php artisan restaurant:import-admins` copies the Aristo Billing platform admins (same email and password); it runs on each deploy and hourly.
