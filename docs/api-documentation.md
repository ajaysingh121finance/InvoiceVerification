# LMS API Documentation

## Authentication

Send a tenant API key in `X-API-Key` or `Authorization: Bearer <key>`. Keys are resolved to tenant and integration context; no tenant ID is accepted from payloads.

## Common headers

- `X-Correlation-ID`: optional UUID; generated if omitted.
- `Idempotency-Key`: required for LMS POST requests.
- `Content-Type: application/json`

## Submit verification request

`POST /api/v1/lms/verification-requests`

```json
{
  "lmsRequestId": "REQ-1001",
  "invoiceNumber": "INV-1001",
  "invoiceDate": "2026-12-28",
  "invoiceAmount": "1000.00",
  "currency": "INR",
  "invoiceType": "GOODS",
  "productType": "INVOICE_FACToring",
  "documents": [
    { "role": "INVOICE", "bucket": "secure-bucket", "key": "tenant/invoice.pdf", "sha256": "<64-character hex>" }
  ]
}
```

Response: `202 Accepted`.

```json
{
  "success": true,
  "data": {
    "requestId": "uuid",
    "status": "RECEIVED",
    "receivedAt": "2026-12-28T00:00:00Z"
  }
}
```

## Get verification request

`GET /api/v1/lms/verification-requests/{requestId}`

## Standard errors

```json
{
  "success": false,
  "error": { "code": "UNAUTHENTICATED", "message": "API credentials are required" }
}
```

Error codes include `UNAUTHENTICATED`, `INVALID_API_KEY`, `IDEMPOTENCY_KEY_REQUIRED`, `IDEMPOTENCY_PAYLOAD_MISMATCH`, `NOT_FOUND` and Laravel validation codes.

## Idempotency

A tenant/integration-scoped key is stored with the canonical payload hash. Reusing a key with the same payload returns the original request. Reusing it with a changed payload returns `409`.
