<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationParameterResult extends Model
{
    protected $fillable = ['tenant_id', 'verification_run_id', 'rule_parameter_id', 'rule_configuration_id', 'applicable', 'severity', 'result_status', 'reason_code', 'human_reason', 'source_reference', 'executed_at'];

    protected function casts(): array
    {
        return ['applicable' => 'boolean', 'executed_at' => 'datetime'];
    }
}
