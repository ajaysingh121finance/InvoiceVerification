<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationStatusHistory extends Model
{
    protected $fillable = ['tenant_id', 'verification_request_id', 'from_status', 'to_status', 'transition_reason', 'acted_by_user_id', 'acted_by_service', 'correlation_id', 'metadata_json', 'transitioned_at'];

    protected function casts(): array
    {
        return ['metadata_json' => 'array', 'transitioned_at' => 'datetime'];
    }
}
