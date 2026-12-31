<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ledger extends Model
{
    use HasFactory;

    protected $fillable = ['tenant_id', 'public_id', 'seller_customer_id', 'buyer_customer_id', 'relationship_id', 'document_id', 'ledger_number_encrypted', 'ledger_number_hash', 'ledger_date', 'closing_balance', 'available_balance', 'last_entry_date', 'currency', 'ocr_status', 'receipt_sequence', 'received_at', 'latest_for_relationship_at', 'superseded_at', 'source_checksum', 'created_by'];

    protected function casts(): array
    {
        return ['ledger_date' => 'date', 'last_entry_date' => 'date', 'closing_balance' => 'decimal:4', 'available_balance' => 'decimal:4', 'received_at' => 'datetime', 'latest_for_relationship_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(LedgerRow::class);
    }
}
