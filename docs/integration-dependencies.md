# Integration Dependencies

## 1. LMS Integration

**Purpose:** Receive verification requests and deliver signed final verification webhooks.

**Integration method:** Versioned REST API plus outbound HTTPS webhook. Exact schema is not defined yet.

**Authentication:** OAuth2 bearer token or tenant-scoped API key, tenant-specific credential and expiry/rotation policy.

**Input:** LMS request ID, invoice payload, party identity, invoice product/type, document references and optional idempotency/replay fields.

**Output:** Acknowledgement, request reference, status and final verification payload.

**Timeouts:** Short configurable request timeout for acknowledgement and webhook timeout bounded by queue infrastructure.

**Retries:** LMS submission is handled by idempotency. Webhook delivery uses bounded exponential retry and event ID; exhausted delivery requires review.

**Failure handling:** No silent decision change. Delivery failures are recorded, retried or escalated. Validation failures return typed API errors.

**Consumption tracking:** Count requests, acknowledgements, webhook attempts, successful deliveries and failures by tenant/integration.

**Security:** TLS, API-key rotation, OAuth2 scopes, replay protection, signature validation, tenant isolation and sanitised audit logs.

**Required dependency:** LMS OpenAPI/specification, OAuth2/API-key process, webhook endpoint, signing requirements and retry SLA.

## 2. Invoice OCR Vendor

**Purpose:** Extract invoice number, date, amount, party GSTIN/PAN, invoice type, place of delivery, HSN and IRN evidence.

**Integration method:** Provider-specific adapter behind `InvoiceOcrInterface`, using REST or vendor SDK based on provider contract.

**Authentication:** Secret-manager-backed API credential or signed SDK configuration.

**Input:** Sanitized invoice PDF, tenant/integration context and correlation ID.

**Output:** Raw extraction, normalized fields, confidence metadata, status and vendor document reference.

**Timeouts:** Separate connect and response timeouts configured per provider.

**Retries:** Retry only transport and documented transient provider failures; do not OCR the same document repeatedly after a successful snapshot.

**Failure handling:** OCR status and failure category remain stored. Dependent checks become `UNABLE_TO_VERIFY`, not pass or reject.

**Consumption tracking:** Count calls, pages/documents, latency, provider status and usage/billing.

**Security:** Private transfer, malware scan, tenant-bound object, no secret or sensitive document logging.

**Required dependency:** Vendor contract, credentials, limits, confidence semantics and test tenant/environment.

## 3. Ledger OCR Vendor

**Purpose:** Extract ledger rows, closing balance and last entry date.

**Integration method:** Independent adapter behind `LedgerOcrInterface`.

**Authentication:** Secret-manager-backed credentials.

**Input:** Ledger PDF and relationship/request context.

**Output:** Rows, closing balance, last entry date, row confidence and extraction metadata.

**Timeout handling:** Configured connect/read timeouts.

**Retries:** Safe for transient transport failures. OCR once per ledger document unless an explicit recovery creates a new attempt.

**Failure handling:** Ledger unreadable creates `UNABLE_TO_VERIFY` for dependent checks and no reservation unless separately available.

**Consumption tracking:** Document/page usage and provider status.

**Security:** Private storage, scan and tenant isolation.

**Required dependency:** Vendor contract and ledger PDF test samples.

## 4. E-way Bill OCR Vendor

**Purpose:** Extract e-way-bill number, vehicle, document type and goods details.

**Integration method:** Independent adapter behind `EWayBillOcrInterface`.

**Authentication:** Secret-manager-backed credentials.

**Input:** E-way-bill PDF.

**Output:** Normalized extraction and confidence metadata.

**Timeouts/retries:** Same bounded OCR policy as invoice OCR.

**Failure handling:** Dependent parameter is `UNABLE_TO_VERIFY` unless the rule marks it not applicable.

**Consumption tracking:** Provider usage and failure metrics.

**Security:** Private and tenant-bound document handling.

**Required dependency:** Vendor contract and representative PDF samples.

## 5. GSTN Search API

**Purpose:** Validate GSTIN status and party registration details.

**Integration method:** Adapter behind `GstRegistryInterface`; HTTPS provider API or documented gateway.

**Authentication:** Provider credentials and complete credential contract.

**Input:** Normalized GSTIN and lookup reason.

**Output:** Registration status, registration name/address, source, actual fetch timestamp and raw/normalized response.

**Timeout handling:** Short connect timeout and bounded read timeout.

**Retries:** Retry only safe transient failures. No stale cache rejection.

**Failure handling:** Live failure plus expired/missing cache returns `UNABLE_TO_VERIFY`. Inactive status requires live confirmation before rejection.

**Consumption tracking:** Separate live calls and cache hits, latency and provider usage.

**Security:** Secrets Manager, TLS and sanitized logs.

**Required dependency:** Official API documentation, sandbox/production credentials, rate limits, allowed retention, active/inactive semantics and cache refresh requirements.

## 6. Vahan Vehicle API

**Purpose:** Validate vehicle number and registry validity.

**Integration method:** Adapter behind `VahanRegistryInterface`.

**Authentication:** Provider credentials and documented signing/token process.

**Input:** Normalized vehicle registration number.

**Output:** Registry status, registration validity, vehicle metadata and source/fetch timestamp.

**Timeout/retry:** Bounded provider timeout with transient retry only.

**Failure handling:** Registry failure becomes `UNABLE_TO_VERIFY`.

**Consumption tracking:** Live calls and usage units.

**Security:** TLS, credentials in Secrets Manager and sensitive output minimization.

**Required dependency:** API documentation, credentials, response/field semantics and sandbox.

## 7. E-way Bill API — Phase 2

**Purpose:** Independently validate an e-way-bill identifier and status against the authority.

**Integration method:** Planned independent adapter behind `EWayBillRegistryInterface`.

**Authentication:** TBD by official API.

**Input:** E-way-bill number, invoice number/date/party/vehicle fields as mandated.

**Output:** API validity/status and source/fetch metadata.

**Timeout/retries:** Provider-specific bounded timeout and retry policy.

**Failure handling:** API failure is `UNABLE_TO_VERIFY`; no OCR-only pass/reject behavior is invented.

**Consumption tracking:** API calls and failures.

**Security:** Secrets Manager and TLS.

**Required dependency:** Official Phase 2 API documentation, credentials and test environment.

## 8. AWS S3

**Purpose:** Store and retrieve original and processed documents.

**Integration method:** AWS SDK, private buckets and KMS-encrypted objects.

**Authentication:** IAM role with least-privilege access.

**Input:** Tenant-prefixed object key, document stream and metadata.

**Output:** Object metadata and short-lived signed URLs.

**Timeout/retries:** AWS SDK bounded retry for transient storage operations.

**Failure handling:** Document storage/download failure remains a system failure or document validation failure with auditable state.

**Consumption tracking:** Storage usage and data operations.

**Security:** No public bucket/URL, KMS encryption, versioning, lifecycle and malware validation.

**Required dependency:** AWS account, bucket names, regions, IAM roles, KMS keys and retention/lifecycle policy.

## 9. AWS SES

**Purpose:** OTP and operational workflow notifications.

**Integration method:** AWS SDK/SES API.

**Authentication:** IAM role.

**Input:** Tenant-approved template and recipient.

**Output:** Delivery/attempt result and message ID.

**Timeout/retries:** Bounded SDK retry and notification queue retries.

**Failure handling:** OTP delivery failures are retried or audited, never exposed as credential evidence.

**Consumption tracking:** Send count and bounce/failure metrics.

**Security:** Verified domain, TLS, no secret or OTP logging.

**Required dependency:** AWS SES verified domain, identities and production approval/sandbox exit.

## 10. AWS Secrets Manager

**Purpose:** Store third-party credentials and webhook signing secrets.

**Integration method:** AWS SDK per runtime role.

**Authentication:** IAM role with secret ARN access.

**Input:** Secret ARN/version and purpose.

**Output:** Runtime secret value.

**Timeout/retries:** SDK bounded timeout/retry.

**Failure handling:** Integration is disabled/fails safely without logging secret values.

**Consumption tracking:** Access audit through CloudTrail and application usage records.

**Security:** Least privilege, rotation, encryption and secret separation by environment.

**Required dependency:** AWS account, IAM roles, secret naming/version policy and rotation owners.

## 11. AWS KMS

**Purpose:** Protect sensitive fields and S3 objects.

**Integration method:** AWS SDK and S3 KMS integration.

**Authentication:** IAM role with key usage grants.

**Input:** Plaintext or ciphertext context and key ARN.

**Output:** Ciphertext or decrypted application data.

**Timeout/retries:** SDK bounded retry.

**Failure handling:** Encryption/decryption failure is fatal to affected operation; no plaintext fallback.

**Consumption tracking:** CloudTrail and key usage metrics.

**Security:** Key policy separation, least privilege and audit.

**Required dependency:** AWS account, KMS key topology and rotation policy.

## 12. Malware Scanner

**Purpose:** Reject malicious PDFs before OCR or storage processing.

**Integration method:** Local daemon, ClamAV-compatible service or AWS-qualified vendor.

**Authentication:** Internal service authentication/mTLS where applicable.

**Input:** Temporary isolated PDF stream.

**Output:** Clean/rejected/error and scanner metadata.

**Timeout/retries:** Bounded scan timeout and retry only transient infrastructure failure.

**Failure handling:** Scan error prevents OCR processing and remains auditable.

**Consumption tracking:** Scan count, result and latency.

**Security:** Isolated processing and no permanent public access.

**Required dependency:** Approved scanner product, SLA and signature update policy.

## Required External Inputs — Consolidated

1. LMS API/OpenAPI specification, OAuth2/API-key model and webhook signing contract.
2. GSTN API documentation, sandbox/production credentials and rate limits.
3. Vahan API documentation, credentials and vehicle validity semantics.
4. E-way bill API documentation and credentials for Phase 2.
5. OCR vendor contract, credentials, PDF limits, confidence semantics and test set.
6. Malware scanner product and operational model.
7. AWS account, VPC, RDS, Redis, S3, SES, KMS and Secrets Manager configuration.
8. Invoice product and goods/service applicability matrix.
9. Ledger and partial-payment policy.
10. Rule severity and override policy.
11. Retention, RPO/RTO and secure deletion requirements.
12. Production domains and webhook endpoints.
