<?php

declare(strict_types=1);

namespace App\Verification;

use App\Enums\VerificationStatus;
use Illuminate\Support\Facades\DB;

class DecisionEngine
{
    public function decide(int $tenantId, int $requestId, int $runId, array $parameterResults): string
    {
        $confirmedRegistryRejection = false;
        $hardStopFailure = false;
        $reviewFailure = false;

        foreach ($parameterResults as $parameter) {
            if ($parameter['status'] === 'FAIL' || $parameter['status'] === 'UNABLE_TO_VERIFY') {
                if ($parameter['severity'] === 'HARD_STOP') {
                    $hardStopFailure = true;
                    if ($parameter['status'] === 'FAIL' && in_array($parameter['reasonCode'], ['REGISTRY_INACTIVE'], true)) {
                        $confirmedRegistryRejection = true;
                    }
                } elseif ($parameter['severity'] === 'REVIEW') {
                    $reviewFailure = true;
                }
            }
        }

        $overall = $confirmedRegistryRejection
            ? VerificationStatus::REJECTED->value
            : (($hardStopFailure || $reviewFailure) ? VerificationStatus::PENDING_MANUAL_VERIFICATION->value : VerificationStatus::STP_VERIFIED->value);

        $reasonCodes = array_values(array_unique(array_map(fn (array $item) => $item['reasonCode'], array_filter($parameterResults, fn (array $item) => $item['status'] !== 'PASS'))));

        DB::table('verification_decision_logs')->insert([
            'tenant_id' => $tenantId,
            'verification_run_id' => $runId,
            'decision' => $overall,
            'reason_codes_json' => json_encode($reasonCodes),
            'hard_stop_triggered' => $hardStopFailure,
            'manual_review_required' => ($hardStopFailure && ! $confirmedRegistryRejection) || $reviewFailure,
            'information_only_failures_json' => json_encode(array_values(array_filter($parameterResults, fn (array $item) => $item['severity'] === 'INFO' && $item['status'] !== 'PASS'))),
            'evidence_snapshot_hash' => hash('sha256', json_encode($parameterResults, JSON_UNESCAPED_SLASHES)),
            'logged_at' => now(),
            'created_at' => now(),
        ]);

        DB::table('verification_runs')->where('tenant_id', $tenantId)->where('id', $runId)->update([
            'status' => 'COMPLETED',
            'overall_result' => $overall,
            'completed_at' => now(),
        ]);

        DB::table('verification_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->update([
            'status' => $overall,
            'finalized_at' => $overall === VerificationStatus::STP_VERIFIED->value || $overall === VerificationStatus::REJECTED->value ? now() : null,
            'processed_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('verification_status_histories')->insert([
            'tenant_id' => $tenantId,
            'verification_request_id' => $requestId,
            'from_status' => 'BRE_PROCESSING',
            'to_status' => $overall,
            'transition_reason' => 'Deterministic verification decision',
            'correlation_id' => (string) DB::table('verification_runs')->where('id', $runId)->value('correlation_id'),
            'metadata_json' => json_encode(['hard_stop_triggered' => $hardStopFailure, 'review_failure' => $reviewFailure]),
            'transitioned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $overall;
    }

    private function hasHardStopUnable(array $parameterResults): bool
    {
        foreach ($parameterResults as $parameter) {
            if ($parameter['severity'] === 'HARD_STOP' && $parameter['status'] === 'UNABLE_TO_VERIFY') {
                return true;
            }
        }

        return false;
    }
}
