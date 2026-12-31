<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerGstin extends Model
{
    use HasFactory;

    protected $table = 'customer_gstins';

    protected $fillable = [
        'tenant_id', 'customer_id', 'gstin_hash', 'gstin_encrypted',
        'status', 'verified_at', 'source',
    ];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
