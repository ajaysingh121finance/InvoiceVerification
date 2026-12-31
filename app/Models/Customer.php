<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'public_id', 'party_type', 'display_name', 'normalized_name',
        'name_hash', 'pan_encrypted', 'status', 'source', 'metadata_json',
    ];

    protected function casts(): array
    {
        return ['metadata_json' => 'array'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function gstins(): HasMany
    {
        return $this->hasMany(CustomerGstin::class);
    }

    public function soldRelationships(): HasMany
    {
        return $this->hasMany(CustomerBuyerRelationship::class, 'seller_customer_id');
    }

    public function boughtRelationships(): HasMany
    {
        return $this->hasMany(CustomerBuyerRelationship::class, 'buyer_customer_id');
    }
}
