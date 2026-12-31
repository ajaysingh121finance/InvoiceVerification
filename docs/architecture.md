# Invoice Verification Suite — Solution Architecture

## 1. Architectural Summary

The Invoice Verification Suite is an API-first, modular Laravel application for NBFC and bank invoice verification. It accepts LMS requests, securely processes invoice and optional ledger/e-way-bill documents, executes deterministic, versioned business rules, supports manual verification and checker approval, and returns signed webhook results.

The initial deployment is a modular monolith with a shared MySQL database and tenant-scoped data. External integrations and verification domains are isolated behind interfaces so vendors and LMS implementations can change independently. Redis and Laravel Horizon provide queue, cache and concurrency services. AWS S3, KMS and Secrets Manager provide document storage and secret protection.

### Core principles

- Tenant identity is resolved from authenticated web or integration context; payload `tenant_id` is never trusted.
- OCR, GSTN and vehicle-registry responses are evidence, never verification decisions.
- The BRE is deterministic and produces no AI/LLM result.
- Every published rule set is immutable and retained for historical replay.
- Hard-stop failures cannot be overridden by manual users.
- Ledger consumption is protected by MySQL transactions and atomic reservations.
- Every public API result is idempotent and correlated.
- Platform administrators are separate from NBFC roles and require explicit tenant context.

## 2. System Architecture

```mermaid
flowchart LR
    LMS[External LMS] -->|OAuth2/API Key| EDGE[WAF and Load Balancer]
    USERS[NBFC and Platform Users] --> EDGE
    EDGE --> APP[Laravel Web and API Application]

    APP --> DB[(MySQL 8)]
    APP --> REDIS[(Redis)]
    APP --> HORIZON[Laravel Horizon Workers]

    HORIZON --> QUEUES[Processing Queues]
    QUEUES --> OCR[OCR Adapters]
    QUEUES --> GST[GST Adaptor]
    QUEUES --> VEHICLE[Vahan Adaptor]
    QUEUES --> EWAY[E-way Bill Adaptor]

    APP --> S3[(AWS S3)]
    APP --> KMS[AWS KMS]
    APP --> SECRETS[AWS Secrets Manager]
    APP --> SES[AWS SES]

    HORIZON --> LMSHOOK[LMS Webhooks]
    LMSHOOK --> LMS
```

### Backend architecture

Laravel controllers accept HTTP requests and delegate to Form Requests, application services and domain services. Controllers remain thin. Complex logic is implemented in dedicated services and verification components.

Recommended application layers:

1. HTTP transport: controllers, middleware, resources and Form Requests.
2. Application orchestration: verification, LMS, webhook and workflow services.
3. Domain: ledger, document, OCR, GST, Vahan, e-way bill and BRE logic.
4. Persistence: Eloquent models and tenant-aware repositories only where they provide real benefit.
5. Infrastructure: AWS, Redis, queue, mail and vendor SDK adapters.

### Frontend architecture

Blade renders server-side HTML for sensitive financial workflows. Tailwind CSS provides responsive styling and Alpine.js provides limited progressive enhancement. Role and tenant checks remain server-side. No browser-side logic determines verification outcomes.

### Queue architecture

Separate queues isolate long-running OCR, registry, verification and notification work:

- `documents-high` / `documents-default`
- `ocr-invoice`, `ocr-ledger`, `ocr-eway`
- `registry-gst`, `registry-vahan`, `registry-eway`
- `verification`
- `webhooks`
- `notifications`
- `maintenance`

Laravel Horizon supervises workers. Jobs are idempotent, tenant-bound and carry a correlation ID. Retries use bounded exponential backoff. Permanent and exhausted failures move to a reviewed failed-job state.

### AWS architecture

- RDS or EC2-hosted MySQL for production, depending on recovery and IAM constraints.
- ElastiCache Redis for cache and queue infrastructure.
- S3 for originals and processed documents.
- KMS for envelope encryption of sensitive fields and S3 object encryption.
- Secrets Manager for third-party credentials and signing secrets.
- SES for OTP and operational notifications.
- CloudWatch, AWS WAF and CloudTrail for monitoring, security and operational traceability.

## 3. Multi-Tenancy

A shared database uses an explicit `tenant_id` on tenant-owned tables. Tenant resolution and isolation are enforced at each boundary:

- Web sessions bind the active tenant to the authenticated user.
- API credentials resolve a tenant and integration configuration.
- Global Eloquent scopes enforce normal tenant visibility.
- Explicit tenant foreign keys prevent cross-context records.
- Policies perform tenant and role authorisation.
- Jobs contain tenant context and are not tenant-selectable from request payloads.
- S3 objects use tenant-prefixed keys.
- Redis keys include tenant and integration identifiers.
- Audit, API usage and billing records include the tenant ID.
- Platform administration requires a separate role and explicit tenant context for cross-tenant operations.

The platform must never expose tenant identifiers merely to permit access to another tenant.

## 4. Module Architecture

### Authentication

Handles NBFC and platform authentication, email OTP login, expiry and attempt limits, secure sessions, password hashing, API credentials and login auditing. Dependencies: users, tenant context, OTP store, mail/SMS abstraction, audit logs and rate limiting.

### NBFC Dashboard

Aggregates tenant-scoped request counts, queue health, STP/rejection/manual-review metrics and API health. Dependencies: invoice requests, verification results, API consumption and audit services.

### Customers / Sellers

Manages seller and buyer master records and normalised GST/PAN identity. Dependencies: GST adaptor, tenant context, customer policies and ledger relationship records.

### Invoice Management

Creates and indexes LMS verification requests, maintains status history and exposes documents and results. Dependencies: LMS integration, invoice models, document service and verification orchestration.

### Document Management

Validates ownership, MIME type, size and PDF structure; downloads from authorised sources; performs malware scanning; stores originals and processed copies; generates signed URLs. Dependencies: S3, malware scanner, tenant policies and audit logging.

### OCR

Invoice, ledger and e-way-bill OCR are independent adapters. They return typed extraction evidence and metadata. Dependencies: document service, OCR vendor adapters, queue and API usage tracking.

### GST Adaptor

Provides cached and live GSTIN lookup evidence. It distinguishes cache/live source, actual fetch time, valid/expired cache and registry failures. It never decides a verification result directly.

### Vahan Integration

Normalises vehicle registry responses behind a versioned adapter contract. Vehicle validity remains a parameter result; the adapter does not decide invoice pass/reject state.

### E-way Bill Integration

Provides e-way-bill OCR in the current scope and a replaceable API adapter for the later Phase 2 implementation.

### Ledger Management

Stores immutable ledger snapshots, OCR data and closing balance evidence. Resolves latest ledgers and historical request ledgers, reserves balances atomically and releases reservations for rejected or withdrawn requests.

### Business Rules Engine

Owns platform rule types and tenant configuration, versioned rule sets, rule applicability and parameter evaluation. It is data-driven and has no vendor SDK dependencies.

### Verification Decision Engine

Orchestrates evidence collection, executes the BRE, determines STP, rejection or manual-review outcome, and preserves parameter evidence and rule-set snapshots.

### Manual Verification

Provides correction and adjudication capabilities to VERIFIER users. Corrections are audited and hard-stop fields remain protected.

### Checker Approval

Creates a separate maker-checker decision, prohibits self-approval and supports final manual verification/rejection.

### STP Queue

Exposes automatically processed success/rejection/manual-review work and operational metrics. It is derived from request state and never changes a decision directly.

### Integration Settings

Manages LMS, OCR and registry integration configuration references, credentials resolved through Secrets Manager and integration enablement. No secret values are stored in database columns.

### Users and Roles

Implements ADMIN, SETUP_ADMIN, VIEWER, VERIFIER and CHECKER roles plus platform roles. Uses Laravel Policies and Gates and denies cross-role escalation.

### API Health

Measures vendor and LMS integration availability, latency and failures. Supports circuit state and operational alerting without modifying verification evidence silently.

### API Consumption Logs

Records request counts, live/cache calls, vendor usage, costs, latency and outcomes separately by tenant and integration.

### Notifications

Provides SES/email and in-app notifications for OTP, workflow assignment, approval, rejection and system failures.

### Audit Logs

Records security, workflow, document, rule and configuration events with actor, tenant, correlation ID and timestamps.

### Platform Administration

Separates global administration from tenant administration and provides explicit, audited cross-tenant access.

## 5. End-to-End Workflows

### A. LMS submission

1. LMS authenticates and selects an integration credential.
2. API middleware resolves the tenant and integration.
3. Form Request validates mandatory identity and document inputs.
4. The request is checked for duplicates and replayed payload consistency.
5. A request snapshot, status and documents are persisted in a transaction.
6. An acknowledgement and/or request reference is returned.

### B. Acknowledgement and idempotency

A tenant-scoped idempotency key is required for LMS submissions. The key and canonical payload hash are stored. Repeated identical requests return the original acknowledgement. Reuse with a changed payload is rejected. A nonce or timestamp window may be required for replay protection.

### C. Document download and validation

1. Authorised S3 references are checked for tenant and object ownership.
2. Download size and transfer time are bounded.
3. MIME type and PDF structure are validated.
4. Malware scanning runs before OCR.
5. Successful files receive checksums and immutable originals.
6. Watermarked/processed copies are stored separately.

### D. OCR processing

Invoice OCR is mandatory. Ledger and e-way-bill OCR are conditional. Each document is OCR-processed once. Raw extraction, normalised extraction, confidence and vendor metadata are stored. OCR failure becomes `UNABLE_TO_VERIFY` for dependent checks; it does not become a false pass or arbitrary reject.

### E. GSTN lookup and caching

The GST adaptor checks the tenant-configured cache validity, with seven days as the default. Live data is fetched after expiry. For an inactive GSTIN, the system refreshes immediately and uses live confirmation before automatic rejection. Live failure with expired cache produces `UNABLE_TO_VERIFY`. Cache hits and live calls are tracked separately.

### F. Ledger selection and reuse

If the request includes a ledger, that ledger is stored and becomes the latest ledger for the seller-buyer relationship. If no ledger is included, the latest valid ledger reference for that relationship is selected. The selected ledger identity is preserved in the verification snapshot. Later ledgers never alter earlier requests.

### G. Sequential ledger processing and reservation

Requests sharing a ledger relationship are processed serially in received order. A transaction locks the relationship, ledger and reservation state; it calculates available balance and reserves the invoice amount according to the approved ledger policy. Reservation is released for rejection or withdrawal. Runtime or infrastructure failure leaves a controlled lock/recovery state instead of silently overwriting financial evidence.

### H. BRE execution

The engine loads the effective immutable rule set, determines applicability, normalises source values, compares evidence and emits parameter results. Overall disposition is based on severity and configured policy. The complete result snapshot is persisted transactionally.

### I. STP verification

STP occurs only when all applicable blocking rules pass and no applicable mandatory evidence is unresolved. A STP result is recorded and a signed LMS webhook is queued.

### J. Automatic rejection

A hard-stop failure or rejection policy produces `REJECTED`. The final result is immutable unless the request enters an explicit recovery or re-verification workflow that preserves all prior attempts.

### K. Manual verification

An unresolved or review-severity result creates `PENDING_MANUAL_VERIFICATION`. A verifier performs permitted corrections or refers the case for a second opinion. Correction and override reasons are mandatory where allowed.

### L. Checker approval

The case moves to `PENDING_CHECKER_APPROVAL`. A checker with appropriate authority approves/rejects and cannot approve a verification created or corrected by themselves. Hard-stop failures remain non-overridable.

### M. LMS webhook

A signed, tenant-scoped webhook payload is queued. Delivery has a unique event ID, correlation ID and idempotency key. Responses are audited. LMS acknowledgement retries are handled at the webhook event level.

### N. Retry after system failure

System failures can retry automatically only through controlled, idempotent transitions. The original evidence and status history remain. OCR is not repeated when it has a valid successful extraction. Ledger reservations remain protected while processing is retried. A terminal or timed-out failure requires administrative resolution.

### O. Historical reproduction

Historical requests retain the exact ledger, document references, OCR evidence, registry evidence, rule-set version and rule configuration snapshot. Reproduction loads the original evidence and immutable rules; it does not fetch live registry data unless a new evaluation attempt is explicitly created.

## 6. Verification Decision Workflow

The decision engine applies the following disposition hierarchy:

1. `NOT_APPLICABLE` rules do not affect the invoice outcome.
2. `UNABLE_TO_VERIFY` produces manual review for a non-hard-stop required field.
3. Hard-stop `FAIL` produces automatic rejection and cannot be overridden manually.
4. Review-severity `FAIL` produces manual review and may be overridden only with authorization and an audit reason.
5. Information-only `FAIL` remains visible but does not block STP.
6. Missing mandatory goods-specific evidence does not silently pass.
7. Goods checks do not execute on applicable service invoices.

Every parameter must retain its source values, normalised values, comparison values, rule configuration, applicability, severity, timestamp and evidence reference.

## 7. Status Transition Matrix

The centrally defined transition table is authoritative:

- `RECEIVED -> ACKNOWLEDGED -> QUEUED -> PROCESSING`
- `PROCESSING -> OCR_PROCESSING -> BRE_PROCESSING`
- `BRE_PROCESSING -> STP_VERIFIED`
- `BRE_PROCESSING -> REJECTED`
- `BRE_PROCESSING -> PENDING_MANUAL_VERIFICATION`
- `PENDING_MANUAL_VERIFICATION -> MANUAL_VERIFICATION_IN_PROGRESS`
- `MANUAL_VERIFICATION_IN_PROGRESS -> PENDING_CHECKER_APPROVAL`
- `PENDING_CHECKER_APPROVAL -> MANUAL_VERIFIED`
- `PENDING_CHECKER_APPROVAL -> MANUAL_REJECTED`
- `PENDING_CHECKER_APPROVAL -> MANUAL_VERIFICATION_IN_PROGRESS`
- Active processing states may move to `SYSTEM_FAILED` under controlled failure handling.
- Non-final active states may move to `WITHDRAWN`.
- `SYSTEM_FAILED -> QUEUED` is permitted only for a valid retry.

Terminal states require explicit administrative recovery or a new verification attempt and retain the original history.

## 8. Business Rules Architecture

### Rule library

Platform-owned libraries define supported check types:

- Exact match
- Numeric comparison with tolerance
- Date comparison within a window
- Name similarity
- Registry status
- Value in permitted list
- Ledger-specific comparison

### Rule configuration

Each tenant rule set configures:

- Enabled/disabled
- Severity
- Numeric tolerance
- Date threshold/window
- Name similarity threshold
- Applicable product
- Applicable invoice type
- Applicable document combination
- Effective date and published version

### Rule versioning and governance

Setup Admin proposes a change. Admin approves publication. The proposed version is tested against historical requests before effective-date publication. Each published version is immutable. Rollback creates a new version. Historical requests retain the exact version used.

### Rule execution

`RuleSetResolver -> ParameterApplicability -> Normaliser -> Comparator -> EvidenceSnapshot -> ParameterResult -> DecisionAggregator`.

### Example parameter evaluation

Invoice amount from OCR is `₹1,00,000`; ledger OCR amount is `₹1,00,020`; the tenant rule tolerance is 0.25%. The normalised values become integer minor units or an approved decimal representation. The comparison value is 20 and the ratio difference is 0.02%. The result is `PASS` with parameter ID `INVOICE_AMOUNT_VS_LEDGER`, source references and execution metadata. The rule-set version and applicable severity are retained.

### Reason codes

Reason codes are centrally enumerated and stable. Human-readable reasons are generated from templates and never derive a decision outside the rule engine. Codes identify match, mismatch, missing evidence, registry failure and not-applicable conditions.

## 9. Infrastructure and Environments

### Development

- Local Windows/XAMPP or a containerised PHP runtime
- PHP 8.3+; local PHP 8.5.13 currently available
- MySQL 8.0+
- Redis local or containerised
- Mail log/Sink
- Local S3 emulator or isolated dev bucket
- Mock external integrations
- No production credentials

### Staging

- TLS-enabled application
- Managed MySQL and Redis
- Horizon worker service
- Scheduler service
- Dev AWS accounts, KMS and Secrets Manager namespaces
- Test S3 bucket and malware scanning
- Contract-test vendor sandboxes
- Production-like IAM separation

### Production

- WAF and load balancer
- Horizontally scaled Laravel application fleet
- RDS MySQL with PITR and replicas as required
- ElastiCache Redis
- Dedicated Horizon worker autoscaling
- Dedicated scheduler instance or managed scheduling
- KMS and Secrets Manager
- S3 lifecycle and server-side encryption
- SES production configuration
- CloudWatch/central observability, CloudTrail and alerting

### Operations

- Database migrations require staged approval and rollback/forward-fix plans.
- Horizon and workers deploy independently where compatible.
- Backups are encrypted and restore-tested.
- Disaster recovery uses documented RPO/RTO targets after business approval.
- Retention and secure deletion apply to documents, registry snapshots and audit records.

## 10. Deployment Architecture

```mermaid
flowchart TB
    INTERNET[Internet] --> WAF[AWS WAF]
    WAF --> ALB[Application Load Balancer]
    ALB --> WEB[Laravel Web/API Instances]

    WEB --> RDS[(RDS MySQL)]
    WEB --> REDIS[(ElastiCache Redis)]
    WEB --> S3[(S3 Documents)]
    WEB --> SECRETS[Secrets Manager]
    WEB --> KMS[KMS]

    HORIZON[Horizon Worker Fleet] --> REDIS
    HORIZON --> RDS
    HORIZON --> S3
    HORIZON --> SECRETS
    HORIZON --> KMS

    SCHEDULER[Laravel Scheduler] --> REDIS
    SCHEDULER --> RDS

    WEB --> LOGS[CloudWatch Logs]
    HORIZON --> LOGS
    WEB --> SES[SES]
```

## 11. Architecture Assumptions and Decision Needs

### Assumptions

- Laravel 12 or a compatible stable version is used; the existing project currently declares Laravel 13.17 and must be reconciled as a framework-alignment decision before implementation.
- Initial tenancy is database-shared with `tenant_id` isolation.
- LMS, GSTN, Vahan and OCR contracts are unavailable.
- PDF is the initial accepted document format.
- Verification is asynchronous after synchronous acknowledgement.
- Redis is the operational queue/cache and MySQL is authoritative for financial reservations and status transitions.

### Business decisions required

- Financial definition of closing balance and outstanding receivable.
- Treatment of partially paid invoices.
- Ledger reservation and release policy.
- First seller-buyer pair rule threshold and identity source.
- Missing ledger policy.
- Goods/service applicability matrix.
- OCR correction permissions for hard-stop fields.
- IRN and e-way-bill validation authority.
- Webhook retry limits and expiry.
- Retention periods and recovery targets.

No financial rule is to be invented before these decisions are approved.
