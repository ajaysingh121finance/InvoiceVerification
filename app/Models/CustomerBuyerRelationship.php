<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerBuyerRelationship extends Model
{
    use HasFactory;

    protected $table = 'customer_buyer_relationships';

    protected $fillable = [
        'tenant_id', 'seller_customer_id', 'buyer_customer_id', 'relationship_key_hash',
        'status', 'first_request_at', 'checker_required_until',
    ];

    protected function casts(): array
    {
        return [
            'first_request_at' => 'datetime',
            'checker_required_until' => 'datetime',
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
}
