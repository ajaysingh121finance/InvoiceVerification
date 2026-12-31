<?php

declare(strict_types=1);

namespace App\Verification;

use App\Contracts\Verification\EWayBillOcrInterface;
use App\Contracts\Verification\InvoiceOcrInterface;
use App\Contracts\Verification\LedgerOcrInterface;
use App\Contracts\Verification\VahanRegistryInterface;
use App\Enums\VerificationStatus;
use App\Jobs\DeliverVerificationWebhookJob;
use App\Services\Verification\EWayBillService;
use App\Services\Verification\GstAdapter;
use App\Services\Verification\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class VerificationOrchestrator
{
    public function __construct(
        private readonly InvoiceOcrInterface $invoiceOcr,
        private readonly LedgerOcrInterface $ledgerOcr,
        private readonly EWayBillOcrInterface $ewayOcr,
        private readonly VahanRegistryInterface $vahanRegistry,
        private readonly GstAdapter $gstAdapter,
        private readonly LedgerService $ledgerService,
        private readonly BusinessRulesEngine $rules,
        private readonly DecisionEngine $decision,
        private readonly EWayBillService $ewayBillService,
    ) {}

    public function process(int $tenantId, int $requestId): string
    {
        $request = DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->firstOrFail();
        $correlationId = $request->correlation_id ?: (string) Str::uuid();

        $this->transition($tenantId, $requestId, $request->status, VerificationStatus::PROCESSING->value, $correlationId);

        try {
            $this->transition($tenantId, $requestId, VerificationStatus::PROCESSING->value, VerificationStatus::OCR_PROCESSING->value, $correlationId);
            $documents = DB::table('verification_request_documents')->join('documents', 'documents.id', '=', 'verification_request_documents.document_id')
                ->where('verification_request_documents.tenant_id', $tenantId)
                ->where('verification_request_documents.verification_request_id', $requestId)
                ->get(['verification_request_documents.document_role', 'documents.id as document_id', 'documents.s3_bucket', 'documents.s3_key', 'documents.sha256_checksum']);

            $invoiceDocument = $documents->first(fn ($document) => $document->document_role === 'INVOICE');
            if (! $invoiceDocument) {
                throw new RuntimeException('Missing mandatory invoice document');
            }

            $invoiceEvidence = $this->extractInvoice($tenantId, $invoiceDocument, $correlationId);
            $evidence = ['invoice' => $invoiceEvidence, 'submitted_invoice_number' => $request->invoice_number_hash ? $this->decodeHashReference($request) : null];

            $payload = json_decode((string) $request->e_invoice_payload_json, true);
            if (is_array($payload)) {
                $evidence['seller_gstin'] = $payload['sellerGstin'] ?? null;
                $evidence['buyer_gstin'] = $payload['buyerGstin'] ?? null;
                $evidence['place_of_delivery'] = $payload['placeOfDelivery'] ?? null;
                $evidence['product_hsn'] = $payload['hsn'] ?? null;
            }

            $ledgerDocument = $documents->first(fn ($document) => $document->document_role === 'LEDGER');
            $ledgerEvidence = null;
            if ($ledgerDocument) {
                $ledgerEvidence = $this->extractLedger($tenantId, $ledgerDocument, $correlationId);
            }

            $ewayDocument = $documents->first(fn ($document) => $document->document_role === 'EWAY_BILL');
            if ($ewayDocument) {
                $evidence['eway'] = $this->extractEWayBill($tenantId, $ewayDocument, $correlationId);
            }

            $relationshipId = (int) $request->relationship_id;
            $ledgerStatus = 'UNABLE_TO_VERIFY';
            if ($relationshipId) {
                $ledgerResult = $this->ledgerService->resolveAndReserve(
                    $tenantId,
                    $requestId,
                    $relationshipId,
                    $ledgerDocument?->document_id,
                    $correlationId,
                    (float) ($request->invoice_amount ?? 0),
                );
                $ledgerStatus = $ledgerResult['status'];
                $ledgerEvidence = $ledgerEvidence ?: $this->ledgerFromRow($ledgerResult['ledger'] ?? null);
            }

            if ($ledgerEvidence) {
                $evidence['ledger'] = $ledgerEvidence;
            }

            if (! empty($evidence['seller_gstin'])) {
                try {
                    $evidence['gst_seller'] = $this->gstAdapter->lookup($tenantId, $evidence['seller_gstin'], $correlationId, $requestId);
                } catch (RuntimeException $exception) {
                    $evidence['gst_seller'] = null;
                }
            }
            if (! empty($evidence['buyer_gstin'])) {
                try {
                    $evidence['gst_buyer'] = $this->gstAdapter->lookup($tenantId, $evidence['buyer_gstin'], $correlationId, $requestId);
                } catch (RuntimeException $exception) {
                    $evidence['gst_buyer'] = null;
                }
            }

            $vehicleNumber = $evidence['eway']['vehicle_number'] ?? $invoiceEvidence['vehicle_number'] ?? null;
            if ($vehicleNumber) {
                try {
                    $evidence['vahan'] = $this->vahanRegistry->lookup((string) $vehicleNumber, $correlationId);
                } catch (RuntimeException $exception) {
                    $evidence['vahan'] = null;
                }
            }

            if (! empty($evidence['eway']['eway_bill_number'])) {
                try {
                    $evidence['eway_api'] = $this->ewayBillService->lookup(
                        $tenantId,
                        (string) $evidence['eway']['eway_bill_number'],
                        $correlationId,
                        $requestId,
                    );
                } catch (RuntimeException|\InvalidArgumentException $exception) {
                    $evidence['eway_api'] = null;
                }
            }

            $this->transition($tenantId, $requestId, VerificationStatus::OCR_PROCESSING->value, VerificationStatus::BRE_PROCESSING->value, $correlationId);
            $ruleEvaluation = $this->rules->execute($tenantId, $requestId, $evidence);

            $runId = DB::transaction(function () use ($tenantId, $requestId, $ruleEvaluation, $correlationId, $evidence, $request) {
                $sourceHash = hash('sha256', json_encode($evidence, JSON_UNESCAPED_SLASHES));
                $ruleHash = hash('sha256', json_encode(['rule_set_version_id' => $ruleEvaluation['rule_set_version_id'], 'parameters' => $ruleEvaluation['parameters']], JSON_UNESCAPED_SLASHES));

                $attempt = ((int) DB::table('verification_runs')->where('tenant_id', $tenantId)->where('verification_request_id', $requestId)->max('attempt_number')) + 1;
                $runId = DB::table('verification_runs')->insertGetId([
                    'tenant_id' => $tenantId,
                    'verification_request_id' => $requestId,
                    'attempt_number' => $attempt,
                    'rule_set_version_id' => $ruleEvaluation['rule_set_version_id'],
                    'ledger_id' => $request->ledger_id,
                    'status' => 'PROCESSING',
                    'overall_result' => null,
                    'started_at' => now(),
                    'source_snapshot_hash' => $sourceHash,
                    'rule_snapshot_hash' => $ruleHash,
                    'correlation_id' => $correlationId,
                    'triggered_by' => 'SYSTEM',
                    'created_at' => now(),
                ]);

                foreach ($ruleEvaluation['parameters'] as $parameter) {
                    $parameterId = DB::table('rule_parameters')->where('code', $parameter['code'])->value('id');
                    $configurationId = DB::table('rule_configurations')->where('rule_set_version_id', $ruleEvaluation['rule_set_version_id'])->where('rule_parameter_id', $parameterId)->value('id');
                    $parameterResultId = DB::table('verification_parameter_results')->insertGetId([
                        'tenant_id' => $tenantId,
                        'verification_run_id' => $runId,
                        'rule_parameter_id' => $parameterId,
                        'rule_configuration_id' => $configurationId,
                        'applicable' => $parameter['status'] !== 'NOT_APPLICABLE',
                        'severity' => $parameter['severity'],
                        'result_status' => $parameter['status'],
                        'reason_code' => $parameter['reasonCode'],
                        'human_reason' => $parameter['reason'],
                        'source_reference' => $parameter['code'],
                        'executed_at' => now(),
                        'created_at' => now(),
                    ]);

                    DB::table('verification_source_values')->insert([
                        'tenant_id' => $tenantId,
                        'verification_parameter_result_id' => $parameterResultId,
                        'source_kind' => 'NORMALIZED_EVIDENCE',
                        'source_value_encrypted' => $parameter['source'] === null ? null : bin2hex(json_encode($parameter['source'], JSON_UNESCAPED_SLASHES)),
                        'normalized_value' => $parameter['normalised'] === null ? null : json_encode($parameter['normalised'], JSON_UNESCAPED_SLASHES),
                        'comparison_value' => $parameter['comparison'] === null ? null : json_encode($parameter['comparison'], JSON_UNESCAPED_SLASHES),
                        'source_reference' => $parameter['code'],
                        'executed_at' => now(),
                        'created_at' => now(),
                    ]);
                }

                return $runId;
            }, 3);

            $finalStatus = $this->decision->decide($tenantId, $requestId, $runId, $ruleEvaluation['parameters']);

            if ($finalStatus === VerificationStatus::REJECTED->value) {
                $this->ledgerService->release($tenantId, $requestId, 'Rejected verification');
            }

            if ($finalStatus === VerificationStatus::PENDING_MANUAL_VERIFICATION->value) {
                DB::table('manual_verification_cases')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'verification_request_id' => $requestId,
                    'verification_run_id' => $runId,
                    'case_type' => 'BRE_REVIEW',
                    'status' => 'PENDING_MANUAL_VERIFICATION',
                    'priority' => 'NORMAL',
                    'opened_at' => now(),
                    'opened_reason' => 'Deterministic BRE requires manual verification',
                    'first_pair_requires_checker' => $this->isFirstRelationshipRequest($tenantId, $requestId, $request),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->queueWebhook($tenantId, $requestId, $correlationId, $finalStatus);

            return $finalStatus;
        } catch (RuntimeException $exception) {
            $this->systemFailure($tenantId, $requestId, $correlationId, $exception->getMessage());
            throw $exception;
        } catch (\Throwable $exception) {
            $this->systemFailure($tenantId, $requestId, $correlationId, $exception::class);
            throw $exception;
        }
    }

    private function extractInvoice(int $tenantId, object $document, string $correlationId): array
    {
        $result = $this->invoiceOcr->extract($document->s3_bucket, $document->s3_key, $document->sha256_checksum, $correlationId);
        $this->storeExtraction($tenantId, $document->document_id, 'INVOICE', $result, $correlationId);

        return $result;
    }

    private function extractLedger(int $tenantId, object $document, string $correlationId): array
    {
        $result = $this->ledgerOcr->extract($document->s3_bucket, $document->s3_key, $document->sha256_checksum, $correlationId);
        $this->storeExtraction($tenantId, $document->document_id, 'LEDGER', $result, $correlationId);

        return $result;
    }

    private function extractEWayBill(int $tenantId, object $document, string $correlationId): array
    {
        $result = $this->ewayOcr->extract($document->s3_bucket, $document->s3_key, $document->sha256_checksum, $correlationId);
        $this->storeExtraction($tenantId, $document->document_id, 'EWAY_BILL', $result, $correlationId);

        return $result;
    }

    private function storeExtraction(int $tenantId, int $documentId, string $jobType, array $result, string $correlationId): void
    {
        DB::transaction(function () use ($tenantId, $documentId, $jobType, $result, $correlationId) {
            $providerId = DB::table('ocr_providers')->where('code', 'TEST_ADAPTER')->value('id');
            if (! $providerId) {
                $providerId = DB::table('ocr_providers')->insertGetId(['code' => 'TEST_ADAPTER', 'name' => 'Test/Contract Adapter', 'status' => 'ACTIVE', 'supported_document_types_json' => json_encode([$jobType]), 'created_at' => now(), 'updated_at' => now()]);
            }

            $jobId = DB::table('document_ocr_jobs')->insertGetId([
                'tenant_id' => $tenantId,
                'document_id' => $documentId,
                'ocr_provider_id' => $providerId,
                'job_type' => $jobType,
                'status' => 'COMPLETED',
                'attempt_count' => 1,
                'completed_at' => now(),
                'correlation_id' => $correlationId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $extractionId = DB::table('ocr_extraction_results')->insertGetId([
                'tenant_id' => $tenantId,
                'document_id' => $documentId,
                'document_ocr_job_id' => $jobId,
                'ocr_provider_id' => $providerId,
                'status' => 'COMPLETED',
                'confidence_score' => $result['confidence'] ?? null,
                'raw_response_json' => json_encode($result, JSON_UNESCAPED_SLASHES),
                'normalized_payload_json' => json_encode($result, JSON_UNESCAPED_SLASHES),
                'checksum' => hash('sha256', json_encode($result, JSON_UNESCAPED_SLASHES)),
                'executed_at' => now(),
                'created_at' => now(),
            ]);

            foreach ($result as $field => $value) {
                if (is_array($value) || is_object($value)) {
                    continue;
                }
                DB::table('ocr_extracted_fields')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'ocr_extraction_result_id' => $extractionId,
                    'field_name' => $field,
                    'raw_value_encrypted' => is_scalar($value) ? bin2hex((string) $value) : null,
                    'normalized_value' => is_scalar($value) ? (string) $value : null,
                    'confidence' => $result['confidence'] ?? null,
                    'source_type' => 'OCR',
                    'created_at' => now(),
                ]);
            }
        }, 3);
    }

    private function ledgerFromRow(?object $ledger): ?array
    {
        if (! $ledger) {
            return null;
        }
        $rows = DB::table('ledger_rows')->where('ledger_id', $ledger->id)->get()->map(fn ($row) => [
            'invoice_number' => $row->invoice_number_encrypted ? hex2bin($row->invoice_number_encrypted) : null,
            'invoice_amount' => $row->invoice_amount,
            'paid_amount' => $row->paid_amount,
            'outstanding_amount' => $row->outstanding_amount,
        ])->all();

        return ['closing_balance' => $ledger->closing_balance, 'rows' => $rows];
    }

    private function decodeHashReference(object $request): ?string
    {
        // Invoice number hash is intentionally not reversible; LMS payload remains the source snapshot.
        $payload = json_decode((string) $request->e_invoice_payload_json, true);

        return is_array($payload) ? ($payload['invoiceNumber'] ?? null) : null;
    }

    private function transition(int $tenantId, int $requestId, string $from, string $to, string $correlationId): void
    {
        if (! VerificationStatus::transitionAllowed($from, $to)) {
            throw new RuntimeException("Invalid verification status transition: {$from} -> {$to}");
        }
        DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->update(['status' => $to, 'processed_at' => now(), 'updated_at' => now()]);
        DB::table('verification_status_histories')->insert([
            'tenant_id' => $tenantId,
            'verification_request_id' => $requestId,
            'from_status' => $from,
            'to_status' => $to,
            'transition_reason' => 'Verification pipeline progress',
            'correlation_id' => $correlationId,
            'transitioned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function systemFailure(int $tenantId, int $requestId, string $correlationId, string $message): void
    {
        DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->update([
            'status' => VerificationStatus::SYSTEM_FAILED->value,
            'failure_code' => 'SYSTEM_FAILURE',
            'failure_message' => $message,
            'processed_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('verification_status_histories')->insert([
            'tenant_id' => $tenantId,
            'verification_request_id' => $requestId,
            'from_status' => 'PROCESSING',
            'to_status' => VerificationStatus::SYSTEM_FAILED->value,
            'transition_reason' => 'Controlled system failure',
            'correlation_id' => $correlationId,
            'metadata_json' => json_encode(['error_type' => 'SYSTEM_FAILURE']),
            'transitioned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function isFirstRelationshipRequest(int $tenantId, int $requestId, object $request): bool
    {
        if (! $request->relationship_id) {
            return false;
        }
        $count = DB::table('verification_requests')->where('tenant_id', $tenantId)->where('relationship_id', $request->relationship_id)->count();

        return $count === 1;
    }

    private function queueWebhook(int $tenantId, int $requestId, string $correlationId, string $status): void
    {
        $eventId = (string) Str::uuid();
        $deliveryId = DB::table('verification_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenantId,
            'verification_request_id' => $requestId,
            'event_id' => $eventId,
            'payload_hash' => hash('sha256', json_encode(['requestId' => $requestId, 'status' => $status])),
            'payload_json' => json_encode(['requestId' => $requestId, 'status' => $status, 'correlationId' => $correlationId]),
            'status' => 'QUEUED',
            'attempt_count' => 0,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DeliverVerificationWebhookJob::dispatch($tenantId, $deliveryId, $correlationId);
    }
}
