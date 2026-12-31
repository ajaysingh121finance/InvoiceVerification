# Invoice Verification Suite — Database Indexing Strategy

## 1. General Principles

- Index tenant first for tenant-owned query paths unless a unique global key requires otherwise.
- Place equality predicates before range predicates in composite indexes.
- Place the most selective stable filter first only when tenant equality remains required.
- Avoid indexes that duplicate a foreign-key prefix or unique constraint.
- Verify every proposed composite index with production-like data and `EXPLAIN ANALYZE`/query plans.
- JSON columns are not primary search fields. Add generated/relational columns only for frequently filtered vendor values.
- Large append-only logs should be partitioned by UTC month/year only after measured volume warrants it.
- Use cursor/keyset pagination for operational queues and audit lists; never use unbounded offset pagination.

## 2. Tenant and Authentication

- `tenants`: unique `code`, unique `public_id`, `(status, created_at)`.
- `users`: unique `(tenant_id, email_hash)`, `(tenant_id, status)`, `(tenant_id, last_login_at)`, `(tenant_id, locked_until)`.
- `roles`: unique `(tenant_id, code)`.
- `role_permissions`: unique `(tenant_id, role_id, permission_id)`, `(tenant_id, permission_id)`.
- `user_roles`: `(tenant_id, user_id, revoked_at)`, `(tenant_id, role_id, revoked_at)`.
- `user_otps`: `(tenant_id, user_id, expires_at)`, `(tenant_id, email_hash, purpose, created_at)`.
- `user_sessions`: unique `(session_token_hash)`, `(tenant_id, user_id, expires_at)`.
- `password_reset_tokens`: unique `(tenant_id, token_hash)`, `(tenant_id, email_hash, expires_at)`.

## 3. Customers and Invoice Requests

- `customers`: unique `(tenant_id, public_id)`, `(tenant_id, party_type, name_hash)`, `(tenant_id, party_type, normalized_name, status)`.
- `customer_gstins`: unique `(tenant_id, gstin_hash)`, `(tenant_id, customer_id, status)`.
- `customer_buyer_relationships`: unique `(tenant_id, seller_customer_id, buyer_customer_id)`, unique `(tenant_id, relationship_key_hash)`, `(tenant_id, status, first_request_at)`.
- `verification_requests`: unique `(tenant_id, public_id)`, unique `(tenant_id, integration_id, lms_request_id)`, `(tenant_id, status, received_at)`, `(tenant_id, relationship_id, received_at)`, `(tenant_id, invoice_number_hash, received_at)`, `(tenant_id, seller_customer_id, buyer_customer_id, received_at)`, `(tenant_id, rule_set_version_id)`, `(tenant_id, ledger_id)`.
- `verification_request_documents`: unique `(tenant_id, verification_request_id, document_role)`, `(tenant_id, document_id)`.
- `verification_status_histories`: `(tenant_id, verification_request_id, transitioned_at)`.
- `verification_idempotency_keys`: unique `(tenant_id, integration_id, idempotency_key_hash)`, `(tenant_id, expires_at)`.
- `verification_webhook_deliveries`: unique `(tenant_id, event_id)`, `(tenant_id, status, next_attempt_at)`, `(tenant_id, verification_request_id, created_at)`.

## 4. Documents and OCR

- `documents`: unique `(tenant_id, public_id)`, unique `(tenant_id, s3_bucket, s3_key)`, `(tenant_id, document_type, status, created_at)`, `(tenant_id, sha256_checksum)`.
- `document_versions`: unique `(tenant_id, document_id, version_number, purpose)`, `(tenant_id, document_id, purpose, created_at)`.
- `document_ocr_jobs`: unique `(tenant_id, document_id, job_type)`, `(tenant_id, status, queued_at)`, `(tenant_id, ocr_provider_id, status)`.
- `ocr_extraction_results`: unique `(tenant_id, document_id, document_ocr_job_id)`, `(tenant_id, document_id, status, executed_at)`.
- `ocr_extracted_fields`: unique `(tenant_id, ocr_extraction_result_id, field_name)`, `(tenant_id, field_name, normalized_value)` only if normalized-value searching is measured.
- `ocr_api_logs`: `(tenant_id, ocr_provider_id, created_at)`, `(tenant_id, document_id, created_at)`, `(tenant_id, correlation_id)`.

## 5. Ledger

- `ledgers`: unique `(tenant_id, public_id)`, `(tenant_id, relationship_id, received_at)`, `(tenant_id, relationship_id, latest_for_relationship_at)`, `(tenant_id, seller_customer_id, buyer_customer_id, ledger_date)`, `(tenant_id, ocr_status, received_at)`.
- `ledger_rows`: unique `(tenant_id, ledger_id, row_number)`, `(tenant_id, ledger_id, entry_date)`, `(tenant_id, invoice_number_hash, entry_date)`.
- `ledger_balance_reservations`: unique `(tenant_id, ledger_id, verification_request_id)`, unique `(tenant_id, relationship_id, verification_request_id)`, `(tenant_id, ledger_id, status)`, `(tenant_id, relationship_id, status)`, `(tenant_id, status, reserved_at)`.
- `ledger_invoice_matches`: unique `(tenant_id, verification_request_id, ledger_id, ledger_row_id)`, `(tenant_id, ledger_id, invoice_number_hash)`.
- `ledger_processing_logs`: `(tenant_id, ledger_id, created_at)`.

## 6. GST and External Registry

- `gstin_registry_cache`: unique `(gstin_hash)`, `(expires_at, status)`, `(status, fetched_at)`.
- `gstin_lookup_logs`: `(tenant_id, gstin_hash, executed_at)`, `(tenant_id, verification_request_id)`, `(tenant_id, source, executed_at)`.
- `gstin_lookup_usage`: unique `(tenant_id, gstin_hash, billing_date)`, `(tenant_id, billing_date)`.
- `vehicle_registry_cache`: unique `(vehicle_number_hash)`, `(vehicle_number_hash, expires_at)`.
- `vahan_lookup_logs`: `(tenant_id, vehicle_number_hash, executed_at)`, `(tenant_id, verification_request_id)`.
- `ewaybill_api_logs`: `(tenant_id, eway_bill_number_hash, executed_at)`, `(tenant_id, verification_request_id)`.

## 7. Rules and Verification

- `rule_sets`: unique `(tenant_id, code)`, `(tenant_id, status)`.
- `rule_set_versions`: unique `(tenant_id, rule_set_id, version_number)`, unique `(tenant_id, rule_set_id, effective_at)`, `(tenant_id, status, effective_at)`.
- `rule_configurations`: unique `(tenant_id, rule_set_version_id, rule_parameter_id)`, `(tenant_id, rule_set_version_id, severity)`.
- `rule_applicabilities`: unique `(tenant_id, rule_set_version_id, rule_configuration_id, applicable_product, invoice_type, document_role)`.
- `verification_runs`: unique `(tenant_id, verification_request_id, attempt_number)`, `(tenant_id, status, started_at)`, `(tenant_id, rule_set_version_id, started_at)`, `(tenant_id, ledger_id)`.
- `verification_parameter_results`: unique `(tenant_id, verification_run_id, rule_parameter_id)`, `(tenant_id, verification_run_id, result_status)`, `(tenant_id, reason_code)`.
- `verification_source_values`: `(tenant_id, verification_parameter_result_id)`.
- `verification_decision_logs`: unique `(tenant_id, verification_run_id)`, `(tenant_id, decision, logged_at)`.

## 8. Manual, API and Audit

- `manual_verification_cases`: unique `(tenant_id, verification_request_id)`, `(tenant_id, status, priority, opened_at)`, `(tenant_id, first_pair_requires_checker)`.
- `manual_verification_assignments`: `(tenant_id, verifier_user_id, status)`, `(tenant_id, case_id, assigned_at)`.
- `manual_verification_actions`: `(tenant_id, case_id, acted_at)`, `(tenant_id, actor_user_id, acted_at)`.
- `checker_approvals`: unique `(tenant_id, case_id, action_id)`, `(tenant_id, checker_user_id, decided_at)`.
- `api_health_checks`: `(tenant_id, api_integration_id, checked_at)`.
- `api_consumption_logs`: `(tenant_id, api_integration_id, billing_date)`, `(tenant_id, source, billing_date)`.
- `api_failure_logs`: `(tenant_id, api_integration_id, occurred_at)`, `(tenant_id, failure_code, occurred_at)`.
- `webhook_delivery_logs`: unique `(tenant_id, verification_webhook_delivery_id, attempt_number)`.
- `audit_logs`: `(tenant_id, occurred_at)`, `(tenant_id, entity_type, entity_id, occurred_at)`, `(tenant_id, actor_user_id, occurred_at)`.
- `document_access_logs`: `(tenant_id, document_id, occurred_at)`, `(tenant_id, actor_id, occurred_at)`.
- `authentication_logs`: `(tenant_id, occurred_at)`, `(tenant_id, actor_identity_hash, occurred_at)`.

## 9. Composite Index Column Order

Use these guiding patterns:

1. `tenant_id`
2. Primary entity/filter
3. Status/source/type
4. UTC range column
5. Additional sort/covering columns

Examples:

- Queue: `(tenant_id, status, received_at, id)`
- Relationship history: `(tenant_id, relationship_id, received_at, id)`
- API usage: `(tenant_id, api_integration_id, billing_date)`
- Audit: `(tenant_id, entity_type, entity_id, occurred_at)`

## 10. Query Patterns

### Request dashboard

Filter `verification_requests` by tenant, status and received timestamp. Join tenant-scoped document/request and verification aggregate counts rather than loading all histories.

### Manual queue

Filter cases by tenant, status and priority, then join an assignment index. Avoid joining large OCR payloads unless the case detail endpoint requests evidence.

### Ledger selection

Filter by tenant, relationship and latest-ledger marker. Lock only the relationship/ledger row inside the serializing transaction.

### GST lookup

Use GSTIN HMAC as cache key. Live/cache source is selected from result metadata, never inferred by response field name.

### Historical reproduction

Fetch the run, immutable rule snapshot, parameter results and source values by `verification_request_id` and `attempt_number`; never query live registry tables unless initiating a new explicit run.

## 11. Pagination

- Dashboard and invoice lists: cursor by `(tenant_id, received_at, id)` or `(tenant_id, id)`.
- Audit lists: cursor by `(tenant_id, occurred_at, id)`.
- OCR/registry logs: cursor by `(tenant_id, created_at, id)`.
- Manual queues: cursor by `(tenant_id, priority, opened_at, id)`.
- Historical exports: server-side keyset pagination and bounded batch size.

Do not expose internal offset values to APIs for large datasets.

## 12. Partitioning

Partition only after volume and purge requirements justify it. Candidate tables:

- `api_health_checks` — monthly range partition by `checked_at`.
- `api_consumption_logs` — monthly range partition by `billing_date`.
- `api_failure_logs` — monthly range partition by `occurred_at`.
- `gstin_lookup_logs` — monthly range partition by `executed_at`.
- `vahan_lookup_logs` — monthly partition.
- `audit_logs` — monthly or annual range partition if high throughput.
- `user_activity_logs` — monthly range partition.
- `document_processing_logs` — monthly range partition.
- `webhook_delivery_logs` — monthly partition only after volume analysis.

Partitioned tables must retain tenant and foreign-key/index constraints and must keep primary-key partition requirements aligned.

## 13. Archival

- Export aging audit and API usage data to encrypted object storage before deletion.
- Archive ledger and verification evidence together to preserve a historical package.
- Maintain an archive manifest and checksum.
- Never purge rows referenced by active reservations or open verification runs.
- Use bounded jobs and keyset/partition drop rather than one large delete transaction.

## 14. Monitoring

Track:

- InnoDB row locks and deadlocks.
- Long transactions on ledger verification.
- Slow query log top P95/P99.
- Index cardinality and unused indexes.
- Table and partition growth.
- Buffer pool, IOPS and connection saturation.
- Replication lag.
- Failed/rollback reservation transactions.

Index changes are deployed and measured in staging before production.
