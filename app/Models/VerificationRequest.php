<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'public_id', 'integration_id', 'lms_request_id', 'seller_customer_id',
        'buyer_customer_id', 'relationship_id', 'ledger_id', 'rule_set_version_id', 'invoice_number_encrypted',
        'invoice_number_hash', 'invoice_date', 'invoice_amount', 'receivable_amount', 'currency',
        'invoice_type', 'product_type', 'status', 'correlation_id', 'received_at', 'acknowledged_at',
        'processed_at', 'finalized_at', 'withdrawn_at', 'failure_code', 'failure_message',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'invoice_amount' => 'decimal:4',
            'receivable_amount' => 'decimal:4',
            'received_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'processed_at' => 'datetime',
            'finalized_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'seller_customer_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'buyer_customer_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationRequestDocument::class, 'verification_request_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(VerificationStatusHistory::class, 'verification_request_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(VerificationRun::class, 'verification_request_id');
    }
}
