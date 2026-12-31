# Invoice Verification Suite — Architecture Diagrams

## 1. Overall System Architecture

```mermaid
flowchart LR
    LMS[External LMS] -->|OAuth2 or API Key| GW[WAF and API Gateway]
    STAFF[NBFC or Platform User] --> WEB[Laravel HTTPS Application]

    GW --> MW[Tenant, Idempotency and Security Middleware]
    MW --> API[Laravel API Application]
    WEB --> APP[Laravel Web Application]

    API --> ORCHESTRATOR[Verification Orchestrator]
    APP --> ORCHESTRATOR

    ORCHESTRATOR --> DB[(MySQL 8)]
    ORCHESTRATOR --> REDIS[(Redis)]
    ORCHESTRATOR --> QUEUES[Horizon Queues]

    ORCHESTRATOR --> DOCUMENTS[Document Domain]
    DOCUMENTS --> S3[(AWS S3)]
    DOCUMENTS --> MALWARE[Malware Scanner]

    QUEUES --> OCR[OCR Domain]
    QUEUES --> GST[GST Adaptor]
    QUEUES --> VEHICLE[Vahan Adaptor]
    QUEUES --> EWAY[E-way Bill Adaptor]

    ORCHESTRATOR --> LEDGER[Ledger Domain]
    ORCHESTRATOR --> BRE[Business Rules Engine]
    ORCHESTRATOR --> DECISION[Verification Decision Engine]

    QUEUES --> SES[AWS SES]
    QUEUES --> WEBHOOK[Signed LMS Webhooks]
    WEBHOOK --> LMS

    APP --> SECRETS[AWS Secrets Manager]
    APP --> KMS[AWS KMS]
```

## 2. Application Component Architecture

```mermaid
flowchart TB
    subgraph Presentation
        WEBUI[Blade Views]
        ALPINE[Alpine Components]
        APIRES[API Resources]
    end

    subgraph HTTP
        CTRL[Controllers]
        REQ[Form Requests]
        MID[Tenant and Auth Middleware]
        POLICY[Policies and Gates]
    end

    subgraph Application
        LMSAPP[LMS Application Service]
        VERIFYAPP[Verification Application Service]
        MANUALAPP[Manual Workflow Service]
        DOCAPP[Document Application Service]
        ADMINAPP[Platform Administration Service]
    end

    subgraph Domain
        STATUS[Status Transition Engine]
        DOCUMENT[Document Service]
        OCRDOMAIN[OCR Service]
        LEDGER[Ledger Reservation Service]
        GSTDOMAIN[GST Service]
        VAHAN[Vahan Service]
        BRE[BRE Service]
        DECISION[Decision Engine]
        AUDIT[Audit Service]
    end

    subgraph Infrastructure
        DB[(MySQL)]
        QUEUE[Redis and Horizon]
        S3[AWS S3]
        SECRET[Secrets Manager]
        KMS[AWS KMS]
        SES[AWS SES]
    end

    WEBUI --> CTRL
    ALPINE --> CTRL
    APIRES --> CTRL

    CTRL --> REQ
    CTRL --> MID
    CTRL --> POLICY
    CTRL --> LMSAPP
    CTRL --> VERIFYAPP
    CTRL --> MANUALAPP
    CTRL --> DOCAPP
    CTRL --> ADMINAPP

    LMSAPP --> STATUS
    VERIFYAPP --> DOCUMENT
    VERIFYAPP --> OCRDOMAIN
    VERIFYAPP --> LEDGER
    VERIFYAPP --> GSTDOMAIN
    VERIFYAPP --> VAHAN
    VERIFYAPP --> BRE
    VERIFYAPP --> DECISION

    MANUALAPP --> POLICY
    MANUALAPP --> STATUS
    MANUALAPP --> AUDIT

    DOCUMENT --> S3
    LMSAPP --> QUEUE
    VERIFYAPP --> QUEUE
    DOCAPP --> AUDIT

    STATUS --> DB
    LEDGER --> DB
    BRE --> DB
    DECISION --> DB
    AUDIT --> DB
    OCRDOMAIN --> QUEUE
    GSTDOMAIN --> SECRET
    VAHAN --> SECRET
```

## 3. External Integration Architecture

```mermaid
flowchart LR
    APP[Laravel Domain Services]

    LMSIF[ILmsIntegration]
    OCRIF[IOcrAdapter]
    GSTIF[IGstRegistry]
    VAHANIF[IVahanRegistry]
    EWAYIF[IEWayBillRegistry]
    STOREIF[IDocumentStorage]
    MAILIF[INotificationAdapter]

    LMSIF --> LMS[External LMS]
    OCRIF --> OCRINV[Invoice OCR Vendor]
    OCRIF --> OCRLED[Ledger OCR Vendor]
    OCRIF --> OCREWAY[E-way OCR Vendor]
    GSTIF --> GSTN[GSTN API]
    VAHANIF --> VAHAN[Vahan API]
    EWAYIF --> EWAY[E-way Bill API]
    STOREIF --> S3[AWS S3]
    MAILIF --> SES[AWS SES]

    APP --> LMSIF
    APP --> OCRIF
    APP --> GSTIF
    APP --> VAHANIF
    APP --> EWAYIF
    APP --> STOREIF
    APP --> MAILIF

    LMSIF --> OBS[Usage and Health Records]
    OCRIF --> OBS
    GSTIF --> OBS
    VAHANIF --> OBS
    EWAYIF --> OBS
    STOREIF --> OBS
```

## 4. Document Processing Workflow

```mermaid
sequenceDiagram
    participant LMS
    participant API
    participant DOC as Document Service
    participant S3
    participant AV as Malware Scanner
    participant OCR
    participant DB

    LMS->>API: Submit invoice and optional document references
    API->>API: Resolve tenant and validate request
    API->>DOC: Register document references
    DOC->>S3: Generate/validate authorised retrieval
    S3-->>DOC: Temporary document stream
    DOC->>DOC: Verify ownership, size, MIME and PDF structure
    DOC->>AV: Malware scan
    AV-->>DOC: Clean or rejected

    alt Rejected or unreadable
        DOC->>DB: Store document and error metadata
        DOC-->>API: UNABLE_TO_VERIFY evidence
    else Accepted
        DOC->>S3: Store immutable original and metadata
        DOC->>OCR: Submit invoice/ledger/e-way document
        OCR-->>DOC: Raw and normalised extraction
        DOC->>S3: Store processed or watermarked copy
        DOC->>DB: Store checksum and OCR status
    end
```

## 5. Verification Decision Workflow

```mermaid
flowchart TD
    START[Verification Request] --> STATUS[QUEUED to PROCESSING]
    STATUS --> DOC[Resolve Documents]
    DOC --> OCR[OCR Processing]
    OCR --> LEDGER[Ledger Resolution]
    LEDGER --> CACHE[GST and Registry Evidence]
    CACHE --> RULE[Load Effective Immutable Rule Set]
    RULE --> APPLY[Determine Rule Applicability]
    APPLY --> PARAM[Execute Parameter Checks]

    PARAM --> HARD{Any hard-stop FAIL?}
    HARD -->|Yes| REJECT[REJECTED]

    HARD -->|No| MISSING{Any applicable mandatory UNABLE_TO_VERIFY?}
    MISSING -->|Yes| MANUAL[PENDING_MANUAL_VERIFICATION]

    MISSING -->|No| REVIEW{Any review-severity FAIL?}
    REVIEW -->|Yes| MANUAL

    REVIEW -->|No| INFO[Information-only failures remain non-blocking]
    INFO --> STP[STP_VERIFIED]

    REJECT --> WEBHOOK[Queue LMS Webhook]
    MANUAL --> QUEUE[Manual Verification Queue]
    STP --> WEBHOOK
```

## 6. GSTN Cache and Live Lookup Workflow

```mermaid
sequenceDiagram
    participant BRE
    participant GST as GST Adaptor
    participant CACHE as Redis/MySQL Cache
    participant GSTN
    participant APILOG as Consumption Log

    BRE->>GST: Lookup GSTIN
    GST->>CACHE: Find valid tenant cache entry

    alt Valid cache
        CACHE-->>GST: Stored registry response
        GST->>APILOG: Record cache hit
        GST-->>BRE: Registry evidence, source=CACHE
    else Expired or missing cache
        CACHE-->>GST: Expired/missing
        GST->>GSTN: Live lookup
        GST->>APILOG: Record live call

        alt Live success
            GSTN-->>GST: Registry response
            GST->>CACHE: Store with configured validity
            GST-->>BRE: Registry evidence, source=LIVE, timestamp
        else Live failure
            GST-->>BRE: UNABLE_TO_VERIFY, live failure
        end
    end

    BRE->>BRE: Evaluate active/inactive status
```

An inactive GSTIN must trigger an immediate live revalidation before any automatic rejection. An expired cache alone is never used as authority for rejection.

## 7. Ledger Reservation Workflow

```mermaid
sequenceDiagram
    participant ORCH as Orchestrator
    participant DB
    participant LEDGER as Ledger Service
    participant REQUEST as Verification Request

    ORCH->>LEDGER: Resolve relationship and ledger
    LEDGER->>DB: BEGIN TRANSACTION
    LEDGER->>DB: Lock seller/buyer relationship and ledger
    LEDGER->>DB: Calculate available balance

    alt Ledger unreadable or balance evidence unavailable
        LEDGER->>DB: Record UNABLE_TO_VERIFY evidence
        LEDGER->>DB: COMMIT without reservation
    else Balance available
        LEDGER->>DB: Create atomic reservation
        LEDGER->>REQUEST: Preserve exact ledger reference
        LEDGER->>DB: COMMIT
    end

    alt Final STP or pending manual
        LEDGER->>LEDGER: Keep reservation while awaiting final decision
    else Rejected or withdrawn
        LEDGER->>DB: Release reservation
    end
```

Requests for the same relationship are sequenced in received order. Redis locks may coordinate queue work, but MySQL is authoritative for reservation correctness.

## 8. Manual Verification Workflow

```mermaid
sequenceDiagram
    actor VERIFIER
    actor CHECKER
    participant UI
    participant WORKFLOW
    participant DB
    participant LMS

    UI->>WORKFLOW: Load tenant-scoped manual case
    WORKFLOW->>DB: PENDING_MANUAL_VERIFICATION

    VERIFIER->>UI: Correct permitted fields or refer for second opinion
    UI->>WORKFLOW: Record correction and reason
    WORKFLOW->>WORKFLOW: Recheck hard-stop protection
    WORKFLOW->>DB: PENDING_CHECKER_APPROVAL

    CHECKER->>UI: Review evidence and correction audit
    alt Approved
        CHECKER->>WORKFLOW: Approve
        WORKFLOW->>DB: MANUAL_VERIFIED
        WORKFLOW->>LMS: Queue signed webhook
    else Rejected
        CHECKER->>WORKFLOW: Reject
        WORKFLOW->>DB: MANUAL_REJECTED
        WORKFLOW->>LMS: Queue signed webhook
    else Refer back
        CHECKER->>WORKFLOW: Return to verification
        WORKFLOW->>DB: MANUAL_VERIFICATION_IN_PROGRESS
    end
```

A verifier cannot approve their own verification. The first seller-buyer pair case requires checker approval. All overrides are audited. A hard-stop failure remains protected.

## 9. LMS Webhook Delivery Workflow

```mermaid
sequenceDiagram
    participant ENGINE as Verification Engine
    participant QUEUE
    participant WEBHOOK
    participant LMS
    participant DB

    ENGINE->>DB: Persist immutable verification outcome
    ENGINE->>QUEUE: Create signed webhook event

    loop bounded retry policy
        QUEUE->>WEBHOOK: Deliver event with ID and signature
        WEBHOOK->>LMS: POST result

        alt 2xx response
            LMS-->>WEBHOOK: Accepted
            WEBHOOK->>DB: Record delivered
        else Timeout or non-2xx
            LMS-->>WEBHOOK: Failure
            WEBHOOK->>DB: Record attempt and retry metadata
            WEBHOOK->>QUEUE: Schedule bounded retry
        end
    end

    alt exhausted or expired
        WEBHOOK->>DB: Mark delivery failed for review
    end
```

## 10. System Failure Retry Workflow

```mermaid
flowchart TD
    FAILURE[System Failure] --> CAPTURE[Capture exception category and correlation ID]
    CAPTURE --> STATE[Set SYSTEM_FAILED safely]
    STATE --> CLASSIFY{Retryable and idempotent?}

    CLASSIFY -->|No| REVIEW[Failed Queue or Manual Recovery]
    CLASSIFY -->|Yes| ATTEMPT[Increment attempt within bound]
    ATTEMPT --> RESUME[Return to valid processing state]
    RESUME --> OCRCHECK{Completed OCR snapshot exists?}

    OCRCHECK -->|Yes| SKIP[Reuse extraction evidence]
    OCRCHECK -->|No| OCR[OCR retry]

    SKIP --> LEDGER[Revalidate ledger and reservation]
    OCR --> LEDGER
    LEDGER --> BRE[Resume BRE from evidence]
    BRE --> OUTCOME[STP, rejection or manual review]
```

## 11. Deployment Architecture

```mermaid
flowchart TB
    INTERNET[Internet] --> WAF[AWS WAF]
    WAF --> ALB[Application Load Balancer]

    ALB --> APP1[Laravel Web Instance]
    ALB --> APP2[Laravel Web Instance]

    APP1 --> RDS[(RDS MySQL)]
    APP2 --> RDS

    APP1 --> REDIS[(ElastiCache Redis)]
    APP2 --> REDIS

    HORIZON1[Horizon Worker Fleet] --> REDIS
    HORIZON1 --> RDS
    HORIZON1 --> S3

    HORIZON2[Specialist OCR/Registry Workers] --> REDIS
    HORIZON2 --> RDS

    SCHEDULER[Scheduler] --> REDIS
    SCHEDULER --> RDS

    APP1 --> S3[(AWS S3)]
    APP2 --> S3

    APP1 --> KMS[AWS KMS]
    APP1 --> SECRETS[AWS Secrets Manager]
    HORIZON1 --> SECRETS

    APP1 --> SES[AWS SES]
    HORIZON1 --> LMS[External LMS]

    APP1 --> OBS[CloudWatch and Central Logs]
    HORIZON1 --> OBS
    RDS --> OBS
```

## 12. Security Zones

```mermaid
flowchart LR
    INTERNET[Untrusted Internet] --> DMZ[WAF, TLS and Rate Limiting]
    DMZ --> APPLICATION[Laravel Security Boundary]
    APPLICATION --> DATA[(Encrypted and Tenant-Scoped Data)]
    APPLICATION --> QUEUE[Redis Queue]
    APPLICATION --> OBJECTS[Private S3]

    OBJECTS --> VENDOR[Malware Scanner]
    APPLICATION --> SECRETS[Secrets Manager]
    APPLICATION --> KMS[KMS]

    subgraph Platform Admin Zone
        PA[Platform Administration]
    end

    PA --> APPLICATION
```

Platform administration is kept in a separate role hierarchy. Privileged access is audited and cannot silently inherit NBFC access.
