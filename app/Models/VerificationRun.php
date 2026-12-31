<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationRun extends Model
{
    protected $fillable = ['tenant_id', 'verification_request_id', 'attempt_number', 'rule_set_version_id', 'ledger_id', 'status', 'overall_result', 'started_at', 'completed_at', 'source_snapshot_hash', 'rule_snapshot_hash', 'correlation_id', 'triggered_by'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function parameterResults(): HasMany
    {
        return $this->hasMany(VerificationParameterResult::class, 'verification_run_id');
    }
}
