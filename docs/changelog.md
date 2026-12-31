# Changelog

## 2026-12-28

### Added

- Complete Stage 1 solution architecture in `docs/architecture.md`.
- Mermaid architecture diagrams in `docs/architecture-diagrams.md`.
- Architecture Decision Records in `docs/architecture-decisions.md`.
- Risk and ambiguity register in `docs/risk-register.md`.
- External integration dependency register in `docs/integration-dependencies.md`.
- Laravel Boost development dependency and setup guidance.

### Modified

- No application implementation files or database schemas were modified.

### Fixed

- None.

### Stage 2 — Database Design

- Added complete MySQL database design specifications in `docs/database-design.md`.
- Added domain and consolidated ER diagrams in `docs/er-diagram.md`.
- Added composite indexing, partitioning and pagination guidance in `docs/database-indexing-strategy.md`.
- Added retention and secure-deletion policy in `docs/data-retention-policy.md`.
- Added database security, encryption and concurrency controls in `docs/database-security.md`.
- Reviewed critical ledger reservation and immutable verification evidence requirements.

### Database changes

- No database migrations or schema objects were created during Stage 2.

### API changes

- None; API contracts remain pending external LMS specifications.

### Security changes

- Architecture review identifies tenant isolation, signed webhooks, KMS-backed encryption and Secrets Manager as mandatory controls.

### Login Repair — 2026-12-28

- Made demo tenant and Foundation Admin seeding idempotent.
- Added an active local administrator password reset through `php artisan db:seed --force`.
- Added locked_until and last_login_at datetime casts to the User model.
- Added LoginOtpNotification to deliver OTPs through Laravel mail/AWS SES configuration.
- Verified browser login with `admin@example.com` and `ChangeMe123!` through password login and OTP.

### Blade Layout Fix — 2026-12-28

- Added `resources/views/components/layouts/app.blade.php` for the `<x-layouts.app>` anonymous component.
- Cleared compiled Blade views.
- Verified `/dashboard` renders successfully after login.
- PHPUnit: 14 passed, 34 assertions.

### Dynamic Application Panels — 2026-12-28

- Added tenant-scoped Customers/Sellers CRUD with GSTIN/PAN records and activity context.
- Added dynamic Invoice request list/detail and withdrawal workflow.
- Added ledger list/detail views with extracted row data.
- Added manual-verification queue/detail actions and checker approval/rejection workflow.
- Added user management, tenant settings, API health and audit views.
- Registered 37 web/API routes and added sidebar navigation links.
- Added customer Eloquent relationships and CustomerPolicy.
- Added maker-checker same-actor rejection enforcement.
- Validation: 17 PHPUnit tests passed with 43 assertions; Laravel Pint passed; frontend assets built successfully.

### Official 121finance Branding — 2026-12-28

- Downloaded the official 121finance SVG logo from `https://121finance.com/wp-content/uploads/2026/06/121_Finance_logo.svg`.
- Installed it as `public/121finance-logo.svg` on desktop and mobile login views.
- Added the same official SVG branding as `public/favicon.svg` and linked it globally in login and application layouts.

### E-way Bill Integration — 2026-12-28

- Added `EWayBillRegistryInterface` and provider-neutral configured/live adapter boundary.
- Added `EWayBillService` with 12-digit normalisation, live/cache lookup, usage logs and retry-safe failure handling.
- Added `ewaybill_registry_cache` migration and Eloquent cache model.
- Integrated E-way Bill registry evidence into verification orchestration.
- Added tenant E-way Bill lookup history and OCR evidence UI.
- Added dedicated lookup rate limiting and mock provider tests.
- External live activation remains pending official API credentials and request/response contract.
- Validation: 19 PHPUnit tests passed with 51 assertions; migration and frontend build passed.

## 2027-01-15

### Stage 3 — Laravel Foundation

- Added tenant, RBAC, OTP, request, document, ledger, rule, verification, API, notification and audit migrations.
- Added Laravel Horizon configuration and separate queue names.
- Added custom email/password + OTP login foundation and password reset.
- Added Blade, Tailwind and Alpine dashboard foundation.
- Added versioned LMS API routes with API key, tenant, correlation and idempotency middleware.
- Added AWS S3, KMS, Secrets Manager and SES abstraction classes.
- Added database, RBAC and API foundation tests.

### Database changes

- Eight Stage 3 migration groups created and validated successfully on MySQL 8.

### Security changes

- Tenant and integration context are resolved from authentication or API credentials.
- Plaintext third-party credentials and OTP values are not stored.

### Stage 3 validation

- Full MySQL migration pass succeeded after the final foundation migration.
- Database seeding succeeded.
- Laravel foundation tests passed: 6 tests, 16 assertions.
- NPM production build succeeded.
- Route registration verified: 14 foundation web/API routes.
- VS Code diagnostics report no errors.
- Redis CLI/Redis PHP extension are unavailable in the current Windows environment; Redis-backed production verification remains pending Linux/container setup.

## 2027-02-20

### Stage 4 — Invoice Verification Engine

- Added LMS PAN, GSTIN, receivable amount and e-invoice payload fields.
- Added invoice, ledger and e-way bill OCR interfaces and configured contract adapters.
- Added reusable deterministic invoice number, date, amount, GSTIN, PAN, vehicle, HSN, PIN and name normalisation.
- Added GST cache/live/confirmed-inactive lookup service with live/cache usage logging.
- Added transactional ledger resolution and balance reservation/release service.
- Added the 20-parameter deterministic business rules engine and immutable rule-set snapshots.
- Added STP/rejection/manual decision engine and verification history persistence.
- Added tenant-bound processing and webhook jobs with retries and failed-job handling.
- Added normalized result, source value and evidence snapshot persistence.

### Validation

- `php artisan test`: 13 tests passed, 31 assertions.
- Verified normalisation, LMS idempotency, STP, registry rejection and manual-review decision branches.

### Continuous Quality Control Review

- Verified fresh MySQL migrations and database seeding.
- Ran the full PHPUnit suite successfully: 13 tests, 31 assertions.
- Ran Composer dependency audit with no known vulnerabilities.
- Verified Vite frontend build and route registration.
- Added login, OTP, password-reset and LMS API rate limiting.
- Added transaction locking and attempt limits to OTP verification.
- Added failed-login counting and 15-minute account lock after five failures.
- Added tenant ownership validation for LMS seller/buyer identities.
- Added mandatory invoice-document validation and tenant-prefixed S3 key enforcement.
- Hardened idempotency replay handling to ignore expired keys.
- Laravel Pint formatting applied successfully.

### Known limitations

- External OCR, GSTN, Vahan and e-way API implementations require vendor specifications and credentials.
- Redis CLI/PHP Redis are unavailable in the current Windows environment.
- Horizon PCNTL/POSIX execution requires a Linux/container runtime.
- Password-reset delivery and SES integration are still pending a production mail workflow.
- Full policy/model coverage remains incomplete for modules not yet implemented.
