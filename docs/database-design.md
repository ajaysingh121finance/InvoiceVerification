# Invoice Verification Suite — Database Design

## 1. Design Conventions

- Storage engine: InnoDB.
- Character set: `utf8mb4` and collation `utf8mb4_0900_ai_ci` where supported.
- Primary keys: `BIGINT UNSIGNED` surrogate keys named `id`; immutable public references use UUIDs stored as `CHAR(36)`.
- Timestamps: `TIMESTAMP(6)` or `DATETIME(6)` stored in UTC. Laravel timestamps use UTC.
- Money: `DECIMAL(19,4)` or `DECIMAL(19,6)` for quantities. The active precision is `DECIMAL(19,4)` for invoice/ledger currency and `DECIMAL(19,6)` for percentages or weights.
- Counts and flags: `INT UNSIGNED` and `BOOLEAN`/`TINYINT(1)`.
- Status and enum-like fields: constrained `VARCHAR(64)` plus application enum validation. Database check constraints are used where MySQL 8.0 deployment permits.
- External payloads: `JSON` only for variable vendor payloads, snapshots and metadata. Critical relational fields are columns.
- Secrets: never stored. Store secret ARN, key ID, credential metadata and fingerprint only.
- Sensitive fields: encrypted with application/KMS envelope encryption using `*_encrypted`/blob or ciphertext columns.
- Tenant isolation: tenant-owned tables contain `tenant_id` and tenant FK; cross-tenant joins are prohibited in normal application scopes.
- Immutable evidence: append-only snapshots, histories and result tables use no update endpoints.
- UTC convention: application always converts to UTC; no timezone-bearing local values are persisted.

### Shared tenancy convention

Unless explicitly described as global/platform-owned, every table is tenant-owned or belongs to a tenant-owned aggregate. Platform-only tables have no tenant ID unless they hold tenant-scoped configuration.

### Standard audit columns

Tenant-owned tables use:

| Column | Type | Null | Default | Purpose |
|---|---|---:|---|---|
| `tenant_id` | BIGINT UNSIGNED | No | — | Tenant ownership |
| `created_at` | TIMESTAMP(6) | No | UTC current timestamp | Creation time |
| `updated_at` | TIMESTAMP(6) | No | UTC current timestamp | Last update time |

Immutable evidence tables normally omit `updated_at`.

## 2. Migration Dependency Order

1. tenants/platform structures and roles
2. users/authentication
3. customers and relationships
4. integrations and credential metadata
5. invoices and idempotency
6. documents and OCR providers
7. ledgers
8. GST/Vahan/e-way-cache structures
9. rule library/configuration and approvals
10. verification runs/results
11. manual verification
12. webhook/notifications/audit/retention

## 3. Platform and Tenant Management

### 3.1 `tenants`

Global platform entity; no tenant ownership.

| Column | Type | Nullable | Default | Constraints |
|---|---|---:|---|---|
| `id` | BIGINT UNSIGNED | No | — | PK |
| `public_id` | CHAR(36) | No | — | UNIQUE |
| `code` | VARCHAR(64) | No | — | UNIQUE |
| `name` | VARCHAR(255) | No | — | — |
| `status` | VARCHAR(32) | No | `PENDING` | ENUM validation |
| `onboarded_at` | TIMESTAMP(6) | Yes | NULL | — |
| `created_at` | TIMESTAMP(6) | No | UTC timestamp | — |
| `updated_at` | TIMESTAMP(6) | No | UTC timestamp | — |

Indexes: `(status, created_at)`, unique `(code)`, unique `(public_id)`.
Retention: active lifetime plus approved statutory archive period. Tenant deletion is prohibited while active records exist; use disablement and secure deletion workflow.
Encryption: names/profiles as required by field policy. No secrets.

### 3.2 `tenant_profiles`

| Column | Type | Nullable | Default | Constraints |
|---|---|---:|---|---|
| `id` | BIGINT UNSIGNED | No | — | PK |
| `tenant_id` | BIGINT UNSIGNED | No | — | FK `tenants.id`, UNIQUE |
| `legal_name` | VARCHAR(255) | No | — | — |
| `registration_number_encrypted` | VARBINARY | Yes | NULL | KMS field encryption |
| `gstin_encrypted` | VARBINARY | Yes | NULL | KMS field encryption |
| `address_json` | JSON | Yes | NULL | Normalized address fields preferred |
| `created_at/updated_at` | UTC timestamps | No | — | — |

Indexes: unique `(tenant_id)`, optional HMAC/tokenized lookup if searches are required.
Retention: tenant lifetime plus approved archive.

### 3.3 `tenant_subscriptions`

Columns: `id`, `tenant_id`, `plan_code`, `status`, `billing_model`, `monthly_request_limit`, `starts_at`, `ends_at`, `metadata`, timestamps. Unique `(tenant_id, plan_code, starts_at)`. Index `(tenant_id, status, starts_at, ends_at)`. Retain contract lifetime and billing period. No card or sensitive financial credentials.

### 3.4 `tenant_settings`

Columns: `id`, `tenant_id`, `setting_key`, `setting_value_json`, `value_type`, `encrypted_value` nullable, `updated_by`, timestamps. Unique `(tenant_id, setting_key)`. Index `(tenant_id, setting_key)`. Retain while tenant exists and audit replacements. Ciphertext for sensitive setting values.

### 3.5 `tenant_integrations`

Columns: `id`, `tenant_id`, `integration_type`, `provider_code`, `name`, `status`, `environment`, `priority`, `configuration_json`, `secret_reference`, timestamps. Unique `(tenant_id, integration_type, provider_code, environment)`. Index `(tenant_id, integration_type, status)`. Secret reference only; configuration is non-secret. Retain active plus integration history.

### 3.6 `tenant_api_credentials`

Columns: `id`, `tenant_id`, `integration_id`, `credential_type`, `name`, `public_key_fingerprint`, `secret_arn`, `secret_version`, `issued_at`, `expires_at`, `rotated_at`, `revoked_at`, `status`, timestamps. Unique `(tenant_id, public_key_fingerprint)` where applicable. Index `(tenant_id, status, expires_at)`. No plaintext access key or token. Retain audit trail after revocation for approved period.

### 3.7 `platform_users`

Columns: `id`, `public_id`, `email_hash`, `email_encrypted`, `password_hash`, `status`, `last_login_at`, timestamps. Unique `(email_hash)`. Index `(status)`. Password hash only; email encrypted/tokenized. Retain active and approved security retention period.

### 3.8 `platform_roles`

Columns: `id`, `code`, `name`, `description`, `is_platform_role`, timestamps. Unique `(code)`. Retain immutable/soft-deactivated records.

### 3.9 `platform_permissions`

Columns: `id`, `code`, `name`, `description`, timestamps. Unique `(code)`. Retain as configuration; deactivation is preferred over deletion.

### 3.10 Platform role/permission junction

The requested names do not explicitly separate platform role permissions, so use `platform_role_permissions`:

Columns: `id`, `platform_role_id`, `platform_permission_id`, timestamps. Unique `(platform_role_id, platform_permission_id)`, indexes both foreign keys. Retain governance history.

Platform user-role junction: `platform_user_roles`, columns `id`, `platform_user_id`, `platform_role_id`, `assigned_by`, `assigned_at`, `revoked_at`. Unique active assignment enforced by application and partial unique index where supported. Add `(platform_user_id, revoked_at)`. Audit retained.

## 4. Authentication and User Management

### 4.1 `users`

Tenant-owned. Columns: `id`, `tenant_id`, `public_id`, `email_hash`, `email_encrypted`, `password_hash`, `name_encrypted`, `status`, `email_verified_at`, `last_login_at`, `failed_login_count`, `locked_until`, timestamps. Unique `(tenant_id, email_hash)`. Index `(tenant_id, status)`, `(tenant_id, last_login_at)`. Password hash only. Encrypt email/name if not queryable. Retain as tenant record plus approval period.

### 4.2 `roles`

Tenant-owned. `ADMIN`, `SETUP_ADMIN`, `VIEWER`, `VERIFIER`, `CHECKER` are seed records. Columns: `id`, `tenant_id`, `code`, `name`, `description`, `is_system_role`, timestamps. Unique `(tenant_id, code)`. Retain tenant lifetime.

### 4.3 `permissions`

Columns: `id`, `tenant_id` nullable for platform-owned permissions, `code`, `name`, `description`, timestamps. Unique `(tenant_id, code)` cannot express global uniquely; use `scope_key` and unique `(scope_key, code)`. Retain configuration.

### 4.4 `role_permissions`

Columns `id`, `tenant_id`, `role_id`, `permission_id`, timestamps. Unique `(tenant_id, role_id, permission_id)`. Index `(tenant_id, permission_id)`. Tenant checks on all FKs.

### 4.5 `user_roles`

Columns `id`, `tenant_id`, `user_id`, `role_id`, `assigned_by`, `assigned_at`, `revoked_at`, timestamps. Unique active combination by `(tenant_id, user_id, role_id, assigned_at)` or application-enforced partial index. Index `(tenant_id, user_id, revoked_at)`. Retain assignment history.

### 4.6 `user_otps`

Columns `id`, `tenant_id` nullable for platform, `user_id`/email hash, `otp_hash`, `purpose`, `expires_at`, `attempt_count`, `max_attempt_count`, `consumed_at`, `sent_at`, `delivery_reference`, timestamps. Index `(tenant_id, user_id, expires_at)`, `(tenant_id, email_hash, purpose, created_at)`. Never store OTP plaintext. Retain a short security period and purge consumed/expired rows.

### 4.7 `user_sessions`

Columns `id`, `tenant_id`, `user_id`, `session_token_hash`, `ip_hash`, `user_agent_hash`, `last_activity_at`, `expires_at`, `revoked_at`, timestamps. Unique `(session_token_hash)`. Index `(tenant_id, user_id, expires_at)`. Hash session tokens/IP where not needed. Retain login security period.

### 4.8 `password_reset_tokens`

Columns `id`, `tenant_id`, `email_hash`, `token_hash`, `expires_at`, `consumed_at`, `created_at`. Unique `(tenant_id, email_hash)` or `(tenant_id, token_hash)`. Hash/reset token only. Purge quickly after expiry.

## 5. Customers

### 5.1 `customers`

Columns: `id`, `tenant_id`, `public_id`, `party_type` (`SELLER`/`BUYER`), `display_name`, `normalized_name`, `name_hash`, `pan_encrypted`, `status`, `source`, `metadata_json`, timestamps. Unique `(tenant_id, public_id)`, optional `(tenant_id, party_type, name_hash)` as business-key HMAC. Index `(tenant_id, party_type, normalized_name)`, `(tenant_id, status)`. Sensitive PAN in ciphertext. Retain tenant lifetime.

### 5.2 `customer_gstins`

Columns: `id`, `tenant_id`, `customer_id`, `gstin_hash`, `gstin_encrypted`, `status`, `verified_at`, `source`, timestamps. Unique `(tenant_id, gstin_hash)`, index `(tenant_id, customer_id)`. Encrypt GSTIN if no plaintext need. Retain tenant lifetime.

### 5.3 `customer_buyer_relationships`

Columns: `id`, `tenant_id`, `seller_customer_id`, `buyer_customer_id`, `relationship_key_hash`, `status`, `first_request_at`, `checker_required_until`, timestamps. Unique `(tenant_id, seller_customer_id, buyer_customer_id)`, and `(tenant_id, relationship_key_hash)`. Index `(tenant_id, status, first_request_at)`. Retain tenant lifetime.

### 5.4 `customer_activity_logs`

Columns: `id`, `tenant_id`, `customer_id`, `user_id`, `action`, `old_values_json`, `new_values_json`, `correlation_id`, `ip_hash`, timestamp. Index `(tenant_id, customer_id, created_at)`. No sensitive payload in plaintext. Retain 7 years or approved compliance period.

## 6. Invoice Requests

### 6.1 `verification_requests`

Columns:

- `id`, `tenant_id`, `public_id`, `integration_id`, `lms_request_id`, `seller_customer_id`, `buyer_customer_id`, `relationship_id`, `invoice_number_encrypted` or HMAC lookup, `invoice_number_hash`, `invoice_date`, `invoice_amount DECIMAL(19,4)`, `currency`, `invoice_type`, `product_type`, `status`, `rule_set_version_id`, `ledger_id` nullable exact ledger snapshot, `selected_ledger_at`, `correlation_id`, `received_at`, `acknowledged_at`, `processed_at`, `finalized_at`, `withdrawn_at`, `failure_code`, `failure_message`, timestamps.

Unique: `(tenant_id, integration_id, lms_request_id)`, `(tenant_id, public_id)`. Index `(tenant_id, status, received_at)`, `(tenant_id, seller_customer_id, buyer_customer_id, received_at)`, `(tenant_id, invoice_number_hash)`, `(tenant_id, relationship_id, received_at)`, `(tenant_id, rule_set_version_id)`. Encrypt invoice number if sensitive. Retain regulatory period; immutable status/result history.

### 6.2 `verification_request_documents`

Columns: `id`, `tenant_id`, `verification_request_id`, `document_id`, `document_role` (`INVOICE`, `LEDGER`, `EWAY_BILL`), `is_mandatory`, `source_url_reference`, `received_at`, timestamps. Unique `(tenant_id, verification_request_id, document_role)` for primary document role. Index `(tenant_id, document_id)`. Retain request lifetime and archive.

### 6.3 `verification_request_payloads`

Columns: `id`, `tenant_id`, `verification_request_id`, `payload_version`, `canonical_payload_hash`, `payload_json`, `payload_encrypted`, `received_at`, `source_ip_hash`, `integration_id`, timestamp. Unique `(verification_request_id, payload_version)`. Payload JSON may contain data and must be encrypted or redacted. Retain regulatory period.

### 6.4 `verification_status_histories`

Columns: `id`, `tenant_id`, `verification_request_id`, `from_status`, `to_status`, `transition_reason`, `acted_by_user_id`, `acted_by_service`, `correlation_id`, `metadata_json`, `transitioned_at`. Unique `(tenant_id, verification_request_id, transitioned_at)` plus event UUID. Index `(tenant_id, verification_request_id, transitioned_at)`. Append-only. Retain regulatory period.

### 6.5 `verification_webhook_deliveries`

Columns: `id`, `tenant_id`, `verification_request_id`, `webhook_configuration_id`, `event_id`, `payload_hash`, `payload_json`, `signature_version`, `status`, `attempt_count`, `next_attempt_at`, `delivered_at`, `last_error_code`, `last_error_message`, timestamps. Unique `(tenant_id, event_id)`, `(tenant_id, verification_request_id, event_id)`. Index `(tenant_id, status, next_attempt_at)`. Payload may contain sensitive fields; encrypt/redact. Retain 7 years or policy.

### 6.6 `verification_idempotency_keys`

Columns: `id`, `tenant_id`, `integration_id`, `idempotency_key_hash`, `canonical_payload_hash`, `verification_request_id`, `response_status`, `response_body_hash`, `received_at`, `expires_at`, timestamps. Unique `(tenant_id, integration_id, idempotency_key_hash)`. Index `(tenant_id, expires_at)`. Purge only after approved retention period.

## 7. Document Management

### 7.1 `documents`

Columns: `id`, `tenant_id`, `public_id`, `document_type`, `original_filename_encrypted`, `s3_bucket`, `s3_key`, `mime_type`, `size_bytes`, `sha256_checksum`, `malware_status`, `malware_scanned_at`, `malware_engine`, `status`, `version_count`, `created_by`, timestamps. Unique `(tenant_id, public_id)`, `(tenant_id, s3_bucket, s3_key)`, `(tenant_id, sha256_checksum, document_type)` not universally unique. Index `(tenant_id, document_type, status)`, `(tenant_id, created_at)`. Private S3 key only. Encrypt filename. Retain legal period.

### 7.2 `document_versions`

Columns: `id`, `tenant_id`, `document_id`, `version_number`, `purpose` (`ORIGINAL`, `PROCESSED`, `WATERMARKED`), `s3_bucket`, `s3_key`, `sha256_checksum`, `mime_type`, `size_bytes`, `kms_key_arn`, `created_by`, `created_at`. Unique `(tenant_id, document_id, version_number, purpose)`. Index `(tenant_id, document_id, purpose)`. Retain document lifecycle.

### 7.3 `document_ocr_jobs`

Columns: `id`, `tenant_id`, `document_id`, `ocr_provider_id`, `job_type`, `external_job_id`, `status`, `attempt_count`, `queued_at`, `started_at`, `completed_at`, `failure_code`, `correlation_id`, timestamps. Unique `(tenant_id, document_id, job_type)` for once-only processing. Index `(tenant_id, status, queued_at)`. External job ID is sensitive if it contains credentials? Store plain as provider reference. Retain operational period plus audit.

### 7.4 `document_processing_logs`

Columns: `id`, `tenant_id`, `document_id`, `document_version_id`, `step`, `status`, `details_json`, `correlation_id`, `started_at`, `completed_at`, `created_at`. Index `(tenant_id, document_id, created_at)`. Append-only. Retain compliance period.

## 8. OCR Management

### 8.1 `ocr_providers`

Columns: `id`, `code`, `name`, `status`, `supported_document_types_json`, `default_timeout_ms`, `default_max_attempts`, `secret_reference`, `configuration_json`, timestamps. Unique `(code)`. Secret references only. Retain configuration history.

### 8.2 `ocr_api_logs`

Columns: `id`, `tenant_id`, `document_id`, `ocr_provider_id`, `document_ocr_job_id`, `request_hash`, `response_status`, `latency_ms`, `attempt_number`, `provider_request_id`, `source_ip`, `cost_units`, `failure_code`, `correlation_id`, `created_at`. Unique `(tenant_id, provider_request_id, document_id)` optional. Index `(tenant_id, provider_id, created_at)`, `(tenant_id, document_id)`. Raw responses not stored here unless separate result. Retain usage period.

### 8.3 `ocr_extraction_results`

Columns: `id`, `tenant_id`, `document_id`, `document_ocr_job_id`, `ocr_provider_id`, `provider_result_id`, `status`, `confidence_score DECIMAL(5,4)`, `raw_response_json`, `normalized_payload_json`, `checksum`, `executed_at`, `created_at`. Unique `(tenant_id, document_id, document_ocr_job_id)`. Index `(tenant_id, document_id, status)`. Raw vendor response encrypted/redacted if sensitive. Retain as immutable evidence.

### 8.4 `ocr_extracted_fields`

Columns: `id`, `tenant_id`, `ocr_extraction_result_id`, `field_name`, `raw_value_encrypted`, `normalized_value`, `confidence DECIMAL(5,4)`, `page_number`, `bbox_json`, `source_type`, `created_at`. Unique `(tenant_id, ocr_extraction_result_id, field_name)`. Index `(tenant_id, field_name, normalized_value)`. Retain immutable extraction evidence. Encrypt raw values where sensitive.

### 8.5 `ocr_correction_histories`

Columns: `id`, `tenant_id`, `ocr_extraction_result_id`, `ocr_extracted_field_id`, `manual_verification_action_id`, `old_value_encrypted`, `new_value_encrypted`, `normalised_old_value`, `normalised_new_value`, `correction_reason`, `made_by_user_id`, `checked_by_user_id`, `approval_status`, `corrected_at`, timestamps. Index `(tenant_id, ocr_extraction_result_id)`, `(tenant_id, made_by_user_id, corrected_at)`. Append-only. Retain compliance period.

## 9. Ledger Management

### 9.1 `ledgers`

Columns: `id`, `tenant_id`, `public_id`, `seller_customer_id`, `buyer_customer_id`, `relationship_id`, `document_id`, `ledger_number_encrypted`, `ledger_number_hash`, `ledger_date`, `closing_balance DECIMAL(19,4)`, `available_balance DECIMAL(19,4)`, `last_entry_date`, `currency`, `ocr_status`, `receipt_sequence`, `received_at`, `latest_for_relationship_at`, `superseded_at`, `source_checksum`, `created_by`, timestamps. Unique `(tenant_id, public_id)`, `(tenant_id, seller_customer_id, buyer_customer_id, received_at, source_checksum)` optional. Index `(tenant_id, relationship_id, received_at)`, `(tenant_id, relationship_id, latest_for_relationship_at)`, `(tenant_id, seller_customer_id, buyer_customer_id, ledger_date)`. Encrypt number. Retain as ledger evidence lifetime.

### 9.2 `ledger_rows`

Columns: `id`, `tenant_id`, `ledger_id`, `row_number`, `entry_date`, `invoice_number_encrypted`, `invoice_number_hash`, `invoice_amount DECIMAL(19,4)`, `paid_amount DECIMAL(19,4)`, `outstanding_amount DECIMAL(19,4)`, `transaction_type`, `description_encrypted`, `ocr_field_confidence DECIMAL(5,4)`, `source_page`, `created_at`. Unique `(tenant_id, ledger_id, row_number)`. Index `(tenant_id, ledger_id, entry_date)`, `(tenant_id, invoice_number_hash)`. Append-only. Retain ledger lifecycle.

### 9.3 `ledger_ocr_results`

Columns: `id`, `tenant_id`, `ledger_id`, `document_id`, `ocr_extraction_result_id`, `status`, `closing_balance`, `last_entry_date`, `raw_payload_json`, `normalized_payload_json`, `executed_at`, `created_at`. Unique `(tenant_id, ledger_id)`, index `(tenant_id, status)`. Encryption/redaction on raw payload. Immutable.

### 9.4 `ledger_processing_logs`

Columns: `id`, `tenant_id`, `ledger_id`, `step`, `status`, `attempt_count`, `details_json`, `correlation_id`, `started_at`, `completed_at`, `created_at`. Index `(tenant_id, ledger_id, created_at)`. Append-only.

### 9.5 `ledger_balance_reservations`

Columns: `id`, `tenant_id`, `ledger_id`, `relationship_id`, `verification_request_id`, `reserved_amount DECIMAL(19,4)`, `currency`, `status` (`ACTIVE`, `RELEASED`, `CONSUMED`, `EXPIRED`), `reserved_at`, `released_at`, `release_reason`, `reservation_version`, timestamps. Unique `(tenant_id, ledger_id, verification_request_id)`, unique `(tenant_id, relationship_id, verification_request_id)`. Index `(tenant_id, ledger_id, status)`, `(tenant_id, relationship_id, status)`. Retain reservation audit. Concurrency: row lock and conditional balance update; no request may reserve from stale balance.

### 9.6 `ledger_invoice_matches`

Columns: `id`, `tenant_id`, `ledger_id`, `ledger_row_id`, `verification_request_id`, `invoice_number_hash`, `invoice_amount DECIMAL(19,4)`, `paid_amount DECIMAL(19,4)`, `match_status`, `matched_at`, `rule_set_version_id`, `match_evidence_json`, `created_at`. Unique `(tenant_id, verification_request_id, ledger_id, ledger_row_id)`. Index `(tenant_id, ledger_id, invoice_number_hash)`. Immutable evidence.

### Concurrency invariant

Processing requests sharing a relationship is serialized by `(tenant_id, relationship_id)` in MySQL. For each reservation, transaction steps lock the relationship and ledger row, verify the ledger snapshot, calculate/lock available balance, insert/update reservation atomically and commit. A unique constraint on `(tenant_id, ledger_id, verification_request_id)` prevents duplicate reservation; rejected/withdrawn statuses release rows through a transaction.

## 10. GST Adaptor

### 10.1 `gstin_registry_cache`

Columns: `id`, `gstin_hash` (tenant-independent cache key), `gstin_encrypted`, `normalized_name`, `status`, `registry_payload_json`, `registry_payload_encrypted`, `source` (`LIVE`, `CACHE`), `fetched_at`, `cached_at`, `expires_at`, `refresh_generation`, `last_live_failure_at`, timestamps. Unique `(gstin_hash)`. Index `(expires_at)`, `(status, expires_at)`. GSTIN is encrypted/query HMAC. Cache response is shared only after tenant provider authorization policy. Retain 7 days minimum or cache period plus audit.

### 10.2 `gstin_lookup_logs`

Columns: `id`, `tenant_id`, `gstin_hash`, `cache_id`, `source` (`LIVE`, `CACHE`), `status`, `live_api_status`, `failure_code`, `latency_ms`, `fetched_at`, `executed_at`, `correlation_id`, `verification_request_id`, timestamps. Index `(tenant_id, gstin_hash, executed_at)`, `(tenant_id, verification_request_id)`, `(source, executed_at)`. Retain usage/compliance period.

### 10.3 `gstin_lookup_usage`

Columns: `id`, `tenant_id`, `gstin_hash`, `billing_date`, `live_call_count`, `cache_hit_count`, `failure_count`, `cost_units DECIMAL(19,4)`, `created_at`, `updated_at`. Unique `(tenant_id, gstin_hash, billing_date)`. Index `(tenant_id, billing_date)`. Purge according to billing period.

## 11. Vahan and E-way Bill

### 11.1 `vehicle_registry_cache`

Columns: `id`, `vehicle_number_hash`, `vehicle_number_encrypted`, `normalized_number`, `status`, `registry_payload_json`, `fetched_at`, `expires_at`, timestamps. Unique `(vehicle_number_hash)`. Index `(vehicle_number_hash, expires_at)`. Retain cache period plus audit.

### 11.2 `vahan_lookup_logs`

Columns: `id`, `tenant_id`, `vehicle_number_hash`, `verification_request_id`, `source`, `status`, `failure_code`, `latency_ms`, `fetched_at`, `executed_at`, `correlation_id`, timestamps. Index `(tenant_id, vehicle_number_hash, executed_at)`, `(tenant_id, verification_request_id)`. Retain usage period.

### 11.3 `ewaybill_ocr_results`

Columns: `id`, `tenant_id`, `document_id`, `ocr_extraction_result_id`, `eway_bill_number_hash`, `eway_bill_number_encrypted`, `vehicle_number_hash`, `status`, `raw_payload_json`, `normalized_payload_json`, `executed_at`, `created_at`. Unique `(tenant_id, document_id)`. Retain as evidence.

### 11.4 `ewaybill_api_logs`

Columns: `id`, `tenant_id`, `verification_request_id`, `eway_bill_number_hash`, `provider`, `source`, `response_status`, `failure_code`, `latency_ms`, `fetched_at`, `executed_at`, `correlation_id`, timestamps. Index `(tenant_id, eway_bill_number_hash, executed_at)`, `(tenant_id, verification_request_id)`. Retain usage period.

## 12. Business Rules Engine

### 12.1 `rule_parameters`

Global or tenant-owned where custom metadata is required. Columns: `id`, `code`, `name`, `description`, `platform_owned`, `data_type`, `hard_stop_default`, `reason_code_group`, `status`, timestamps. Unique `(code)`. Retain governance lifetime.

### 12.2 `rule_check_types`

Columns: `id`, `code`, `name`, `description`, `implementation_key`, `status`, timestamps. Unique `(code)`. The implementation key must map to a platform test implementation, not vendor-specific logic. Retain immutably as configuration.

### 12.3 `rule_sets`

Tenant-owned. Columns: `id`, `tenant_id`, `code`, `name`, `scope_type`, `status`, timestamps. Unique `(tenant_id, code)`. Retain governance lifetime.

### 12.4 `rule_set_versions`

Tenant-owned. Columns: `id`, `tenant_id`, `rule_set_id`, `version_number`, `status` (`DRAFT`, `TESTED`, `APPROVAL_PENDING`, `PUBLISHED`, `SUPERSEDED`, `ROLLED_BACK`), `effective_at`, `proposed_by`, `approved_by`, `published_at`, `immutable_payload_hash`, `configuration_snapshot_json`, `created_at`. Unique `(tenant_id, rule_set_id, version_number)`, unique `(tenant_id, rule_set_id, effective_at)`. Index `(tenant_id, status, effective_at)`. PUBLISHED records cannot update. Retain forever.

### 12.5 `rule_configurations`

Tenant-owned. Columns: `id`, `tenant_id`, `rule_set_version_id`, `rule_parameter_id`, `rule_check_type_id`, `enabled`, `severity`, `threshold_json`, `tolerance DECIMAL(19,6)`, `applicable_product`, `applicable_invoice_type`, `applicable_document`, `fail_reason_code`, `unable_reason_code`, timestamps. Unique `(tenant_id, rule_set_version_id, rule_parameter_id)`. PUBLISHED version rows immutable. Retain with version.

### 12.6 `rule_applicabilities`

Columns: `id`, `tenant_id`, `rule_set_version_id`, `rule_configuration_id`, `applicable_product`, `invoice_type`, `document_role`, `priority`, `is_mandatory`, `condition_json`, timestamps. Unique `(tenant_id, rule_set_version_id, rule_configuration_id, applicable_product, invoice_type, document_role)`. Retain with version.

### 12.7 `rule_approval_requests`

Columns: `id`, `tenant_id`, `rule_set_version_id`, `proposed_by`, `approved_by`, `status`, `submitted_at`, `decided_at`, `comments`, `proposed_payload_hash`, `created_at`. Unique `(tenant_id, rule_set_version_id)`. Append immutable approval audit.

### 12.8 `rule_test_runs`

Columns: `id`, `tenant_id`, `rule_set_version_id`, `run_type`, `requested_by`, `base_request_count`, `status`, `started_at`, `completed_at`, `summary_json`, `created_at`. Unique `(tenant_id, rule_set_version_id, id)` not needed. Index `(tenant_id, rule_set_version_id, status)`. Retain governance lifetime.

### 12.9 `rule_test_results`

Columns: `id`, `tenant_id`, `rule_test_run_id`, `verification_request_id`, `old_decision`, `new_decision`, `old_status`, `new_status`, `delta_json`, `result_status`, `created_at`. Index `(tenant_id, rule_test_run_id)`, `(tenant_id, verification_request_id)`. Retain governance lifetime.

### 12.10 `reason_codes`

Columns: `id`, `code`, `category`, `human_readable_template`, `severity_default`, `blocks_stp`, `is_overrideable`, `status`, timestamps. Unique `(code)`. Retain permanently for result reproducibility.

## 13. Verification Results

### 13.1 `verification_runs`

Columns: `id`, `tenant_id`, `verification_request_id`, `attempt_number`, `rule_set_version_id`, `ledger_id`, `status`, `overall_result`, `started_at`, `completed_at`, `source_snapshot_hash`, `rule_snapshot_hash`, `correlation_id`, `triggered_by`, `created_at`. Unique `(tenant_id, verification_request_id, attempt_number)`. Index `(tenant_id, status, started_at)`. Immutable append-only evidence.

### 13.2 `verification_parameter_results`

Columns: `id`, `tenant_id`, `verification_run_id`, `rule_parameter_id`, `rule_configuration_id`, `applicable`, `severity`, `result_status` (`PASS`, `FAIL`, `NOT_APPLICABLE`, `UNABLE_TO_VERIFY`), `reason_code`, `human_reason`, `source_reference`, `executed_at`, `created_at`. Unique `(tenant_id, verification_run_id, rule_parameter_id)`. Index `(tenant_id, verification_run_id, result_status)`. Immutable.

### 13.3 `verification_source_values`

Columns: `id`, `tenant_id`, `verification_parameter_result_id`, `source_kind`, `source_value_encrypted`, `normalized_value`, `comparison_value`, `source_reference`, `executed_at`, `created_at`. Index `(tenant_id, verification_parameter_result_id)`. Retain evidence with run.

### 13.4 `verification_decision_logs`

Columns: `id`, `tenant_id`, `verification_run_id`, `decision`, `reason_codes_json`, `hard_stop_triggered`, `manual_review_required`, `information_only_failures_json`, `evidence_snapshot_hash`, `logged_at`, `created_at`. Unique `(tenant_id, verification_run_id)`. Immutable final disposition evidence.

## 14. Manual Verification

### 14.1 `manual_verification_cases`

Columns: `id`, `tenant_id`, `verification_request_id`, `verification_run_id`, `case_type`, `status`, `priority`, `opened_at`, `opened_reason`, `closed_at`, `first_pair_requires_checker`, timestamps. Unique `(tenant_id, verification_request_id)`. Index `(tenant_id, status, priority, opened_at)`. Retain compliance period.

### 14.2 `manual_verification_assignments`

Columns: `id`, `tenant_id`, `case_id`, `verifier_user_id`, `assigned_by`, `status`, `assigned_at`, `unassigned_at`, `completed_at`, timestamps. Unique `(tenant_id, case_id, verifier_user_id, assigned_at)`. Index `(tenant_id, verifier_user_id, status)`. Retain audit period.

### 14.3 `manual_verification_actions`

Columns: `id`, `tenant_id`, `case_id`, `verification_run_id`, `actor_user_id`, `action`, `action_reason`, `acted_at`, `correlation_id`, `created_at`. Index `(tenant_id, case_id, acted_at)`, `(tenant_id, actor_user_id, acted_at)`. Append-only.

### 14.4 `manual_verification_corrections`

Columns: `id`, `tenant_id`, `case_id`, `ocr_extracted_field_id`, `field_name`, `old_value_encrypted`, `new_value_encrypted`, `old_normalized_value`, `new_normalized_value`, `hard_stop_affected`, `requires_checker_signoff`, `corrected_by`, `correction_reason`, `corrected_at`, `created_at`. Index `(tenant_id, case_id)`. Append-only; encrypted corrected values.

### 14.5 `manual_verification_overrides`

Columns: `id`, `tenant_id`, `case_id`, `verification_parameter_result_id`, `override_by_user_id`, `checker_user_id`, `override_reason`, `previous_result`, `overridden_result`, `hard_stop`, `approval_status`, `approved_at`, `created_at`. Index `(tenant_id, case_id)`. Unique `(tenant_id, case_id, verification_parameter_result_id)` for a final override. Hard-stop override is database/application prohibited; no negative bypass flag.

### 14.6 `checker_approvals`

Columns: `id`, `tenant_id`, `case_id`, `action_id`, `verifier_user_id`, `checker_user_id`, `decision`, `reason`, `same_actor_rejected`, `decided_at`, `created_at`. Unique `(tenant_id, case_id, action_id)`. DB/application invariant: checker != verifier. Index `(tenant_id, checker_user_id, decided_at)`. Retain compliance period.

### 14.7 `manual_verification_comments`

Columns: `id`, `tenant_id`, `case_id`, `author_user_id`, `comment_encrypted`, `comment_type`, `created_at`. Index `(tenant_id, case_id, created_at)`. Retain compliance period.

## 15. API Management

### 15.1 `api_integrations`

Columns: `id`, `tenant_id`, `code`, `type` (`LMS`, `OCR`, `GST`, `VAHAN`, `EWAY`, `SES`, `S3`), `provider`, `status`, `environment`, `base_url_encrypted_or_config_id`, `timeout_ms`, `retry_policy_json`, `credential_metadata_id`, `health_status`, timestamps. Unique `(tenant_id, code)`. Index `(tenant_id, type, status)`.

### 15.2 `api_credentials_metadata`

Columns: `id`, `tenant_id`, `api_integration_id`, `credential_name`, `secret_arn`, `secret_version`, `auth_type`, `key_fingerprint`, `issued_at`, `expires_at`, `rotated_at`, `revoked_at`, `status`, timestamps. Unique `(tenant_id, api_integration_id, credential_name)`. No plaintext secret.

### 15.3 `api_health_checks`

Columns: `id`, `tenant_id`, `api_integration_id`, `status`, `latency_ms`, `failure_code`, `checked_at`, `details_json`, `created_at`. Index `(tenant_id, api_integration_id, checked_at)`. Partition by month if volume warrants.

### 15.4 `api_consumption_logs`

Columns: `id`, `tenant_id`, `api_integration_id`, `operation`, `source` (`LIVE`, `CACHE`), `request_count`, `units DECIMAL(19,4)`, `success_count`, `failure_count`, `latency_total_ms`, `billing_date`, `correlation_id`, `created_at`. Index `(tenant_id, api_integration_id, billing_date)`, `(tenant_id, source, billing_date)`. Partition monthly for high volume.

### 15.5 `api_failure_logs`

Columns: `id`, `tenant_id`, `api_integration_id`, `operation`, `failure_type`, `provider_status`, `failure_code`, `is_retryable`, `attempt_number`, `correlation_id`, `details_json`, `occurred_at`, `created_at`. Index `(tenant_id, api_integration_id, occurred_at)`, `(tenant_id, failure_code, occurred_at)`. Retain security/usage period.

### 15.6 `webhook_configurations`

Columns: `id`, `tenant_id`, `integration_id`, `endpoint_url_encrypted`, `secret_arn`, `signing_algorithm`, `enabled`, `timeout_ms`, `max_attempts`, `retry_schedule_json`, `created_by`, timestamps. Unique `(tenant_id, integration_id)`. No plaintext endpoint secret. Retain config history.

### 15.7 `webhook_delivery_logs`

Columns: `id`, `tenant_id`, `verification_webhook_delivery_id`, `attempt_number`, `request_hash`, `response_status`, `response_hash`, `latency_ms`, `delivered_at`, `failure_code`, `failure_message`, `created_at`. Unique `(tenant_id, verification_webhook_delivery_id, attempt_number)`. Retain 7 years or policy.

## 16. Notifications

### 16.1 `notification_templates`

Tenant-owned; platform templates may use `tenant_id` nullable. Columns `id`, `tenant_id`, `code`, `channel`, `subject_template`, `body_template`, `locale`, `status`, timestamps. Unique `(tenant_id, code, channel, locale)`. Retain governance lifetime.

### 16.2 `notifications`

Columns `id`, `tenant_id`, `recipient_user_id`, `recipient_email_hash`, `channel`, `template_id`, `subject_encrypted`, `body_encrypted`, `payload_hash`, `status`, `correlation_id`, `sent_at`, `read_at`, timestamps. Index `(tenant_id, recipient_user_id, status, created_at)`, `(tenant_id, correlation_id)`. Sensitive body ciphertext. Retain notification period.

### 16.3 `notification_delivery_logs`

Columns `id`, `tenant_id`, `notification_id`, `provider`, `provider_message_id`, `status`, `attempt_number`, `failure_code`, `delivered_at`, `created_at`. Unique `(tenant_id, notification_id, attempt_number)`. Retain 1-3 years or policy.

## 17. Auditing

### 17.1 `audit_logs`

Columns: `id`, `tenant_id` nullable for platform audit, `actor_type`, `actor_id`, `actor_user_id`, `action`, `entity_type`, `entity_id`, `old_values_hash/json`, `new_values_hash/json`, `correlation_id`, `ip_hash`, `user_agent_hash`, `occurred_at`, `created_at`. Index `(tenant_id, occurred_at)`, `(tenant_id, entity_type, entity_id, occurred_at)`, `(tenant_id, actor_user_id, occurred_at)`. Hash/snapshot values where sensitive. Append-only; retain 7 years or longer.

### 17.2 `user_activity_logs`

Columns: `id`, `tenant_id`, `user_id`, `activity_type`, `route`, `entity_type`, `entity_id`, `result`, `correlation_id`, `ip_hash`, `user_agent_hash`, `occurred_at`, `created_at`. Index `(tenant_id, user_id, occurred_at)`. Retain 7 years or policy.

### 17.3 `authentication_logs`

Columns: `id`, `tenant_id` nullable, `actor_identity_hash`, `event_type`, `success`, `failure_reason`, `mfa_method`, `ip_hash`, `user_agent_hash`, `correlation_id`, `occurred_at`, `created_at`. Index `(tenant_id, occurred_at)`, `(tenant_id, actor_identity_hash, occurred_at)`. Purge based on security policy, minimum 1 year.

### 17.4 `document_access_logs`

Columns: `id`, `tenant_id`, `document_id`, `document_version_id`, `actor_type`, `actor_id`, `action`, `signed_url_issued_at`, `signed_url_expires_at`, `correlation_id`, `ip_hash`, `occurred_at`, `created_at`. Index `(tenant_id, document_id, occurred_at)`, `(tenant_id, actor_id, occurred_at)`. Retain compliance period.

### 17.5 `security_event_logs`

Columns: `id`, `tenant_id` nullable, `event_type`, `severity`, `actor_identity_hash`, `tenant_context`, `ip_hash`, `correlation_id`, `details_json`, `occurred_at`, `created_at`. Index `(tenant_id, event_type, occurred_at)`, `(severity, occurred_at)`. Retain 7 years or policy.

## 18. Platform Configuration

### 18.1 `platform_settings`

Columns: `id`, `key`, `value_json`, `value_type`, `encrypted_value`, `effective_at`, `status`, `created_by`, timestamps. Unique `(key, effective_at)` or `(key)` for current. Retain governance history.

### 18.2 `email_configurations`

Columns: `id`, `tenant_id` nullable, `provider`, `from_name`, `from_address`, `secret_arn`, `configuration_json`, `status`, timestamps. Unique `(tenant_id, provider)`. No plaintext credentials. Retain configuration history.

### 18.3 `integration_provider_settings`

Columns: `id`, `tenant_id` nullable, `provider_type`, `provider_code`, `settings_json`, `encrypted_settings`, `secret_arn`, `status`, `effective_at`, timestamps. Unique `(tenant_id, provider_type, provider_code, effective_at)`. Retain governance history.

### 18.4 `system_configurations`

Columns: `id`, `scope` (`PLATFORM`, `TENANT`), `tenant_id` nullable, `key`, `value_json`, `encrypted_value`, `effective_at`, `status`, `created_by`, timestamps. Unique `(scope, tenant_id, key, effective_at)`. Retain governance history.

## 19. Critical Cross-Table Constraints

- `verification_requests.ledger_id` is a foreign key to an immutable ledger snapshot and is set only after ledger selection.
- `ledger_balance_reservations.verification_request_id` has a unique tenant-scoped request association.
- `verification_status_histories` is append-only and validates transitions in application and database transaction code.
- Published `rule_set_versions` must be read-only; database/application checks reject updates/deletes except supersession metadata governed by approved service logic.
- `verification_parameter_results` and `verification_decision_logs` are immutable after run completion.
- `verification_idempotency_keys.canonical_payload_hash` prevents a key from being reused with altered payload.
- `verification_webhook_deliveries.event_id` is unique to prevent duplicate final delivery events.
- All foreign keys containing tenant-owned data must include tenant consistency. MySQL cannot enforce cross-table tenant equality directly; transaction/service validation is mandatory and tenant-isolation tests verify it.

## 20. Laravel Mapping

| Domain | Models | Key relationships | Enums | Factory/Seeder |
|---|---|---|---|---|
| Tenant | Tenant, TenantProfile, TenantSubscription, TenantSetting, TenantIntegration, TenantApiCredential | Tenant hasMany ... | TenantStatus | TenantFactory, PlatformSeeder |
| Auth | User, Role, Permission, UserOtp, UserSession | User belongsToMany Role; Role belongsToMany Permission | RoleCode, OTPPurpose | UserFactory, RoleSeeder |
| Customers | Customer, CustomerGSTIN, CustomerBuyerRelationship | Customer hasMany GSTIN; relationship belongsTo seller/buyer | PartyType | CustomerFactory |
| Invoice | VerificationRequest, VerificationRequestDocument, VerificationRequestPayload, VerificationStatusHistory, VerificationWebhookDelivery | Request hasMany documents/history/runs | VerificationStatus, InvoiceType | RequestFactory |
| Documents | Document, DocumentVersion, DocumentOcrJob, DocumentProcessingLog | Document hasMany versions/jobs | DocumentType, MalwareStatus | DocumentFactory |
| OCR | OcrProvider, OcrApiLog, OcrExtractionResult, OcrExtractedField, OcrCorrectionHistory | Extraction belongsTo document/job; field belongsTo extraction | OcrStatus | ProviderSeeder |
| Ledger | Ledger, LedgerRow, LedgerOcrResult, LedgerProcessingLog, LedgerBalanceReservation, LedgerInvoiceMatch | Ledger hasMany rows/matches; reservation belongsTo request | LedgerStatus, ReservationStatus | LedgerFactory |
| GST | GstinRegistryCache, GstinLookupLog, GstinLookupUsage | Cache hasMany lookup logs | RegistrySource | GstinFactory for tests only |
| Vahan/e-way | VehicleRegistryCache, VahanLookupLog, EwaybillOcrResult, EwaybillApiLog | Request hasMany registry logs | LookupSource | ProviderSeeder |
| BRE | RuleParameter, RuleCheckType, RuleSet, RuleSetVersion, RuleConfiguration, RuleApplicability, RuleApprovalRequest, RuleTestRun, RuleTestResult, ReasonCode | RuleSet hasMany versions/configurations | RuleStatus, Severity | RuleSeeder |
| Verification | VerificationRun, VerificationParameterResult, VerificationSourceValue, VerificationDecisionLog | Run hasMany parameter results | ParameterResultStatus | RunFactory |
| Manual | ManualVerificationCase, Assignment, Action, Correction, Override, CheckerApproval, Comment | Case hasMany actions/corrections | ManualStatus | none in production, factory/test only |
| API | ApiIntegration, ApiCredentialsMetadata, ApiHealthCheck, ApiConsumptionLog, ApiFailureLog, WebhookConfiguration, WebhookDeliveryLog | Integration hasMany consumption logs | IntegrationStatus | ProviderSeeder |
| Notifications | NotificationTemplate, Notification, NotificationDeliveryLog | Notification hasMany deliveries | Channel, DeliveryStatus | TemplateSeeder |
| Audit | AuditLog, UserActivityLog, AuthenticationLog, DocumentAccessLog, SecurityEventLog | Actor/entity polymorphism optional | SecuritySeverity | no production factory |

Migration dependencies must use explicit table names and staged deployment for existing data. Published rule-version and verification-result updates require an explicit service and audit transaction.
