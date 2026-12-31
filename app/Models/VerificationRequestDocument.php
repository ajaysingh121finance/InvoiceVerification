<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationRequestDocument extends Model
{
    protected $fillable = ['tenant_id', 'verification_request_id', 'document_id', 'document_role', 'is_mandatory', 'received_at'];

    protected function casts(): array
    {
        return ['is_mandatory' => 'boolean', 'received_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(VerificationRequest::class, 'verification_request_id');
    }
}
