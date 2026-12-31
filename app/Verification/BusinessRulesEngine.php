<?php

declare(strict_types=1);

namespace App\Verification;

use App\Services\Verification\NormalisationService;
use Illuminate\Support\Facades\DB;

class BusinessRulesEngine
{
    public function __construct(private readonly NormalisationService $normaliser) {}

    public function execute(int $tenantId, int $requestId, array $evidence): array
    {
        $request = DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->firstOrFail();
        $ruleSetVersionId = $this->ensureRuleSetVersion($tenantId, $request);

        $parameters = $this->parameterDefinitions();
        $results = [];

        foreach ($parameters as $code => $definition) {
            $applicable = $this->isApplicable($code, $request, $evidence, $definition);
            if (! $applicable) {
                $results[] = $this->parameterResult($code, 'NOT_APPLICABLE', 'INFO', 'RULE_NOT_APPLICABLE', 'The parameter is not applicable to this invoice or document combination.', null, null, null, $ruleSetVersionId);

                continue;
            }

            $result = $this->evaluate($code, $request, $evidence, $definition);
            $results[] = $this->parameterResult(
                $code,
                $result['status'],
                $definition['severity'],
                $result['reasonCode'],
                $result['reason'],
                $result['source'],
                $result['normalised'],
                $result['comparison'],
                $ruleSetVersionId,
            );
        }

        return ['rule_set_version_id' => $ruleSetVersionId, 'parameters' => $results];
    }

    private function isApplicable(string $code, object $request, array $evidence, array $definition): bool
    {
        $invoiceType = strtoupper((string) ($request->invoice_type ?? 'GOODS'));
        $goodsOnly = in_array($code, ['DOCUMENT_TYPE', 'HSN_MATCH', 'IRN_VALIDITY', 'EWAY_BILL_TYPE', 'VEHICLE_NUMBER_MATCH'], true);

        if (in_array($code, ['EWAY_BILL_TYPE', 'VEHICLE_NUMBER_MATCH'], true) && ! isset($evidence['eway']) && ! isset($evidence['eway_payload'])) {
            return false;
        }

        if ($goodsOnly && in_array($code, ['DOCUMENT_TYPE', 'HSN_MATCH', 'IRN_VALIDITY'], true) && $invoiceType === 'SERVICES') {
            return $code === 'DOCUMENT_TYPE';
        }

        if (str_starts_with($code, 'LEDGER_') && ! isset($evidence['ledger'])) {
            return false;
        }

        return true;
    }

    private function evaluate(string $code, object $request, array $evidence, array $definition): array
    {
        $invoice = $evidence['invoice'] ?? [];
        $ledger = $evidence['ledger'] ?? [];
        $eway = $evidence['eway'] ?? [];
        $gstSeller = $evidence['gst_seller'] ?? null;
        $gstBuyer = $evidence['gst_buyer'] ?? null;
        $vahan = $evidence['vahan'] ?? null;

        $pairs = match ($code) {
            'DOCUMENT_TYPE' => $this->compareValue($invoice['document_type'] ?? null, $request->invoice_type ?? 'GOODS', 'exact'),
            'INVOICE_NUMBER_MATCH' => $this->compareValue($this->normaliser->invoiceNumber($invoice['invoice_number'] ?? null), $this->normaliser->invoiceNumber($evidence['submitted_invoice_number'] ?? $request->invoice_number_encrypted), 'exact'),
            'INVOICE_DATE_MATCH' => $this->compareValue($this->normaliser->date($invoice['invoice_date'] ?? null), $this->normaliser->date($request->invoice_date), 'exact'),
            'INVOICE_AMOUNT_MATCH' => $this->compareAmount($invoice['invoice_amount'] ?? null, $request->invoice_amount, 0.0025),
            'SELLER_GSTN_MATCH' => $this->compareValue($this->normaliser->gstin($invoice['seller_gstin'] ?? null), $this->normaliser->gstin($evidence['seller_gstin'] ?? null), 'exact'),
            'BUYER_GSTN_MATCH' => $this->compareValue($this->normaliser->gstin($invoice['buyer_gstin'] ?? null), $this->normaliser->gstin($evidence['buyer_gstin'] ?? null), 'exact'),
            'PLACE_OF_DELIVERY_MATCH' => $this->compareValue($invoice['place_of_delivery'] ?? null, $evidence['place_of_delivery'] ?? null, 'name'),
            'SELLER_PAN_GSTIN_MATCH' => $this->comparePanGstin($invoice['seller_pan'] ?? null, $invoice['seller_gstin'] ?? null),
            'BUYER_PAN_GSTIN_MATCH' => $this->comparePanGstin($invoice['buyer_pan'] ?? null, $invoice['buyer_gstin'] ?? null),
            'EWAY_BILL_TYPE' => $this->compareValue(strtoupper((string) ($eway['bill_type'] ?? '')), in_array(strtoupper((string) $request->invoice_type), ['GOODS', 'GOODS_AND_SERVICES'], true) ? 'REGULAR' : 'N_A', 'exact'),
            'INVOICE_NUMBER_AVAILABLE_IN_LEDGER' => $this->compareLedgerNumber($ledger, $evidence['submitted_invoice_number'] ?? $request->invoice_number_encrypted),
            'INVOICE_AMOUNT_AS_PER_LEDGER' => $this->compareLedgerAmount($ledger, $invoice, $request),
            'INVOICE_UNPAID' => $this->invoiceUnpaid($ledger, $evidence['submitted_invoice_number'] ?? $request->invoice_number_encrypted),
            'LEDGER_NAME_MATCH' => $this->compareValue($this->normaliser->name($ledger['seller_name'] ?? null), $this->normaliser->name($invoice['seller_name'] ?? null), 'name'),
            'VEHICLE_NUMBER_MATCH' => $this->compareValue($this->normaliser->vehicleNumber($invoice['vehicle_number'] ?? null), $this->normaliser->vehicleNumber($eway['vehicle_number'] ?? null), 'exact'),
            'SELLER_GSTN_ACTIVE' => $this->registryStatus($gstSeller),
            'BUYER_GSTN_ACTIVE' => $this->registryStatus($gstBuyer),
            'VEHICLE_VALIDITY' => $this->registryStatus($vahan),
            'HSN_MATCH' => $this->compareValue($this->normaliser->hsn($invoice['hsn'] ?? null), $this->normaliser->hsn($evidence['product_hsn'] ?? null), 'exact'),
            'IRN_VALIDITY' => $this->irnValidity($invoice),
            default => $this->unable('Unknown parameter'),
        };

        return $pairs;
    }

    private function parameterResult(string $code, string $status, string $severity, string $reasonCode, string $reason, mixed $source, mixed $normalised, mixed $comparison, int $ruleSetVersionId): array
    {
        return compact('code', 'status', 'severity', 'reasonCode', 'reason', 'source', 'normalised', 'comparison', 'ruleSetVersionId') + ['executedAt' => now()->toIso8601String()];
    }

    private function compareValue(mixed $left, mixed $right, string $type): array
    {
        if ($left === null || $right === null) {
            return $this->unable('Required source value is missing');
        }
        $matched = $type === 'name'
            ? $this->normaliser->nameSimilarity((string) $left, (string) $right) >= 85
            : (string) $left === (string) $right;

        return $matched
            ? ['status' => 'PASS', 'reasonCode' => 'VALUES_MATCH', 'reason' => 'Values match after deterministic normalisation.', 'source' => [$left, $right], 'normalised' => [(string) $left, (string) $right], 'comparison' => 'equal']
            : ['status' => 'FAIL', 'reasonCode' => 'VALUES_MISMATCH', 'reason' => 'Normalised values do not match.', 'source' => [$left, $right], 'normalised' => [(string) $left, (string) $right], 'comparison' => 'not_equal'];
    }

    private function compareAmount(mixed $invoiceAmount, mixed $submittedAmount, float $tolerance): array
    {
        $left = $this->normaliser->amount($invoiceAmount);
        $right = $this->normaliser->amount($submittedAmount);
        if ($left === null || $right === null) {
            return $this->unable('Invoice amount is missing or invalid');
        }
        $difference = abs((float) $left - (float) $right);
        $allowed = abs((float) $right) * $tolerance;
        $matched = $difference <= $allowed;

        return $matched
            ? ['status' => 'PASS', 'reasonCode' => 'AMOUNT_MATCH', 'reason' => 'Amount is within the configured tolerance.', 'source' => [$invoiceAmount, $submittedAmount], 'normalised' => [$left, $right], 'comparison' => ['difference' => number_format($difference, 4, '.', ''), 'tolerance' => number_format($allowed, 4, '.', '')]]
            : ['status' => 'FAIL', 'reasonCode' => 'AMOUNT_MISMATCH', 'reason' => 'Amount exceeds the configured tolerance.', 'source' => [$invoiceAmount, $submittedAmount], 'normalised' => [$left, $right], 'comparison' => ['difference' => number_format($difference, 4, '.', ''), 'tolerance' => number_format($allowed, 4, '.', '')]];
    }

    private function comparePanGstin(mixed $pan, mixed $gstin): array
    {
        $normalPan = $this->normaliser->pan($pan);
        $normalGstin = $this->normaliser->gstin($gstin);
        if ($normalPan === null || $normalGstin === null) {
            return $this->unable('PAN or GSTIN is missing or invalid');
        }
        $gstPan = substr($normalGstin, 2, 10);

        return $normalPan === $gstPan
            ? ['status' => 'PASS', 'reasonCode' => 'PAN_GSTIN_MATCH', 'reason' => 'PAN matches the GSTIN embedded PAN.', 'source' => [$pan, $gstin], 'normalised' => [$normalPan, $normalGstin], 'comparison' => 'equal']
            : ['status' => 'FAIL', 'reasonCode' => 'PAN_GSTIN_MISMATCH', 'reason' => 'PAN does not match the GSTIN embedded PAN.', 'source' => [$pan, $gstin], 'normalised' => [$normalPan, $normalGstin], 'comparison' => 'not_equal'];
    }

    private function compareLedgerNumber(array $ledger, mixed $invoiceNumber): array
    {
        $rows = $ledger['rows'] ?? [];
        $expected = $this->normaliser->invoiceNumber($invoiceNumber);
        if ($expected === null) {
            return $this->unable('Invoice number is missing');
        }
        foreach ($rows as $row) {
            if ($this->normaliser->invoiceNumber($row['invoice_number'] ?? null) === $expected) {
                return ['status' => 'PASS', 'reasonCode' => 'LEDGER_NUMBER_MATCH', 'reason' => 'Invoice number exists in the ledger.', 'source' => [$invoiceNumber, $row['invoice_number']], 'normalised' => [$expected, $this->normaliser->invoiceNumber($row['invoice_number'])], 'comparison' => 'equal'];
            }
        }

        return ['status' => 'FAIL', 'reasonCode' => 'LEDGER_NUMBER_NOT_FOUND', 'reason' => 'Invoice number is not available in the ledger.', 'source' => [$invoiceNumber, $rows], 'normalised' => [$expected, array_column($rows, 'invoice_number')], 'comparison' => 'not_found'];
    }

    private function compareLedgerAmount(array $ledger, array $invoice, object $request): array
    {
        $rows = $ledger['rows'] ?? [];
        $invoiceAmount = $this->normaliser->amount($invoice['invoice_amount'] ?? $request->invoice_amount);
        if ($invoiceAmount === null) {
            return $this->unable('Invoice amount is missing');
        }
        foreach ($rows as $row) {
            $ledgerAmount = $this->normaliser->amount($row['invoice_amount'] ?? null);
            if ($ledgerAmount !== null && abs((float) $invoiceAmount - (float) $ledgerAmount) <= abs((float) $ledgerAmount) * 0.0025) {
                return ['status' => 'PASS', 'reasonCode' => 'LEDGER_AMOUNT_MATCH', 'reason' => 'Invoice amount matches ledger evidence within tolerance.', 'source' => [$invoiceAmount, $ledgerAmount], 'normalised' => [$invoiceAmount, $ledgerAmount], 'comparison' => 'within_tolerance'];
            }
        }

        return ['status' => 'FAIL', 'reasonCode' => 'LEDGER_AMOUNT_MISMATCH', 'reason' => 'Invoice amount does not match ledger evidence.', 'source' => [$invoiceAmount, array_column($rows, 'invoice_amount')], 'normalised' => [$invoiceAmount, array_column($rows, 'invoice_amount')], 'comparison' => 'not_equal'];
    }

    private function invoiceUnpaid(array $ledger, mixed $invoiceNumber): array
    {
        $rows = $ledger['rows'] ?? [];
        $expected = $this->normaliser->invoiceNumber($invoiceNumber);
        foreach ($rows as $row) {
            if ($this->normaliser->invoiceNumber($row['invoice_number'] ?? null) === $expected) {
                $paid = (float) ($row['paid_amount'] ?? 0);
                $outstanding = (float) ($row['outstanding_amount'] ?? 0);

                return $paid <= 0.0001 && $outstanding > 0.0001
                    ? ['status' => 'PASS', 'reasonCode' => 'INVOICE_UNPAID', 'reason' => 'Ledger evidence shows no payment and outstanding balance.', 'source' => [$row], 'normalised' => ['paid_amount' => $paid, 'outstanding_amount' => $outstanding], 'comparison' => 'unpaid']
                    : ['status' => 'FAIL', 'reasonCode' => 'INVOICE_PAID_OR_PART_PAID', 'reason' => 'Ledger evidence indicates paid or partially paid status.', 'source' => [$row], 'normalised' => ['paid_amount' => $paid, 'outstanding_amount' => $outstanding], 'comparison' => 'not_unpaid'];
            }
        }

        return $this->unable('Invoice row unavailable in ledger');
    }

    private function registryStatus(?array $registry): array
    {
        if ($registry === null) {
            return $this->unable('Registry evidence is missing');
        }
        $status = strtoupper((string) ($registry['status'] ?? 'UNABLE_TO_VERIFY'));
        if ($status === 'ACTIVE' || $status === 'VALID') {
            return ['status' => 'PASS', 'reasonCode' => 'REGISTRY_ACTIVE', 'reason' => 'Registry confirms the entity/vehicle is active or valid.', 'source' => [$registry], 'normalised' => ['status' => $status], 'comparison' => 'active'];
        }
        if (in_array($status, ['INACTIVE', 'INVALID', 'CANCELLED', 'EXPIRED'], true)) {
            return ['status' => 'FAIL', 'reasonCode' => 'REGISTRY_INACTIVE', 'reason' => 'Confirmed registry information is inactive or invalid.', 'source' => [$registry], 'normalised' => ['status' => $status], 'comparison' => 'inactive'];
        }

        return $this->unable('Registry status could not be verified');
    }

    private function irnValidity(array $invoice): array
    {
        $irn = trim((string) ($invoice['irn'] ?? ''));
        if ($irn === '') {
            return $this->unable('IRN is missing');
        }

        return preg_match('/^[A-Za-z0-9_-]{20,}$/', $irn) === 1
            ? ['status' => 'PASS', 'reasonCode' => 'IRN_FORMAT_VALID', 'reason' => 'IRN is present in a syntactically valid format.', 'source' => [$irn], 'normalised' => [$irn], 'comparison' => 'format_valid']
            : ['status' => 'FAIL', 'reasonCode' => 'IRN_FORMAT_INVALID', 'reason' => 'IRN is malformed.', 'source' => [$irn], 'normalised' => [$irn], 'comparison' => 'format_invalid'];
    }

    private function unable(string $reason): array
    {
        return ['status' => 'UNABLE_TO_VERIFY', 'reasonCode' => 'UNABLE_TO_VERIFY', 'reason' => $reason, 'source' => null, 'normalised' => null, 'comparison' => null];
    }

    private function parameterDefinitions(): array
    {
        return [
            'DOCUMENT_TYPE' => ['severity' => 'HARD_STOP'], 'INVOICE_NUMBER_MATCH' => ['severity' => 'HARD_STOP'],
            'INVOICE_DATE_MATCH' => ['severity' => 'HARD_STOP'], 'INVOICE_AMOUNT_MATCH' => ['severity' => 'HARD_STOP'],
            'SELLER_GSTN_MATCH' => ['severity' => 'HARD_STOP'], 'BUYER_GSTN_MATCH' => ['severity' => 'HARD_STOP'],
            'PLACE_OF_DELIVERY_MATCH' => ['severity' => 'REVIEW'], 'SELLER_PAN_GSTIN_MATCH' => ['severity' => 'HARD_STOP'],
            'BUYER_PAN_GSTIN_MATCH' => ['severity' => 'HARD_STOP'], 'EWAY_BILL_TYPE' => ['severity' => 'REVIEW'],
            'INVOICE_NUMBER_AVAILABLE_IN_LEDGER' => ['severity' => 'HARD_STOP'], 'INVOICE_AMOUNT_AS_PER_LEDGER' => ['severity' => 'HARD_STOP'],
            'INVOICE_UNPAID' => ['severity' => 'HARD_STOP'], 'LEDGER_NAME_MATCH' => ['severity' => 'REVIEW'],
            'VEHICLE_NUMBER_MATCH' => ['severity' => 'REVIEW'], 'SELLER_GSTN_ACTIVE' => ['severity' => 'HARD_STOP'],
            'BUYER_GSTN_ACTIVE' => ['severity' => 'HARD_STOP'], 'VEHICLE_VALIDITY' => ['severity' => 'REVIEW'],
            'HSN_MATCH' => ['severity' => 'INFO'], 'IRN_VALIDITY' => ['severity' => 'HARD_STOP'],
        ];
    }

    private function ensureRuleSetVersion(int $tenantId, object $request): int
    {
        $ruleSet = DB::table('rule_sets')->where('tenant_id', $tenantId)->where('code', 'DEFAULT_INVOICE_VERIFICATION')->first();
        if (! $ruleSet) {
            $ruleSetId = DB::table('rule_sets')->insertGetId(['tenant_id' => $tenantId, 'code' => 'DEFAULT_INVOICE_VERIFICATION', 'name' => 'Default Invoice Verification', 'scope_type' => 'TENANT', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $ruleSetId = $ruleSet->id;
        }

        $version = DB::table('rule_set_versions')->where('tenant_id', $tenantId)->where('rule_set_id', $ruleSetId)->where('status', 'PUBLISHED')->orderByDesc('version_number')->first();
        if ($version) {
            return (int) $version->id;
        }

        $snapshot = json_encode(['parameters' => $this->parameterDefinitions(), 'version' => 1]);
        $versionId = DB::table('rule_set_versions')->insertGetId([
            'tenant_id' => $tenantId,
            'rule_set_id' => $ruleSetId,
            'version_number' => 1,
            'status' => 'PUBLISHED',
            'effective_at' => now()->subMinute(),
            'published_at' => now(),
            'immutable_payload_hash' => hash('sha256', $snapshot),
            'configuration_snapshot_json' => $snapshot,
            'created_at' => now(),
        ]);

        foreach ($this->parameterDefinitions() as $code => $definition) {
            $parameterId = DB::table('rule_parameters')->where('code', $code)->value('id');
            if (! $parameterId) {
                $parameterId = DB::table('rule_parameters')->insertGetId(['code' => $code, 'name' => str_replace('_', ' ', ucfirst(strtolower($code))), 'data_type' => 'STRING', 'hard_stop_default' => $definition['severity'] === 'HARD_STOP', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
            }
            $checkTypeId = DB::table('rule_check_types')->where('code', 'EXACT_MATCH')->value('id');
            if (! $checkTypeId) {
                $checkTypeId = DB::table('rule_check_types')->insertGetId(['code' => 'EXACT_MATCH', 'name' => 'Exact Match', 'implementation_key' => 'exact_match', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('rule_configurations')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'rule_set_version_id' => $versionId,
                'rule_parameter_id' => $parameterId,
                'rule_check_type_id' => $checkTypeId,
                'enabled' => true,
                'severity' => $definition['severity'],
                'tolerance' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $versionId;
    }
}
