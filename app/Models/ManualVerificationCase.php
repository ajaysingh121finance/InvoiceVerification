<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualVerificationCase extends Model
{
    protected $fillable = ['tenant_id', 'verification_request_id', 'verification_run_id', 'case_type', 'status', 'priority', 'opened_at', 'opened_reason', 'closed_at', 'first_pair_requires_checker'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'first_pair_requires_checker' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(VerificationRequest::class, 'verification_request_id');
    }
}
