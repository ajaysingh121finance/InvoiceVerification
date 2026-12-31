# Invoice Verification Suite — Data Retention Policy

## 1. Retention Principles

Retention periods are policy defaults and require legal/compliance approval. A legal hold overrides normal secure deletion. No critical verification evidence is deleted while a reservation or appeal is active.

## 2. Proposed Retention Classes

| Class | Period | Examples |
|---|---:|---|
| Security transient | 24 hours to 30 days | OTPs, reset tokens, expired idempotency keys |
| Session and authentication | 1 year | Sessions, authentication logs, login anomalies |
| Operational | 30-90 days | Queue payloads, health checks, temporary processing logs |
| Integration usage | 1-3 years | API consumption, API failure logs, provider usage |
| Notification | 1-3 years | Notifications and SES delivery logs |
| Verification evidence | 7 years or legal requirement | Invoices, ledgers, OCR, runs, decisions, manual actions |
| Audit/compliance | 7 years or longer | Audit, document access, security events, checker decisions |
| Configuration/governance | Lifetime of tenant plus 7 years | Rule versions, approvals, settings |
| Tenant records | Active lifetime plus 7 years | Customers, tenant profile, subscription/billing history |

## 3. Table Retention Requirements

### Transient deletion

- `user_otps`: delete consumed/expired records promptly after 24-72 hours.
- `password_reset_tokens`: delete after expiry/consumption.
- `user_sessions`: delete/revoke expired sessions on a daily schedule.
- `verification_idempotency_keys`: retain through the approved duplicate window, then purge.
- `api_health_checks`: aggregate and purge after 90 days unless an incident is retained.

### Operational retention

- `document_processing_logs`: 90-365 days, archive security incidents separately.
- `ledger_processing_logs`: retain with ledger lifecycle evidence.
- `ocr_api_logs`: retain for usage reconciliation and security; 3 years recommended.
- `ocr_extraction_results`: retain with the verification request ledger lifecycle.
- `api_failure_logs`: 1-3 years.
- `notification_delivery_logs`: 1-3 years.

### Financial and verification retention

- `verification_requests`: 7 years or approved jurisdictional period.
- `verification_request_payloads`: 7 years or approved period.
- `verification_status_histories`: 7 years or longer.
- `verification_runs`: 7 years or longer.
- `verification_parameter_results`: 7 years or longer.
- `verification_source_values`: 7 years or longer.
- `verification_decision_logs`: 7 years or longer.
- `ledgers`, `ledger_rows`, `ledger_invoice_matches` and reservations: 7 years or longer.

### Manual verification and audit

- `manual_verification_cases/actions/corrections/overrides/comments/approvals`: 7 years or longer.
- `audit_logs`, `authentication_logs`, `document_access_logs`, `security_event_logs`: 7 years or longer where regulated.
- `user_activity_logs`: 1-7 years according to compliance policy.

### GST/cache

- `gstin_registry_cache`: cache rows follow cache expiry and refresh policy, not long-term verification storage. Immutable lookup evidence remains in logs/runs.
- `gstin_lookup_logs`: 3-7 years if used for billing/compliance.
- `gstin_lookup_usage`: retained for billing settlement and tax policy period.
- `vehicle_registry_cache`: follows cache expiry; lookup evidence remains in logs/runs.

## 4. S3 and Document Retention

- Originals and processed copies follow verification evidence retention.
- Object lifecycle transitions: private active storage -> encrypted archive storage -> secure deletion.
- A checksum manifest is retained after object deletion.
- Signed URLs are not persisted after expiration.
- Watermarked copies are deleted only after their legal/compliance hold expires.

## 5. Secure Deletion

- Tenant disablement does not immediately delete all records.
- Secure deletion requires approval, a tenant/record scope and a deletion manifest.
- Delete database ciphertext and key material according to key policy.
- Delete S3 objects and versions, including lifecycle-managed and archived copies.
- Purge Redis/cache references and queue payload copies.
- Remove search indices/exports and signed delivery artifacts.
- Preserve a minimal deletion audit entry containing tenant, scope, actor, time and deletion verification—not the deleted sensitive content.

## 6. Archival Workflow

1. Partition or select records by tenant and UTC date range.
2. Validate complete verification packages before export.
3. Encrypt and transfer to archive storage.
4. Generate a manifest and SHA-256 checksum.
5. Verify archive restoration on a sampling basis.
6. Apply partition drop or bounded deletion only after verification.
7. Record archival status and deletion audit.

## 7. Legal Hold

- A hold must identify tenant, case/request, customer, date range or record class.
- Hold status is checked before purge jobs.
- Holds cannot be automatically removed by expiry; require authorized release.
- Holds also block S3 lifecycle deletion and Redis eviction of related evidence.

## 8. Backup Retention

- Daily encrypted backups: 35 days minimum suggested.
- Weekly backups: 12 weeks minimum suggested.
- Monthly backups: 12 months or business-required period.
- Archive/retention backups: according to compliance period.
- PITR is enabled for the production RDS.
- Restore tests occur quarterly or according to risk assessment.

## 9. Purge Jobs

Purge jobs must:

- be tenant-aware;
- process bounded chunks;
- use keyset pagination or partition drops;
- never delete records referenced by open cases or reservations;
- respect legal holds;
- emit metrics and audit a deletion summary;
- be resumable after interruption;
- run outside high transaction periods.
