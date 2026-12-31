# Developer Guide

## Requirements

- PHP 8.3+
- Composer
- MySQL 8+
- Redis
- Node.js and npm
- AWS credentials or IAM role for external integrations

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run dev
php artisan serve
```

## Development credentials

The database seeder creates `admin@example.com` with password `ChangeMe123!` only for local development. Change or remove it before sharing or deploying.

## Testing

```bash
php artisan test
npm run build
```

Tests use SQLite in-memory configuration by default from `phpunit.xml`.

## Conventions

- Controllers remain thin.
- Form Requests validate public inputs.
- Policies/Gates enforce RBAC.
- Tenant IDs originate from authenticated context or API credentials.
- External integrations use dedicated service abstractions.
- Financial values use DECIMAL database columns.
- Queue jobs must be tenant-bound and idempotent.

## Running Horizon

Redis must be available. Horizon workers require PCNTL/POSIX and therefore run in Linux/container production. Windows local development may use `php artisan queue:work` with Redis instead.
