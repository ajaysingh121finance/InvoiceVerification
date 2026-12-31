<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessVerificationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LmsVerificationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lmsRequestId' => ['required', 'string', 'max:191'],
            'sellerId' => ['nullable', 'integer'],
            'buyerId' => ['nullable', 'integer'],
            'sellerPan' => ['nullable', 'string', 'size:10'],
            'buyerPan' => ['nullable', 'string', 'size:10'],
            'sellerGstin' => ['nullable', 'string', 'size:15'],
            'buyerGstin' => ['nullable', 'string', 'size:15'],
            'invoiceNumber' => ['nullable', 'string', 'max:191'],
            'invoiceDate' => ['nullable', 'date'],
            'invoiceAmount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'invoiceType' => ['nullable', 'string', 'max:32'],
            'productType' => ['nullable', 'string', 'max:64'],
            'receivableAmount' => ['nullable', 'numeric', 'min:0'],
            'eInvoice' => ['nullable', 'array'],
            'documents' => ['required', 'array', 'min:1'],
            'documents.*.role' => ['required', 'in:INVOICE,LEDGER,EWAY_BILL'],
            'documents.*.bucket' => ['required', 'string', 'max:255'],
            'documents.*.key' => ['required', 'string', 'max:1024'],
            'documents.*.sha256' => ['required', 'string', 'size:64'],
        ]);

        $tenantId = (int) $request->attributes->get('tenant_id');
        $integrationId = (int) $request->attributes->get('integration_id');

        if (! collect($data['documents'])->contains(fn (array $document) => $document['role'] === 'INVOICE')) {
            return response()->json(['success' => false, 'error' => ['code' => 'INVOICE_DOCUMENT_REQUIRED', 'message' => 'At least one INVOICE document is required']], 422);
        }

        foreach (['sellerId' => 'sellerId', 'buyerId' => 'buyerId'] as $field => $payloadKey) {
            if (! empty($data[$payloadKey])) {
                $exists = DB::table('customers')->where('tenant_id', $tenantId)->where('id', (int) $data[$payloadKey])->exists();
                if (! $exists) {
                    return response()->json(['success' => false, 'error' => ['code' => 'INVALID_PARTY', 'message' => 'The '.$field.' does not belong to the authenticated tenant']], 422);
                }
            }
        }

        $publicId = (string) Str::uuid();
        $result = DB::transaction(function () use ($tenantId, $integrationId, $data, $publicId, $request) {
            $relationshipId = null;
            if (! empty($data['sellerId']) && ! empty($data['buyerId'])) {
                $relationshipId = DB::table('customer_buyer_relationships')
                    ->where('tenant_id', $tenantId)
                    ->where('seller_customer_id', $data['sellerId'])
                    ->where('buyer_customer_id', $data['buyerId'])
                    ->value('id');

                if (! $relationshipId) {
                    $relationshipId = DB::table('customer_buyer_relationships')->insertGetId([
                        'tenant_id' => $tenantId,
                        'seller_customer_id' => $data['sellerId'],
                        'buyer_customer_id' => $data['buyerId'],
                        'relationship_key_hash' => hash('sha256', $tenantId.'|'.$data['sellerId'].'|'.$data['buyerId']),
                        'status' => 'ACTIVE',
                        'first_request_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $eInvoicePayload = array_merge($data['eInvoice'] ?? [], [
                'invoiceNumber' => $data['invoiceNumber'] ?? null,
                'sellerGstin' => $data['sellerGstin'] ?? null,
                'buyerGstin' => $data['buyerGstin'] ?? null,
                'placeOfDelivery' => $data['eInvoice']['placeOfDelivery'] ?? null,
            ]);

            $requestId = DB::table('verification_requests')->insertGetId([
                'tenant_id' => $tenantId,
                'public_id' => $publicId,
                'integration_id' => $integrationId,
                'lms_request_id' => $data['lmsRequestId'],
                'seller_customer_id' => $data['sellerId'] ?? null,
                'buyer_customer_id' => $data['buyerId'] ?? null,
                'relationship_id' => $relationshipId,
                'seller_pan_encrypted' => isset($data['sellerPan']) ? bin2hex($data['sellerPan']) : null,
                'buyer_pan_encrypted' => isset($data['buyerPan']) ? bin2hex($data['buyerPan']) : null,
                'seller_pan_hash' => isset($data['sellerPan']) ? hash('sha256', strtoupper($data['sellerPan'])) : null,
                'buyer_pan_hash' => isset($data['buyerPan']) ? hash('sha256', strtoupper($data['buyerPan'])) : null,
                'seller_gstin_hash' => isset($data['sellerGstin']) ? hash('sha256', strtoupper($data['sellerGstin'])) : null,
                'buyer_gstin_hash' => isset($data['buyerGstin']) ? hash('sha256', strtoupper($data['buyerGstin'])) : null,
                'invoice_number_encrypted' => isset($data['invoiceNumber']) ? bin2hex($data['invoiceNumber']) : null,
                'invoice_number_hash' => isset($data['invoiceNumber']) ? hash('sha256', mb_strtoupper(trim($data['invoiceNumber']))) : null,
                'invoice_date' => $data['invoiceDate'] ?? null,
                'invoice_amount' => $data['invoiceAmount'] ?? null,
                'receivable_amount' => $data['receivableAmount'] ?? null,
                'currency' => $data['currency'] ?? 'INR',
                'invoice_type' => $data['invoiceType'] ?? null,
                'product_type' => $data['productType'] ?? null,
                'e_invoice_payload_json' => json_encode($eInvoicePayload, JSON_UNESCAPED_SLASHES),
                'status' => VerificationStatus::RECEIVED->value,
                'correlation_id' => (string) $request->attributes->get('correlation_id'),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('verification_request_payloads')->insert([
                'tenant_id' => $tenantId,
                'verification_request_id' => $requestId,
                'payload_version' => 1,
                'canonical_payload_hash' => $request->attributes->get('canonical_payload_hash'),
                'payload_json' => json_encode($data, JSON_UNESCAPED_SLASHES),
                'received_at' => now(),
                'source_ip_hash' => hash('sha256', (string) $request->ip()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($data['documents'] as $document) {
                $documentId = DB::table('documents')->insertGetId([
                    'tenant_id' => $tenantId,
                    'public_id' => (string) Str::uuid(),
                    'document_type' => $document['role'],
                    'original_filename_encrypted' => null,
                    's3_bucket' => $document['bucket'],
                    's3_key' => $document['key'],
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 0,
                    'sha256_checksum' => $document['sha256'],
                    'malware_status' => 'PENDING',
                    'status' => 'RECEIVED',
                    'version_count' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('verification_request_documents')->insert([
                    'tenant_id' => $tenantId,
                    'verification_request_id' => $requestId,
                    'document_id' => $documentId,
                    'document_role' => $document['role'],
                    'is_mandatory' => $document['role'] === 'INVOICE',
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('verification_requests')->where('id', $requestId)->where('tenant_id', $tenantId)->update([
                'status' => VerificationStatus::QUEUED->value,
                'acknowledged_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([[VerificationStatus::RECEIVED->value, VerificationStatus::ACKNOWLEDGED->value], [VerificationStatus::ACKNOWLEDGED->value, VerificationStatus::QUEUED->value]] as [$from, $to]) {
                DB::table('verification_status_histories')->insert([
                    'tenant_id' => $tenantId,
                    'verification_request_id' => $requestId,
                    'from_status' => $from,
                    'to_status' => $to,
                    'transition_reason' => 'LMS acknowledgement lifecycle',
                    'correlation_id' => (string) $request->attributes->get('correlation_id'),
                    'transitioned_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('verification_idempotency_keys')->insert([
                'tenant_id' => $tenantId,
                'integration_id' => $integrationId,
                'idempotency_key_hash' => $request->attributes->get('idempotency_key_hash'),
                'canonical_payload_hash' => $request->attributes->get('canonical_payload_hash'),
                'verification_request_id' => $requestId,
                'response_status' => 202,
                'response_body_hash' => hash('sha256', json_encode(['requestId' => $publicId, 'status' => 'QUEUED'])),
                'received_at' => now(),
                'expires_at' => now()->addDays(30),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $requestId;
        });

        ProcessVerificationJob::dispatch($tenantId, (int) $result, (string) $request->attributes->get('correlation_id'));

        return response()->json([
            'success' => true,
            'data' => [
                'requestId' => $publicId,
                'status' => VerificationStatus::QUEUED->value,
                'receivedAt' => now()->toIso8601String(),
            ],
        ], 202);
    }

    public function show(Request $request, string $requestId): JsonResponse
    {
        $tenantId = (int) $request->attributes->get('tenant_id');
        $record = DB::table('verification_requests')
            ->where('tenant_id', $tenantId)
            ->where('public_id', $requestId)
            ->first();

        if (! $record) {
            return response()->json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Verification request not found']], 404);
        }

        return response()->json(['success' => true, 'data' => [
            'requestId' => $record->public_id,
            'lmsRequestId' => $record->lms_request_id,
            'status' => $record->status,
            'receivedAt' => $record->received_at,
            'finalizedAt' => $record->finalized_at,
        ]]);
    }

    public function acknowledge(Request $request, string $requestId): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => 'NOT_IMPLEMENTED', 'message' => 'Acknowledgement is handled during request creation']], 404);
    }
}
