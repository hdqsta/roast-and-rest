<p align="center"><img src="public/img/logo.svg" alt="Roast &amp; Rest" width="260"></p>

<p align="center">
  Table ordering for a café: guests scan the QR on their table, order from their phone and pay with QRIS.<br>
  Staff work from a cashier board, a bar queue and a delivery list.
</p>

<p align="center"><a href="https://github.com/hdqsta/roast-and-rest/actions/workflows/tests.yml"><img src="https://github.com/hdqsta/roast-and-rest/actions/workflows/tests.yml/badge.svg?branch=main" alt="Tests"></a></p>

> **Concept project.** Roast & Rest is a fictional café. The brand, menu and prices are made up, the menu photos are AI-generated, and the bundled QRIS image is a dummy that cannot be paid.

| Menu | Choose options | Pay |
|---|---|---|
| ![Menu](docs/screenshots/menu.png) | ![Options](docs/screenshots/options.png) | ![Payment](docs/screenshots/payment.png) |

![Cashier board](docs/screenshots/cashier.png)

## Why

Small cafés lose time taking orders and matching payments by hand. Here the guest orders from the table, and staff stay in control: prices are always recalculated on the server, orders move through a strict state machine, and every payment leaves a trace.

## Features

| Area | What it does |
|---|---|
| Public menu | `/` shows the menu and prices to anyone. Ordering still starts from a table QR. |
| Table QR | `/t/{token}` opens the menu for that table. Tokens can be regenerated, and QR cards with the café logo are printed from the admin panel, rendered on our own server. |
| Guest ordering | Categories, product options, cart, notes, order status page, and a list of today's orders. |
| Payments | Static QRIS confirmed by the cashier, or dynamic QRIS through Midtrans or Xendit. Unpaid orders expire after 15 minutes. |
| Webhooks | Signature check and event-level idempotency: a replayed callback never pays an order twice. An amount that differs from the order total holds the order for cashier review. |
| Staff boards | Cashier, bar station, delivery, and sold-out toggles. Thermal receipts on 58 mm paper. |
| Admin | Products, options, tables, staff accounts with roles (`admin`, `cashier`, `bar`, `waiter`). |

## Stack

Laravel 13, Livewire 3, Volt, Tailwind CSS 3, PostgreSQL. PHP 8.3+, Node.js 20+.

## Run it locally

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create the database and set `DB_USERNAME` and `DB_PASSWORD` in `.env`:

```bash
createdb -U postgres roast_and_rest
```

```bash
php artisan migrate --seed
php artisan storage:link
npm run build
php artisan serve
```

Log in at `/login` with `admin`, `kasir`, `barista` or `waiter` (password: `password`), then open **Tables** to get a table QR.

`php artisan schedule:work` runs the two background jobs: expiring unpaid orders and reconciling pending payments.

### Payment settings

| Variable | Purpose |
|---|---|
| `PAYMENT_GATEWAY` | `manual` (default), `midtrans` or `xendit` |
| `PAYMENT_EXPIRY_MINUTES` | How long a QRIS payment stays valid |
| `TAX_RATE` | Tax in percent on the subtotal |
| `MANUAL_QRIS_IMAGE` | Static QRIS image, a path under `public/` or a full URL |
| `MIDTRANS_*`, `XENDIT_*` | Gateway credentials |

Webhook URL: `https://your-domain/api/webhooks/payment/midtrans` (or `/xendit`).

## Tests

```bash
php artisan test
```

This uses in-memory SQLite. To run the same tests on PostgreSQL:

```bash
createdb -U postgres roast_and_rest_test
php artisan test -c phpunit.pgsql.xml
```

GitHub Actions runs both on every push to `main` and on pull requests.

## License

MIT, see [LICENSE](LICENSE).
