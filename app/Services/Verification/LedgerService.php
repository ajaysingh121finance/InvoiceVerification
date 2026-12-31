<?php

declare(strict_types=1);

namespace App\Services\Verification;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class LedgerService
{
    public function resolveAndReserve(int $tenantId, int $requestId, int $relationshipId, ?int $ledgerDocumentId, string $correlationId, float $invoiceAmount): array
    {
        return DB::transaction(function () use ($tenantId, $requestId, $relationshipId, $ledgerDocumentId, $invoiceAmount) {
            DB::table('customer_buyer_relationships')->where('tenant_id', $tenantId)->where('id', $relationshipId)->lockForUpdate()->first();

            $ledger = null;
            if ($ledgerDocumentId) {
                $ledger = DB::table('ledgers')->where('tenant_id', $tenantId)->where('document_id', $ledgerDocumentId)->first();
            }

            if (! $ledger) {
                $ledger = DB::table('ledgers')
                    ->where('tenant_id', $tenantId)
                    ->where('relationship_id', $relationshipId)
                    ->whereNotNull('latest_for_relationship_at')
                    ->whereNull('superseded_at')
                    ->orderByDesc('received_at')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $ledger) {
                return ['ledger' => null, 'reservation' => null, 'status' => 'UNABLE_TO_VERIFY'];
            }

            $ledgerRow = DB::table('ledgers')->where('tenant_id', $tenantId)->where('id', $ledger->id)->lockForUpdate()->first();
            if (! $ledgerRow) {
                throw new RuntimeException('Ledger disappeared during reservation');
            }

            DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->update([
                'ledger_id' => $ledger->id,
                'selected_ledger_at' => now(),
                'updated_at' => now(),
            ]);

            $available = $ledgerRow->available_balance === null ? null : (float) $ledgerRow->available_balance;
            if ($available !== null && $available + 0.0001 < $invoiceAmount) {
                return ['ledger' => $ledgerRow, 'reservation' => null, 'status' => 'FAIL'];
            }

            if ($available === null) {
                return ['ledger' => $ledgerRow, 'reservation' => null, 'status' => 'UNABLE_TO_VERIFY'];
            }

            $exists = DB::table('ledger_balance_reservations')
                ->where('tenant_id', $tenantId)
                ->where('ledger_id', $ledger->id)
                ->where('verification_request_id', $requestId)
                ->first();

            if (! $exists) {
                DB::table('ledger_balance_reservations')->insert([
                    'tenant_id' => $tenantId,
                    'ledger_id' => $ledger->id,
                    'relationship_id' => $relationshipId,
                    'verification_request_id' => $requestId,
                    'reserved_amount' => number_format($invoiceAmount, 4, '.', ''),
                    'currency' => $ledgerRow->currency,
                    'status' => 'ACTIVE',
                    'reserved_at' => now(),
                    'reservation_version' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('ledgers')->where('tenant_id', $tenantId)->where('id', $ledger->id)->update([
                    'available_balance' => number_format($available - $invoiceAmount, 4, '.', ''),
                    'updated_at' => now(),
                ]);
            }

            return ['ledger' => $ledgerRow, 'reservation' => 'ACTIVE', 'status' => 'PASS'];
        }, 3);
    }

    public function release(int $tenantId, int $requestId, string $reason): void
    {
        DB::transaction(function () use ($tenantId, $requestId, $reason) {
            $reservations = DB::table('ledger_balance_reservations')
                ->where('tenant_id', $tenantId)
                ->where('verification_request_id', $requestId)
                ->where('status', 'ACTIVE')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                DB::table('ledger_balance_reservations')->where('id', $reservation->id)->update([
                    'status' => 'RELEASED',
                    'released_at' => now(),
                    'release_reason' => $reason,
                    'updated_at' => now(),
                ]);

                DB::table('ledgers')->where('tenant_id', $tenantId)->where('id', $reservation->ledger_id)->increment('available_balance', (float) $reservation->reserved_amount);
            }
        }, 3);
    }
}
