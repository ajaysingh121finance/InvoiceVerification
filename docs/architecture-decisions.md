# Architecture Decision Records

## ADR-001 — Shared-Database Multi-Tenancy

**Status:** Proposed — implementation requires platform security approval.

**Context:** The application must support multiple NBFCs and banks while limiting initial infrastructure complexity.

**Decision:** Use a shared MySQL database with mandatory `tenant_id` ownership and tenant-aware global scopes. Platform administration uses a separate role hierarchy and explicit tenant context.

**Consequences:** Lower infrastructure cost and easier cross-tenant reporting, but every table, relation, job and file operation requires isolation controls. A missed tenant filter has a high impact, so tenant isolation tests are mandatory.

**Alternatives considered:** One database per tenant (strong isolation but high operational cost), schema-per-tenant (complex migrations and connection routing).

## ADR-002 — MySQL 8.0+

**Status:** Accepted.

**Context:** The application requires relational integrity, transactions, pessimistic locking and a mature managed AWS deployment option.

**Decision:** Use MySQL 8.0 or later with InnoDB, foreign keys and transaction isolation appropriate to ledger operations.

**Consequences:** Strong consistency for verification and ledger reservations. Redis remains non-authoritative. Migration and locking strategies require database concurrency testing.

## ADR-003 — Laravel Modular Monolith

**Status:** Accepted.

**Context:** The suite has many interconnected domains but limited initial deployment complexity and staffing.

**Decision:** Implement one Laravel application organized by domain modules with interfaces and dependency injection. Controllers remain transport-only; domain logic remains in services and dedicated engines.

**Consequences:** Fast development and transactional consistency, while module boundaries preserve future extraction opportunities. Large service classes are avoided.

## ADR-004 — Blade, Tailwind CSS and Alpine.js

**Status:** Accepted.

**Context:** The initial product is an enterprise administrative and verification suite, not a SPA-heavy application.

**Decision:** Use server-rendered Blade, Tailwind CSS and limited Alpine.js progressive enhancement.

**Consequences:** Smaller attack surface and simpler server-side authorization. Business logic remains server-side and Blade is kept free of complex rules.

## ADR-005 — Redis Queues and Laravel Horizon

**Status:** Accepted.

**Context:** OCR, registry, document and webhook operations are asynchronous and potentially long-running.

**Decision:** Use Redis-backed queues and Laravel Horizon with separate queues for documents, OCR, registry calls, verification, webhooks and notifications.

**Consequences:** Improved throughput and observability. Queue payloads contain tenant context and correlation IDs. Redis is not used as the sole authority for financial or verification data.

## ADR-006 — AWS S3 for Document Storage

**Status:** Accepted.

**Context:** The system requires durable, private and scalable document storage.

**Decision:** Store originals and processed/watermarked copies in private tenant-prefixed S3 paths. Use server-side KMS encryption and short-lived signed URLs.

**Consequences:** Public permanent URLs are prohibited. Object ownership and malware status are verified before access. Lifecycle retention is configurable.

## ADR-007 — AWS KMS and Secrets Manager Encryption Strategy

**Status:** Accepted.

**Context:** Third-party credentials and sensitive fields require separation of encryption keys and secret configuration.

**Decision:** Store credential values only in AWS Secrets Manager or an external secret store and database references to secret names/versions. Use AWS KMS-backed envelope encryption for selected application fields and S3 objects.

**Consequences:** Database compromise has reduced credential exposure. Rotation and IAM policy review are mandatory. Plaintext secrets never appear in database fields or application logs.

## ADR-008 — Ledger Concurrency Control

**Status:** Proposed — requires the approved financial ledger model.

**Context:** Multiple requests may consume the same invoice closing balance.

**Decision:** Process seller-buyer ledger requests sequentially in received order. Resolve the exact ledger inside a MySQL transaction, lock the relationship and ledger reservation state, and create an authoritative reservation before finalizing STP. Release reservations for rejected or withdrawn requests.

**Consequences:** Prevents concurrent double allocation. Redis locks may provide operational serialization but MySQL transactions are authoritative. The exact closing balance formula remains a business approval dependency.

**Alternatives considered:** Optimistic balance updates (insufficient under concurrent contention), application-only locking (not durable across processes).

## ADR-009 — GSTN Cache Policy

**Status:** Proposed — cache validity configurable with a seven-day default.

**Context:** GSTN lookup latency, cost and rate limits make caching useful, but stale registry data must not reject an invoice.

**Decision:** Cache GSTIN responses by tenant and GSTIN. Use cached data only within the configured validity period. On expiry, call live GSTN. If a live result indicates inactive status, refresh immediately and confirm active/inactive status with live authority before rejecting. Live failure with expired cache yields `UNABLE_TO_VERIFY`.

**Consequences:** Cache hits and live calls are tracked separately. Cache data is evidence and never directly decides a result.

## ADR-010 — LMS and Vendor API Authentication

**Status:** Proposed until contracts are available.

**Context:** LMS and third-party vendors require secure authenticated communication.

**Decision:** Use OAuth2 for supported clients where available, with API keys for LMS integrations that require tenant-scoped credentials. Implement key expiry, rotation, replay protection and per-tenant audit records. Vendor credentials are secret-manager backed.

**Consequences:** API-key support is common but weaker than OAuth2. All LMS callbacks use signed webhook deliveries and tenant-specific verification secrets.

## ADR-011 — Immutable Business Rule Versioning

**Status:** Accepted.

**Context:** Historical verification decisions must remain reproducible and the same rule set must be retained by each request.

**Decision:** Publish immutable rule-set versions with effective dates. Changes require proposal and approval. Rollback creates a new version. Verification requests store rule-set IDs/versions and evidence snapshots.

**Consequences:** Storage and historical testing requirements increase, but financial reproducibility is preserved.

## ADR-012 — Deterministic Verification

**Status:** Accepted.

**Context:** The system must not use AI or probabilistic models for financial decisions.

**Decision:** Verification decisions are produced exclusively by applicable, versioned rules over normalised evidence. OCR confidence can influence review applicability but cannot substitute for a rule.

**Consequences:** Integrations can change while the core decision engine remains deterministic.

## ADR-013 — Modular Integration Contracts

**Status:** Accepted.

**Context:** LMS, OCR, GST, Vahan and e-way-bill providers may differ.

**Decision:** Define typed application interfaces for each external domain. Implement provider adapters and test/mock implementations separately.

**Consequences:** The BRE and verification engine remain provider-independent. Provider contract tests are mandatory.

## ADR-014 — Laravel Framework Version

**Status:** Decision required.

**Context:** The master instructions prefer Laravel 12 or a compatible stable version. The existing repository declares Laravel 13.17.

**Decision needed:** Confirm whether Laravel 13 is acceptable as a compatible stable version or whether the project must be rebuilt/aligned on Laravel 12.

**Recommendation:** If Laravel 13 is stable and approved for the organization, retain it only if all required packages and deployment dependencies support it. Otherwise align to Laravel 12 before application implementation.

## ADR-015 — API Retry and Webhook Retry Policy

**Status:** Proposed — limits require business approval.

**Decision:** Implement bounded exponential retry for transient integration failures and signed webhook delivery. Use idempotency keys and event IDs. A terminal or exhausted delivery is reviewed rather than silently redelivered forever.

**Consequences:** LMS may receive the same event multiple times. LMS implementations must be idempotent by event and request ID.
