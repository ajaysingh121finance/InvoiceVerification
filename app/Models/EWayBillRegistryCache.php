<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EWayBillRegistryCache extends Model
{
    protected $table = 'ewaybill_registry_cache';

    protected $fillable = [
        'eway_bill_number_hash', 'eway_bill_number_encrypted', 'status', 'registry_payload_json',
        'registry_payload_encrypted', 'source', 'fetched_at', 'cached_at', 'expires_at',
        'refresh_generation', 'last_live_failure_at',
    ];

    protected function casts(): array
    {
        return [
            'registry_payload_json' => 'array',
            'fetched_at' => 'datetime',
            'cached_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_live_failure_at' => 'datetime',
        ];
    }
}
