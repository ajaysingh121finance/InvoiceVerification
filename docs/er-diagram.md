# Invoice Verification Suite — Entity Relationship Diagrams

## 1. Tenant and User Management

```mermaid
erDiagram
    TENANTS ||--|| TENANT_PROFILES : has
    TENANTS ||--o{ TENANT_SUBSCRIPTIONS : has
    TENANTS ||--o{ TENANT_SETTINGS : has
    TENANTS ||--o{ TENANT_INTEGRATIONS : configures
    TENANT_INTEGRATIONS ||--o{ TENANT_API_CREDENTIALS : has

    TENANTS ||--o{ USERS : owns
    USERS ||--o{ USER_ROLES : has
    ROLES ||--o{ USER_ROLES : assigned_to
    ROLES ||--o{ ROLE_PERMISSIONS : has
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : grants

    USERS ||--o{ USER_OTPS : receives
    USERS ||--o{ USER_SESSIONS : has

    PLATFORM_USERS ||--o{ PLATFORM_USER_ROLES : has
    PLATFORM_ROLES ||--o{ PLATFORM_USER_ROLES : assigned
    PLATFORM_ROLES ||--o{ PLATFORM_ROLE_PERMISSIONS : has
    PLATFORM_PERMISSIONS ||--o{ PLATFORM_ROLE_PERMISSIONS : grants

    TENANTS {
        bigint id PK
        char public_id UK
        varchar code UK
        varchar status
    }
    USERS {
        bigint id PK
        bigint tenant_id FK
        varchar email_hash UK
        varchar status
    }
    ROLES {
        bigint id PK
        bigint tenant_id FK
        varchar code
    }
```

## 2. Customers and Invoices

```mermaid
erDiagram
    TENANTS ||--o{ CUSTOMERS : owns
    CUSTOMERS ||--o{ CUSTOMER_GSTINS : has
    CUSTOMERS ||--o{ CUSTOMER_BUYER_RELATIONSHIPS : seller
    CUSTOMERS ||--o{ CUSTOMER_BUYER_RELATIONSHIPS : buyer

    TENANTS ||--o{ VERIFICATION_REQUESTS : owns
    TENANT_INTEGRATIONS ||--o{ VERIFICATION_REQUESTS : receives
    CUSTOMERS ||--o{ VERIFICATION_REQUESTS : seller
    CUSTOMERS ||--o{ VERIFICATION_REQUESTS : buyer

    VERIFICATION_REQUESTS ||--o{ VERIFICATION_REQUEST_DOCUMENTS : contains
    VERIFICATION_REQUESTS ||--o{ VERIFICATION_REQUEST_PAYLOADS : snapshots
    VERIFICATION_REQUESTS ||--o{ VERIFICATION_STATUS_HISTORIES : has_history
    VERIFICATION_REQUESTS ||--o{ VERIFICATION_WEBHOOK_DELIVERIES : has_webhooks
    TENANT_INTEGRATIONS ||--o{ VERIFICATION_IDEMPOTENCY_KEYS : scopes
    VERIFICATION_REQUESTS o|--|| VERIFICATION_IDEMPOTENCY_KEYS : created_by

    CUSTOMERS {
        bigint id PK
        bigint tenant_id FK
        varchar party_type
        varchar normalized_name
    }
    CUSTOMER_GSTINS {
        bigint id PK
        bigint tenant_id FK
        bigint customer_id FK
        varchar gstin_hash UK
    }
    CUSTOMER_BUYER_RELATIONSHIPS {
        bigint id PK
        bigint tenant_id FK
        bigint seller_customer_id FK
        bigint buyer_customer_id FK
        varchar relationship_key_hash UK
    }
    VERIFICATION_REQUESTS {
        bigint id PK
        bigint tenant_id FK
        char public_id UK
        bigint ledger_id FK
        varchar status
        decimal invoice_amount
    }
```

## 3. Documents and OCR

```mermaid
erDiagram
    TENANTS ||--o{ DOCUMENTS : owns
    DOCUMENTS ||--o{ DOCUMENT_VERSIONS : has
    DOCUMENTS ||--o{ DOCUMENT_OCR_JOBS : has
    OCR_PROVIDERS ||--o{ DOCUMENT_OCR_JOBS : executes

    DOCUMENTS ||--o{ DOCUMENT_PROCESSING_LOGS : produces
    DOCUMENT_VERSIONS ||--o{ DOCUMENT_PROCESSING_LOGS : processes

    DOCUMENT_OCR_JOBS ||--o| OCR_EXTRACTION_RESULTS : produces
    OCR_PROVIDERS ||--o{ OCR_EXTRACTION_RESULTS : produced_by
    OCR_EXTRACTION_RESULTS ||--o{ OCR_EXTRACTED_FIELDS : contains

    OCR_EXTRACTION_RESULTS ||--o{ OCR_CORRECTION_HISTORIES : corrected
    OCR_EXTRACTED_FIELDS ||--o{ OCR_CORRECTION_HISTORIES : field_history

    DOCUMENTS ||--o{ OCR_API_LOGS : measured_by
    OCR_PROVIDERS ||--o{ OCR_API_LOGS : called_by

    VERIFICATION_REQUESTS o{--o{ VERIFICATION_REQUEST_DOCUMENTS : request_document

    DOCUMENTS {
        bigint id PK
        bigint tenant_id FK
        varchar document_type
        char sha256_checksum
        varchar malware_status
    }
    DOCUMENT_VERSIONS {
        bigint id PK
        bigint tenant_id FK
        bigint document_id FK
        varchar purpose
        varchar s3_key
    }
    OCR_EXTRACTION_RESULTS {
        bigint id PK
        bigint tenant_id FK
        bigint document_id FK
        varchar status
        decimal confidence_score
    }
```

## 4. Ledger Management

```mermaid
erDiagram
    TENANTS ||--o{ LEDGERS : owns
    SELLERS ||--o{ LEDGERS : seller
    BUYERS ||--o{ LEDGERS : buyer
    DOCUMENTS ||--o| LEDGERS : source_document

    LEDGERS ||--o{ LEDGER_ROWS : contains
    LEDGERS ||--o| LEDGER_OCR_RESULTS : OCR
    LEDGERS ||--o{ LEDGER_PROCESSING_LOGS : has

    LEDGERS ||--o{ LEDGER_BALANCE_RESERVATIONS : reserved_against
    VERIFICATION_REQUESTS ||--o{ LEDGER_BALANCE_RESERVATIONS : reserves
    CUSTOMER_BUYER_RELATIONSHIPS ||--o{ LEDGER_BALANCE_RESERVATIONS : relationship

    LEDGERS ||--o{ LEDGER_INVOICE_MATCHES : matches
    LEDGER_ROWS o|--o{ LEDGER_INVOICE_MATCHES : row_match
    VERIFICATION_REQUESTS o|--o{ LEDGER_INVOICE_MATCHES : request_match

    LEDGERS {
        bigint id PK
        bigint tenant_id FK
        bigint relationship_id FK
        decimal closing_balance
        decimal available_balance
        datetime received_at
    }
    LEDGER_ROWS {
        bigint id PK
        bigint tenant_id FK
        bigint ledger_id FK
        int row_number
        decimal outstanding_amount
    }
    LEDGER_BALANCE_RESERVATIONS {
        bigint id PK
        bigint tenant_id FK
        bigint ledger_id FK
        bigint verification_request_id FK
        decimal reserved_amount
        varchar status
    }
```

## 5. GST and External APIs

```mermaid
erDiagram
    TENANTS ||--o{ GSTIN_LOOKUP_LOGS : owns
    GSTIN_REGISTRY_CACHE ||--o{ GSTIN_LOOKUP_LOGS : cache_source
    VERIFICATION_REQUESTS o|--o{ GSTIN_LOOKUP_LOGS : lookup_for

    TENANTS ||--o{ GSTIN_LOOKUP_USAGE : summarizes
    TENANTS ||--o{ VAHAN_LOOKUP_LOGS : owns
    VEHICLE_REGISTRY_CACHE ||--o{ VAHAN_LOOKUP_LOGS : cache_source

    DOCUMENTS ||--o| EWAYBILL_OCR_RESULTS : OCR
    TENANTS ||--o{ EWAYBILL_API_LOGS : owns

    API_INTEGRATIONS ||--o{ API_CREDENTIALS_METADATA : credentials
    API_INTEGRATIONS ||--o{ API_HEALTH_CHECKS : measured
    API_INTEGRATIONS ||--o{ API_CONSUMPTION_LOGS : consumed
    API_INTEGRATIONS ||--o{ API_FAILURE_LOGS : failures

    GSTIN_REGISTRY_CACHE {
        bigint id PK
        varchar gstin_hash UK
        varchar status
        datetime fetched_at
        datetime expires_at
    }
    GSTIN_LOOKUP_LOGS {
        bigint id PK
        bigint tenant_id FK
        varchar gstin_hash
        varchar source
        varchar live_api_status
    }
```

## 6. Business Rules and Verification

```mermaid
erDiagram
    TENANTS ||--o{ RULE_SETS : owns
    RULE_SETS ||--o{ RULE_SET_VERSIONS : has
    RULE_SET_VERSIONS ||--o{ RULE_CONFIGURATIONS : has
    RULE_PARAMETERS ||--o{ RULE_CONFIGURATIONS : parameter
    RULE_CHECK_TYPES ||--o{ RULE_CONFIGURATIONS : check_type

    RULE_SET_VERSIONS ||--o{ RULE_APPLICABILITIES : has
    RULE_CONFIGURATIONS ||--o{ RULE_APPLICABILITIES : applies

    RULE_SET_VERSIONS ||--o{ RULE_APPROVAL_REQUESTS : approved
    RULE_SET_VERSIONS ||--o{ RULE_TEST_RUNS : tested
    RULE_TEST_RUNS ||--o{ RULE_TEST_RESULTS : produces

    VERIFICATION_REQUESTS ||--o{ VERIFICATION_RUNS : has
    RULE_SET_VERSIONS ||--o{ VERIFICATION_RUNS : used
    LEDGERS o|--o{ VERIFICATION_RUNS : exact_ledger

    VERIFICATION_RUNS ||--o{ VERIFICATION_PARAMETER_RESULTS : produces
    RULE_PARAMETERS ||--o{ VERIFICATION_PARAMETER_RESULTS : parameter
    VERIFICATION_PARAMETER_RESULTS ||--o{ VERIFICATION_SOURCE_VALUES : evidence
    VERIFICATION_RUNS ||--o| VERIFICATION_DECISION_LOGS : decision

    RULE_SET_VERSIONS {
        bigint id PK
        bigint tenant_id FK
        bigint rule_set_id FK
        int version_number
        varchar status
        datetime effective_at
    }
    VERIFICATION_RUNS {
        bigint id PK
        bigint tenant_id FK
        bigint verification_request_id FK
        bigint rule_set_version_id FK
        bigint ledger_id FK
        varchar overall_result
    }
    VERIFICATION_PARAMETER_RESULTS {
        bigint id PK
        bigint verification_run_id FK
        bigint rule_parameter_id FK
        varchar result_status
        varchar severity
    }
```

## 7. Manual Verification

```mermaid
erDiagram
    VERIFICATION_REQUESTS ||--o| MANUAL_VERIFICATION_CASES : case
    VERIFICATION_RUNS ||--o| MANUAL_VERIFICATION_CASES : run

    MANUAL_VERIFICATION_CASES ||--o{ MANUAL_VERIFICATION_ASSIGNMENTS : assigned
    USERS ||--o{ MANUAL_VERIFICATION_ASSIGNMENTS : verifier

    MANUAL_VERIFICATION_CASES ||--o{ MANUAL_VERIFICATION_ACTIONS : actions
    USERS ||--o{ MANUAL_VERIFICATION_ACTIONS : actor

    MANUAL_VERIFICATION_CASES ||--o{ MANUAL_VERIFICATION_CORRECTIONS : corrections
    OCR_EXTRACTED_FIELDS o|--o{ MANUAL_VERIFICATION_CORRECTIONS : field

    MANUAL_VERIFICATION_CASES ||--o{ MANUAL_VERIFICATION_OVERRIDES : overrides
    VERIFICATION_PARAMETER_RESULTS o|--o{ MANUAL_VERIFICATION_OVERRIDES : parameter

    MANUAL_VERIFICATION_CASES ||--o{ CHECKER_APPROVALS : approvals
    USERS ||--o{ CHECKER_APPROVALS : verifier
    USERS ||--o{ CHECKER_APPROVALS : checker
    MANUAL_VERIFICATION_CASES ||--o{ MANUAL_VERIFICATION_COMMENTS : comments

    MANUAL_VERIFICATION_CASES {
        bigint id PK
        bigint tenant_id FK
        bigint verification_request_id FK
        varchar status
        boolean first_pair_requires_checker
    }
    CHECKER_APPROVALS {
        bigint id PK
        bigint tenant_id FK
        bigint case_id FK
        bigint verifier_user_id FK
        bigint checker_user_id FK
        varchar decision
    }
```

## 8. API Consumption and Audit

```mermaid
erDiagram
    TENANTS ||--o{ API_INTEGRATIONS : configures
    API_INTEGRATIONS ||--o{ API_CREDENTIALS_METADATA : credential_refs
    API_INTEGRATIONS ||--o{ API_HEALTH_CHECKS : health
    API_INTEGRATIONS ||--o{ API_CONSUMPTION_LOGS : consumption
    API_INTEGRATIONS ||--o{ API_FAILURE_LOGS : failures

    TENANTS ||--o{ WEBHOOK_CONFIGURATIONS : configures
    API_INTEGRATIONS ||--o{ WEBHOOK_CONFIGURATIONS : receives
    VERIFICATION_REQUESTS ||--o{ VERIFICATION_WEBHOOK_DELIVERIES : webhook_event
    VERIFICATION_WEBHOOK_DELIVERIES ||--o{ WEBHOOK_DELIVERY_LOGS : attempts

    TENANTS ||--o{ NOTIFICATIONS : owns
    NOTIFICATION_TEMPLATES o|--o{ NOTIFICATIONS : template
    NOTIFICATIONS ||--o{ NOTIFICATION_DELIVERY_LOGS : deliveries

    TENANTS o|--o{ AUDIT_LOGS : tenant_audit
    TENANTS o|--o{ USER_ACTIVITY_LOGS : activity
    TENANTS o|--o{ AUTHENTICATION_LOGS : auth
    DOCUMENTS o|--o{ DOCUMENT_ACCESS_LOGS : access
    TENANTS o|--o{ SECURITY_EVENT_LOGS : security

    API_CONSUMPTION_LOGS {
        bigint id PK
        bigint tenant_id FK
        bigint api_integration_id FK
        varchar source
        decimal units
        varchar billing_date
    }
    AUDIT_LOGS {
        bigint id PK
        bigint tenant_id FK
        varchar action
        varchar entity_type
        char entity_id
        datetime occurred_at
    }
```

## 9. Consolidated High-Level ERD

```mermaid
erDiagram
    TENANTS ||--o{ USERS : owns
    TENANTS ||--o{ CUSTOMERS : owns
    TENANTS ||--o{ VERIFICATION_REQUESTS : owns
    TENANTS ||--o{ API_INTEGRATIONS : owns

    CUSTOMERS ||--o{ CUSTOMER_BUYER_RELATIONSHIPS : participates
    CUSTOMER_BUYER_RELATIONSHIPS ||--o{ VERIFICATION_REQUESTS : scopes

    VERIFICATION_REQUESTS ||--o{ VERIFICATION_REQUEST_DOCUMENTS : includes
    DOCUMENTS ||--o{ VERIFICATION_REQUEST_DOCUMENTS : referenced

    DOCUMENTS ||--o{ DOCUMENT_OCR_JOBS : processed
    DOCUMENT_OCR_JOBS o|--o| OCR_EXTRACTION_RESULTS : extraction

    LEDGERS ||--o{ LEDGER_ROWS : contains
    LEDGERS ||--o{ LEDGER_BALANCE_RESERVATIONS : reservations
    VERIFICATION_REQUESTS o|--o{ LEDGER_BALANCE_RESERVATIONS : reservation
    LEDGERS o|--o{ VERIFICATION_REQUESTS : exact_ledger

    RULE_SETS ||--o{ RULE_SET_VERSIONS : versions
    RULE_SET_VERSIONS ||--o{ VERIFICATION_RUNS : used_by
    VERIFICATION_REQUESTS ||--o{ VERIFICATION_RUNS : runs

    VERIFICATION_RUNS ||--o{ VERIFICATION_PARAMETER_RESULTS : parameters
    VERIFICATION_RUNS ||--o| VERIFICATION_DECISION_LOGS : final_decision

    VERIFICATION_REQUESTS o|--o| MANUAL_VERIFICATION_CASES : manual_case
    MANUAL_VERIFICATION_CASES ||--o{ CHECKER_APPROVALS : checks

    VERIFICATION_REQUESTS ||--o{ VERIFICATION_WEBHOOK_DELIVERIES : outbound
    TENANTS ||--o{ AUDIT_LOGS : audited

    TENANTS {
        bigint id PK
        varchar code UK
        varchar status
    }
    CUSTOMERS {
        bigint id PK
        bigint tenant_id FK
        varchar party_type
    }
    VERIFICATION_REQUESTS {
        bigint id PK
        bigint tenant_id FK
        bigint ledger_id FK
        varchar status
    }
    LEDGERS {
        bigint id PK
        bigint tenant_id FK
        decimal closing_balance
    }
    RULE_SET_VERSIONS {
        bigint id PK
        bigint tenant_id FK
        int version_number
        varchar status
    }
    VERIFICATION_RUNS {
        bigint id PK
        bigint verification_request_id FK
        bigint rule_set_version_id FK
        varchar overall_result
    }
```
