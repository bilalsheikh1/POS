# Snap ERP

A Laravel retail starter with a staff ERP/POS and a customer-facing online store. Both sales channels share the same catalog, customers, branch inventory, orders, and stock movement ledger.

## Requirements

- PHP 8.3+
- Composer
- Node.js 20.19+ or 22.12+
- npm

## Run locally

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000` for the online store and `http://127.0.0.1:8000/login` for the staff portal.

The starter database uses SQLite at `database/database.sqlite`. Laravel's MySQL and PostgreSQL connections are also available; configure the corresponding `DB_*` values in `.env` before migrating.

## Demo staff account

- Email: `admin@snap.local`
- Password: `password`

Change these credentials and configure production environment values before deployment. The demo seeder deliberately creates this local-only account.

## Included workflows

- Staff sign-in protects the ERP routes.
- Dashboard shows today's paid sales, order counts, low stock and recent activity.
- POS supports customers, discounts, payment method, unit conversions and transactional stock deductions.
- Online customers can browse branch stock and place delivery orders. Orders reserve stock and remain pending until staff process them.
- Staff can complete or cancel online orders. Cancellation returns reserved stock to the branch.
- Product and variant setup records SKU, cost, selling price, base unit and opening stock.
- Inventory supports supplier delivery receipts (stock-in), audited stock adjustments, branch locations, and atomic inter-branch transfers.
- Each receipt records its supplier, invoice/reference, received quantities and purchase costs; receiving stock immediately increases that branch's on-hand quantity and creates stock-movement history.
- Orders and stock movements are persisted in the relational database.

The online checkout records cash-on-delivery orders for staff confirmation; no external payment gateway, delivery provider, tax configuration or production user/role administration is connected yet.

## Tests

```sh
php artisan test
```
