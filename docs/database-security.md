# Invoice Verification Suite — Database Security

## 1. Security Principles

- Database access is through application-specific roles and least privilege.
- The application is not a database superuser.
- Tenant IDs are mandatory on tenant-owned tables and are enforced by application scope and tests.
- Plaintext credentials and OTP values are prohibited.
- Sensitive fields use KMS-backed application encryption or irreversibly hashed tokens.
- Audit records are append-only and cannot be modified through normal application roles.
- Financial and verification evidence is immutable after completion.
- Cross-tenant access is limited to explicit platform-admin operations.

## 2. Database Accounts

Recommended roles:

- `app_migration`: migration and schema role, used only by deployments.
- `app_runtime`: tenant application CRUD limited to allowed tables.
- `app_readonly`: reporting/analytics with explicit tenant context.
- `queue_runtime`: queue processing and no direct administrative tables.
- `audit_writer`: append-only audit writes and no audit updates/deletes.
- `backup_operator`: snapshot/PITR operations only.
- `platform_support`: read-only, just-in-time and explicitly audited.

Runtime accounts must not have `DROP`, `ALTER`, `GRANT`, `SUPER`, `FILE` or cross-database administrative access.

## 3. Network Security

- Use private subnets and security groups.
- Restrict database ingress to application and worker subnets.
- Require TLS for all application/database connections.
- Avoid public database endpoints.
- Rotate database passwords through Secrets Manager or the managed database credential service.
- Use IAM/database authentication where supported and operationally justified.

## 4. Field Encryption

Encrypt these classes:

- GSTIN/PAN and identity numbers where not needed by direct plaintext queries.
- Invoice number and ledger number where sensitive in some jurisdictions.
- Customer names and address details.
- OTP hashes only; OTPs are never encrypted plaintext—they are hashed and invalidated.
- Password reset tokens—store hashes only.
- API/webhook secret references—not secret values.
- S3 filenames and email addresses when policy requires encryption.
- Raw OCR/vendor payloads containing sensitive identity or financial data.
- Manual correction comments and override reason text if policy requires confidentiality.

Use HMAC/hash columns for searchable values. Use KMS-backed envelope encryption for reversible ciphertext. Key identifiers are stored in metadata, never plaintext keys.

## 5. Tenant Isolation

Database design does not permit a tenant_id in payload to select another tenant's data. Application controls include:

- Tenant global scope/local scope for tenant-owned models.
- Explicit tenant foreign keys.
- Tenant-bound request and job context.
- Tenant-aware S3 prefixes and Redis cache keys.
- Policy/Gate enforcement at every write.
- Query tenant consistency before cross-table writes.
- Platform admin explicit tenant context and audited operation records.

No global scope may silently override the tenant context for ordinary users. Platform support has explicit bypass permissions and is not a shared NBFC role.

## 6. SQL Injection Prevention

- Use Eloquent/query parameter binding exclusively for application queries.
- Avoid dynamic table/column names from untrusted input.
- Raw SQL is allowlisted and parameterized.
- JSON extraction queries use bound parameters.
- Database views for reporting use tenant-filtered definitions where possible.

## 7. Ledger Transaction Security

For a reservation transaction:

1. Resolve tenant and relationship context.
2. Begin transaction.
3. Lock seller/buyer relationship row.
4. Lock the exact ledger row and available-balance aggregate.
5. Verify ledger snapshot and unique request association.
6. Insert or update reservation atomically.
7. Commit or rollback.

The database is authoritative; Redis locks are coordination only. Rejected/withdrawn requests release reservations in an audited transaction.

The following invariants must be enforced:

- unique `(tenant_id, ledger_id, verification_request_id)`;
- unique `(tenant_id, relationship_id, verification_request_id)`;
- no reservation for a mismatched tenant;
- no reservation outside the exact ledger snapshot selected for the request;
- no release of a reservation already consumed by a final run.

## 8. Published Rule and Evidence Integrity

Published `rule_set_versions` are not mutable by normal application accounts. Migration-only or explicit governance transactions may set supersession/published metadata.

Verification runs and parameter results are append-only after completion. Normal runtime accounts must not update/delete completed evidence. Checker and manual-verification tables retain immutable actions and signatures/reasons.

## 9. Audit Integrity

The audit writer account should not have update/delete privileges. Audit tables include actor, tenant, entity, correlation ID, UTC timestamp and value hash/snapshot. Sensitive values are never logged wholesale.

Database triggers or append-only restrictions may be used for critical audit tables. Trigger implementation must not leak sensitive values or impact availability excessively.

## 10. Secrets and Credentials

- Database stores secret ARNs/IDs and fingerprints only.
- Credentials come from AWS Secrets Manager at runtime.
- No `.env` credentials are copied into database seeders.
- API credential metadata is tenant-scoped and revocable.
- Webhook secrets are separate and rotatable.
- Production secret access uses IAM least privilege and CloudTrail auditing.

## 11. Webhook Security

- Store a secret ARN, not plaintext signing secret.
- Generate unique event IDs and payload hashes.
- Store signed delivery attempts and response status.
- Reject replayed processing events with idempotency and event uniqueness.
- LMS-facing retries are not allowed to repeat a final business action.

## 12. Malware and Document Security

- Documents are private and tenant-prefixed in S3.
- Database stores object key, checksum and malware status—not permanent public URL.
- Signed URLs are short-lived and access is logged.
- OCR processing occurs only after malware and document validation success.
- Original and processed copies have separate versions and object paths.

## 13. Backup and Recovery Security

- Encrypt RDS snapshots and backups.
- Separate backup operator permissions.
- Restrict backup export by network and IAM policy.
- Store PITR and restore logs.
- Restore into isolated staging for validation before production recovery.
- Record backup test and restore verification.
- Rotate encryption keys without invalidating historical encrypted evidence without KMS re-encryption planning.

## 14. Insider Access Controls

- Platform support access requires explicit tenant context and approval.
- Sensitive operations require dual control where applicable.
- Database support access is JIT and time-bound.
- Direct SQL access to production is not the normal maker/checker workflow.
- Privileged access is logged and periodically reviewed.

## 15. Threat Mitigations

| Threat | Mitigation |
|---|---|
| Cross-tenant SQL query | tenant global scope, explicit FK context and isolation tests |
| API replay | idempotency key, payload hash and nonce/timestamp controls |
| Credential leakage | Secrets Manager, KMS and no plaintext database secret columns |
| Document tampering | checksum, S3 KMS, versioning and access logs |
| Malicious PDF | scan before OCR, size/type/PDF validation |
| Webhook forgery | signing secret, unique event ID and constant-time verification |
| Privilege escalation | separate role hierarchy, policy/gate checks and JIT admin access |
| Unauthorized override | hard-stop flag, checker identity and unique approval records |
| Ledger race | transaction locks, exact ledger FK and unique reservation constraints |
| Database compromise | least privilege, TLS, encryption and private network |
| Insider modification | append-only evidence, audit writer restrictions and platform access controls |

## 16. Database Concurrency Controls

- Use MySQL `SELECT ... FOR UPDATE` on relationship/ledger state.
- Use `SERIALIZABLE` or repeatable-read transaction isolation only where required and measured.
- Use conditional updates for available balance.
- Avoid external Redis locks as the sole correctness mechanism.
- Handle deadlock and lock timeout in application services with bounded retries.
- Receive-order ledger processing is enforced per relationship in queue orchestration and transaction locking.

## 17. Data Validation and Constraints

Use database constraints for:

- status enum/check values;
- positive sizes and counts;
- non-negative reservation/financial values;
- unique tenant-scoped request and idempotency keys;
- unique rule version numbers;
- unique webhook event IDs;
- required UTC timestamps;
- foreign-key integrity;
- conditional uniqueness for active assignment/status where MySQL partial indexes are unavailable through application and trigger/service enforcement.

MySQL/MySQL 8.0 check constraints are enabled at migration implementation if the deployment driver and version confirm support.

## 18. Schema Change Security

- Migration role differs from runtime role.
- Schema changes require review and deployment approval.
- Large indexes and backfills use staged migrations.
- Immutable tables are protected from normal update/delete operations.
- All production migrations are recorded in release logs and restore plans.
