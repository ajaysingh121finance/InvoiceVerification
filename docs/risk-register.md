# Risk and Ambiguity Register

## Status legend

- **Open — Business Approval:** requires product or financial owner decision.
- **Open — Technical Dependency:** external contract, credentials or environment required.
- **Mitigation Defined:** no implementation yet, but architecture controls are defined.

## R-001 — Closing balance calculation

**Status:** Open — Business Approval.

**Risk:** There is no approved formula for deriving closing balance or the invoice amount available for factoring.

**Required decision:** Define whether the balance is period-end, last-entry, available-after-partial-payment or another approved representation.

**Mitigation:** Ledger service must preserve source rows and closing balance evidence and must not calculate financial availability without an approved rule version.

## R-002 — Outstanding receivable reservation

**Status:** Open — Business Approval.

**Risk:** The meaning of reserving an invoice against closing balance is not specified.

**Required decision:** Define total and remaining ledger balance semantics, reservation amount, tolerance and release timing.

**Mitigation:** Implement a transactionally locked reservation table only after business approval. Reject or withdraw releases the reservation according to an approved policy.

## R-003 — Partially paid invoices

**Status:** Open — Business Approval.

**Risk:** Ledger rows may represent partial payment, and a simplistic full-invoice unpaid check could produce incorrect decisions.

**Required decision:** Define paid, partially paid and unpaid calculations and matching policy.

**Mitigation:** Preserve exact paid, unpaid and invoice amounts separately. Do not aggregate without an approved ledger rule.

## R-004 — First seller-buyer request approval

**Status:** Open — Business Approval.

**Risk:** It is unclear whether a pair is identified by GSTIN, PAN, relationship ID or normalised legal name.

**Required decision:** Approve pair identity precedence and whether buyer/seller direction matters.

**Mitigation:** Store canonical party identities and a relationship key. Start as a configuration-dependent rule until business policy is fixed.

## R-005 — Missing ledger handling

**Status:** Open — Business Approval.

**Risk:** When no ledger is included and no prior ledger exists, dependent parameter outcomes could be incorrectly rejected or passed.

**Required decision:** Decide mandatory/optional ledger behavior per invoice product and document combination.

**Mitigation:** Missing ledger produces `UNABLE_TO_VERIFY` for dependent checks unless the rule marks the parameter not applicable.

## R-006 — GSTN inactive confirmation

**Status:** Partially specified — implementation policy available, external contract missing.

**Risk:** Cached inactive status could cause stale rejection.

**Required behavior:** Immediately refresh an inactive GSTIN through live GSTN and never reject solely from stale cache.

**Dependencies:** GSTN API contract and credentials.

## R-007 — IRN signature verification

**Status:** Open — Technical and Business Approval.

**Risk:** OCR or an API response alone may not confirm IRN authenticity or signature validity.

**Required decision:** Define trusted IRN/e-invoice verification authority and signature-validation policy.

**Mitigation:** Implement IRN source evidence and hard-stop severity only after provider contract and cryptographic expectations are known.

## R-008 — E-way bill Phase 2

**Status:** Open — Technical Dependency.

**Risk:** OCR-only evidence may not validate an active or valid e-way bill.

**Required decision:** Approve Phase 2 scope and e-way API authority.

**Mitigation:** Create an independent OCR/API adapter boundary and keep OCR evidence separate from registry evidence.

## R-009 — OCR correction approval

**Status:** Open — Business Approval.

**Risk:** A verifier could alter evidence that affects a hard-stop result.

**Required decision:** Define allowed corrections and whether corrections affecting hard-stop parameters require checker sign-off.

**Mitigation:** Classify field editability against hard-stop metadata. Corrections are audited and require elevated approval where permitted.

## R-010 — LMS payload contract

**Status:** Open — Technical Dependency.

**Risk:** Required payload fields and webhook response shape cannot be finalized.

**Mitigation:** Define versioned API/OpenAPI contracts and a mock LMS implementation. Accept no tenant trust from payload fields.

## R-011 — API retry and duplicate handling

**Status:** Open — Business/Technical Approval.

**Risk:** Retries could process or reserve the same invoice multiple times.

**Mitigation:** Persist idempotency key and canonical payload hash, use unique request/event IDs and make job handlers idempotent.

**Decision needed:** Define idempotency retention period and duplicate changed-payload behavior.

## R-012 — Webhook failure and redelivery

**Status:** Open — Business/Technical Approval.

**Risk:** LMS may miss final verification outcomes or receive duplicate deliveries.

**Mitigation:** Signed webhook events with event IDs, attempt records and bounded retries. Provide a manual replay audit workflow.

**Decision needed:** Retry count, backoff, delivery expiry and signature rotation policy.

## R-013 — OCR vendor misread vs registry failure

**Status:** Mitigation Defined.

**Risk:** OCR and external API failures could be incorrectly classified as invoice mismatches.

**Mitigation:** Store separate evidence categories and allow only `UNABLE_TO_VERIFY` for unavailable evidence. Registry cache/live source is explicit.

## R-014 — Malicious PDFs and malware

**Status:** Mitigation Defined — vendor/product selection pending.

**Risk:** PDF parsing or vendor upload can expose the application to malicious content.

**Mitigation:** Strict size/type/PDF checks, isolated download and scan before OCR, private S3 storage and signed URLs.

## R-015 — Cross-tenant data access

**Status:** Mitigation Defined.

**Risk:** Tenant filters omitted in queries, jobs or file operations.

**Mitigation:** Global scope, tenant policy, explicit tenant keys, tenant-bound job context and automated tenant-isolation tests.

## R-016 — API abuse and replay

**Status:** Mitigation Defined.

**Risk:** Repeated API calls, brute force or replayed LMS payloads.

**Mitigation:** OAuth2/API-key authentication, rate limiting, timestamp/nonce replay protection where applicable and idempotency retention.

## R-017 — Credential leakage

**Status:** Mitigation Defined.

**Risk:** Vendor credentials or OTP/API secrets appear in logs or database fields.

**Mitigation:** Secrets Manager, KMS, secret references only in DB, sanitised structured logs and secret rotation playbooks.

## R-018 — Document tampering

**Status:** Mitigation Defined.

**Risk:** Document content changes after registration or before OCR.

**Mitigation:** Immutable original checksums, private S3 object metadata, malware status and audit events for every access or extraction.

## R-019 — Webhook forgery

**Status:** Mitigation Defined.

**Risk:** LMS may receive spoofed or altered webhook data.

**Mitigation:** HMAC or equivalent signature, time window, unique event ID and time-constant signature verification.

## R-020 — Privilege escalation

**Status:** Mitigation Defined.

**Risk:** NBFC users gain platform or higher tenant permissions.

**Mitigation:** Separate role hierarchies, policies/gates, explicit cross-tenant context and audit alerts.

## R-021 — Unauthorized verification override

**Status:** Mitigation Defined.

**Risk:** Review results or hard-stop failures are overridden without approval.

**Mitigation:** Hard-stop protection, mandatory reason, checker approval and maker-checker restrictions.

## R-022 — Ledger race condition

**Status:** Mitigation Defined — formula pending.

**Risk:** Multiple requests consume the same closing balance concurrently.

**Mitigation:** Sequential request processing, MySQL transaction locks and atomic reservation records.

## R-023 — Database compromise

**Status:** Mitigation Defined.

**Risk:** Sensitive tenant data or credentials are exposed.

**Mitigation:** Least-privilege DB credentials, encrypted fields, private network, TLS, KMS, secrets separation and rotation.

## R-024 — Insider access

**Status:** Mitigation Defined.

**Risk:** Internal administrator modifies data or bypasses workflow controls.

**Mitigation:** Separate platform roles, explicit approval context, immutable audit logs, alerting and least privilege.

## R-025 — Laravel framework version alignment

**Status:** Open — Technical Decision.

**Risk:** The master stack specifies Laravel 12 or compatible stable Laravel; the existing project declares Laravel 13.17.

**Mitigation:** Obtain approval to retain Laravel 13 or align to Laravel 12-compatible framework and package set before implementation.

## R-026 — Database availability and recovery

**Status:** Open — Technical Approval.

**Risk:** RPO/RTO and backup requirements are not specified.

**Mitigation:** Define RDS, PITR, cross-region/backup strategy and restore testing in the deployment stage.

## R-027 — Goods versus service applicability

**Status:** Open — Business Approval.

**Risk:** Goods-only checks may execute on service invoices or relevant conditions may be omitted.

**Mitigation:** Do not publish applicability until the complete invoice product matrix is supplied. Engine must support invoice type and product applicability.

## R-028 — Vahan vehicle validity semantics

**Status:** Open — Technical and Business Approval.

**Risk:** Vehicle active, registration-valid and transport-valid statuses may differ.

**Mitigation:** Adapter contract should preserve raw status and source; rule configuration decides the approved interpretation.

## R-029 — External API documentation unavailable

**Status:** Open — Technical Dependency.

**Dependencies:** LMS, GSTN, Vahan, OCR, e-way bill, malware scanner and AWS account contracts.

**Mitigation:** Implement mock/test adapters and typed interfaces. No actual third-party API specification is assumed until documentation is supplied.
