# Ecommerce AI Store

An Arabic, right-to-left e-commerce portfolio project built with PHP and MySQL. The application includes a customer storefront, account flows, order management, an administration area, and optional AI-assisted features.

## Project Overview

| Area | Implementation |
|---|---|
| Application | Server-rendered PHP |
| Database | MySQL with PDO |
| User interface | HTML, CSS, JavaScript, Bootstrap |
| Language and layout | Arabic, RTL |
| AI features | Optional Google Gemini API integration |
| Payment | Stripe Checkout integration prototype and development-only demo checkout |
| Deployment model | PHP web host with MySQL/MariaDB |

## Features

- Product catalog with search, sorting, and availability/price filters.
- Customer registration, login, shopping cart, and order history.
- Product reviews with optional AI sentiment analysis.
- Administrator dashboard for products, orders, and store statistics.
- Optional AI-assisted product-description improvements.
- Environment-based configuration for database credentials and API keys.
- CSRF tokens on supported form submissions.
- Demo payment is blocked when `APP_ENV=production`.

> **Payment notice:** The demo checkout does not process real payments. The Stripe flow is a project integration prototype and must receive a complete payment/security review before being used to accept real transactions.

## Requirements

| Requirement | Notes |
|---|---|
| PHP | PHP 8.x |
| Database | MySQL or MariaDB |
| PHP extensions | PDO MySQL, cURL, and Fileinfo |
| Web server | Apache, Nginx with PHP-FPM, or PHP's built-in development server |

## Local Setup

Run these commands from the project root:

```bash
cp .env.example .env
```

Edit `.env` with your local MySQL credentials. Import the sample schema and data:

```bash
mysql -u root -p < database.sql
```

Start PHP's built-in server for local development:

```bash
php -S 127.0.0.1:8000 router.php
```

Open <http://127.0.0.1:8000>.

The built-in PHP server is for local development, not production hosting. For Apache or Nginx, configure the document root to the project directory and ensure `.env` and `config/` are not publicly downloadable.

## Environment Variables

| Variable | Required | Purpose |
|---|---:|---|
| `DB_HOST` | Yes | MySQL server hostname |
| `DB_USER` | Yes | MySQL username |
| `DB_PASS` | Yes | MySQL password |
| `DB_NAME` | Yes | Database name |
| `APP_ENV` | Yes | Use `development` locally and `production` on the live site |
| `GEMINI_API_KEY` | No | Enables Gemini-powered features |
| `STRIPE_SECRET_KEY` | No | Stripe Checkout server-side secret; never expose it in browser code |

Keep real credentials in `.env` or your hosting provider's secret environment settings. Do not commit `.env`. Rotate any credential that has previously been shared or published.

## Test and Validation Report

| Check | Coverage | Result |
|---|---|---|
| PHP syntax validation | PHP application files using `php -l` | Run locally with the command below |
| Production demo-payment guard | Confirms demo checkout returns HTTP 403 with `APP_ENV=production` | Verified |
| Automated PHP test suite | No automated PHP test suite is currently included | Not available |
| Database-backed end-to-end testing | Requires a configured MySQL database and browser/manual test pass | Not performed |
| Live Gemini/Stripe testing | Requires valid external API credentials | Not performed |

Run PHP syntax validation from the project root:

```bash
find . -type f -name '*.php' -not -path './.venv/*' -print0 | xargs -0 -n1 php -l
```

The syntax check does not exercise database queries or browser workflows. A successful syntax check is not a substitute for end-to-end or payment testing.

## Hosting

This PHP/MySQL version can be deployed to PHP hosting that provides the required PHP extensions and MySQL access. Before deployment:

1. Create a production database and import `database.sql` only if its demo data is appropriate.
2. Set database and API credentials through the host's environment configuration where available.
3. Set `APP_ENV=production` so demo checkout remains disabled.
4. Confirm the hosting provider prevents public access to `.env`, `config/`, and SQL files.
5. Test registration, login, product browsing, cart, order history, and administrator access on the deployed site.
6. Do not accept real payments until the Stripe order/session association, webhook handling, and post-payment inventory flow have been fully reviewed and tested.

## Repository Layout

| Path | Contents |
|---|---|
| `index.php`, `product.php`, `search.php` | Storefront and product browsing |
| `login.php`, `register.php`, `logout.php` | Customer account flows |
| `cart.php`, `checkout.php`, `demo_payment.php` | Cart and checkout flows |
| `orders.php`, `payment_success.php` | Customer orders and payment return |
| `admin/` | Administration pages |
| `api/` | AI-related endpoints |
| `config/` | Database connection and shared configuration |
| `assets/` | Styles, scripts, vendor assets, and product images |
| `database.sql` | Database schema and sample data |
