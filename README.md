# Ecommerce AI Store

An Arabic, right-to-left e-commerce portfolio project built with PHP and MySQL. The application includes a customer storefront, account flows, order management, an administration area, and optional AI-assisted features. Its public web root is separated from private application configuration and services; it remains a single server-rendered PHP application, not two separately deployed services.

## The Problem

Small Arabic-language shops often rely on plain product listings with short, inconsistent descriptions, and store owners have no easy way to improve them or to understand what customers think in reviews. This project was built as a graduation project to solve that in one place: a complete Arabic RTL store where the owner can manage products, orders and stock, customers can browse, review and order, and Google Gemini helps improve product descriptions, analyse review sentiment, and suggest search keywords — all with credentials kept in environment variables, never in code.


## Project Overview

| Area | Implementation |
|---|---|
| Application | Server-rendered PHP with public routes and private app services |
| Database | MySQL with PDO |
| User interface | HTML, CSS, JavaScript, Bootstrap |
| Language and layout | Arabic, RTL |
| AI features | Optional Google Gemini API integration |
| Payment | Stripe Checkout integration prototype and development-only demo checkout |
| Deployment model | PHP web host with MySQL/MariaDB |

## Screenshots

### Storefront homepage

![Storefront homepage](docs/screenshots/storefront-homepage.png)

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
mysql -u root -p -e "CREATE DATABASE ecommerce_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p ecommerce_ai < database.sql
```

Start PHP's built-in server for local development:

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

Open <http://127.0.0.1:8000>.

The built-in PHP server is for local development, not production hosting. For Apache or Nginx, set the document root to the project's `public/` directory. Keep `.env`, `database.sql`, and `app/` outside the public document root.

## Environment Variables

| Variable | Required | Purpose |
|---|---:|---|
| `DB_HOST` | Yes | MySQL server hostname |
| `DB_USER` | Yes | MySQL username |
| `DB_PASS` | Yes | MySQL password |
| `DB_NAME` | Yes | Database name |
| `APP_ENV` | Yes | Use `development` locally and `production` on the live site |
| `APP_BASE_URL` | When using Stripe | Public site origin, with no trailing slash |
| `GEMINI_API_KEY` | No | Enables Gemini-powered features |
| `STRIPE_SECRET_KEY` | No | Stripe Checkout server-side secret; never expose it in browser code |

Keep real credentials in `.env` or your hosting provider's secret environment settings. Do not commit `.env`. Rotate any credential that has previously been shared or published.

## Test and Validation Report

| Check | Coverage | Result |
|---|---|---|
| PHP syntax validation | All 19 PHP application files using `php -l` | Passed |
| Product specification display | Applied the specifications migration locally; verified table rows render for all 8 sample products | Passed |
| Admin specification editing | Saving and editing specifications through the authenticated admin form | Not performed; requires an admin browser session |
| Stripe cart binding helper | Stable fingerprint across cart ordering; detects changed quantities and rejects invalid quantities | Passed |
| Stripe payment replay integration | Database-backed ownership, amount/currency, cart match, and one-time processing | Not performed; requires a configured database and Stripe credentials |
| Review authentication integration | Anonymous review submission against a live database | Not performed; requires a configured database |
| Production demo-payment guard | Confirms demo checkout returns HTTP 403 with `APP_ENV=production` | Verified |
| Public-root smoke check | Static asset returned HTTP 200; requests for `.env` and `database.sql` outside `public/` returned HTTP 404 | Passed |
| API-key exposure check | `.env` is ignored, untracked, and absent from local Git history; no common Gemini or Stripe key patterns were found in source or reachable local commits | Static check only; cannot verify copies outside this workspace or un-fetched remote history |
| Automated PHP test suite | No automated PHP test suite is currently included | Not available |
| Database-backed end-to-end testing | Requires a configured MySQL database and browser/manual test pass | Not performed |
| Live Gemini/Stripe testing | Requires valid external API credentials | Not performed |

Run PHP syntax validation from the project root:

```bash
find . -type f -name '*.php' -not -path './.venv/*' -print0 | xargs -0 -n1 php -l
```

The syntax check does not exercise database queries or browser workflows. A successful syntax check is not a substitute for end-to-end or payment testing.

## Deploy to InfinityFree

InfinityFree currently advertises PHP 8.4, MySQL 8.0 / MariaDB 11.4, FTP and online File Manager uploads, and free subdomains. Check its [official hosting page](https://www.infinityfree.com/) and your account panel for current availability and limits. This application is PHP/MySQL; it does not need FastAPI or a separate frontend host.

### 1. Create the hosting account

1. Sign up at [InfinityFree](https://www.infinityfree.com/).
2. Create a hosting account and choose a free subdomain, or connect a domain you already own.
3. Open the account's FTP/File Manager and locate the website document root (commonly named `htdocs`; use the directory shown in your panel).

### 2. Create and import the database

1. In the hosting control panel, open **MySQL Databases** and create a database and database user.
2. Copy the exact database name, username, password, and MySQL hostname shown in the panel. Shared hosts commonly use prefixed database names and a hostname other than `localhost`.
3. Open the database's **phpMyAdmin**, select the newly created database, and import `database.sql`.

`database.sql` contains table definitions and sample data only. It intentionally does not create or select a database, so it can be imported into the database name assigned by the hosting panel.

For an existing installation, import the SQL files in `database_migrations/` once and in filename order. They add the durable Stripe payment ledger and structured product specifications. The second migration also backfills specifications for the bundled sample products.

### 3. Upload the application files

Upload using FTP or the online File Manager. The recommended layout is:

```text
account-root/
├── .env
├── app/
│   ├── config/
│   └── services/
└── htdocs/                 # or the document root named in your panel
    ├── index.php           # upload the CONTENTS of local public/ here
    ├── assets/
    ├── admin/
    └── api/
```

- Upload the **contents** of the local `public/` directory into the hosting document root. Do not place the `public/` directory itself inside `htdocs/`.
- Upload `app/` beside the document root, not inside a publicly accessible directory.
- Prepare `.env` from `.env.example` on your computer, then upload `.env` beside `app/` (outside the document root). Do not upload `.env` into the document root.
- Do not upload `.git/`, `.venv/`, local database files, or development-only files. `database.sql` is only needed for importing through phpMyAdmin. Never upload a local `test-db.php` diagnostic file, and do not deploy `public/demo_payment.php` to production.

The application expects `app/` and `.env` to be readable by PHP while remaining outside the web document root. If your FTP/File Manager account does not allow access to the parent of `htdocs/`, stop before placing secrets or application config in a public folder; use a private directory supported by the host or ask for help adapting the deployment layout.

### 4. Configure production settings

Set the server-side `.env` values using the exact database credentials from the panel:

```dotenv
DB_HOST=the-hostname-from-your-panel
DB_USER=the-database-username-from-your-panel
DB_PASS=your-database-password
DB_NAME=the-database-name-from-your-panel
APP_ENV=production
DEMO_PAYMENT_ENABLED=false
APP_BASE_URL=https://your-site.example
GEMINI_API_KEY=
STRIPE_SECRET_KEY=
```

Keep `APP_ENV=production` and `DEMO_PAYMENT_ENABLED=false`; this disables demo payment. Set `APP_BASE_URL` to your public HTTPS site origin if configuring Stripe. Add a Gemini key only if you need AI features and the host permits outbound API requests. Never put API keys in JavaScript, HTML, or public files.

### 5. Create the administrator account

1. Register a customer account through the deployed website.
2. In phpMyAdmin, select the application database and run the following query after replacing the email with that account's email:

```sql
UPDATE users
SET user_type = 'admin'
WHERE email = 'your-admin-email@example.com';
```

Use a unique, strong password for the account. The project intentionally does not seed a default administrator.

### 6. Verify the deployment

- Open the website over HTTPS and confirm that the home page and product images load.
- Register a new customer, sign in, browse products, and check the cart and order pages.
- Sign in with the administrator account and verify the admin dashboard.
- Confirm that demo checkout is unavailable in production.
- If Gemini or Stripe is configured, test its outbound connection separately. Free-host restrictions may affect external API calls.

Do not use the Stripe prototype to accept real money. Its payment-to-order association, webhook handling, and post-payment inventory flow require a separate implementation and security review first.

### Troubleshooting

| Symptom | Check |
|---|---|
| Database connection error | Confirm `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` exactly match the hosting panel. Do not assume the hostname is `localhost`. |
| HTTP 500 after upload | Confirm the document root contains the contents of `public/`, the `app/` directory is beside it, and the host's PHP version/extensions meet the requirements. |
| Product uploads do not work | Confirm `public/assets/uploads/` exists and is writable by PHP using the host's recommended permissions. Avoid `777` permissions. |
| Gemini feature is unavailable | Check that `GEMINI_API_KEY` is set server-side and that outbound API requests are allowed by the host. |

## Repository Layout

| Path | Contents |
|---|---|
| `public/` | Web document root: PHP routes, storefront views, admin pages, API endpoint, and assets |
| `app/config/` | Database connection and environment loading; keep outside the document root |
| `app/services/` | Gemini integration service |
| `.env` | Local secrets and environment configuration; keep outside the document root and out of Git |
| `database.sql` | Database schema and sample data |
| `database_migrations/` | One-time schema and sample-data migrations for existing databases |

## Author

**Ahmed Abdu** — AI Augmented Full-Stack Engineer
- Portfolio: https://awjk2004-dev.github.io/awjk2004-dev/
- GitHub: https://github.com/awjk2004-dev
