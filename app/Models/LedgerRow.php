<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerRow extends Model
{
    protected $fillable = ['tenant_id', 'ledger_id', 'row_number', 'entry_date', 'invoice_number_encrypted', 'invoice_number_hash', 'invoice_amount', 'paid_amount', 'outstanding_amount', 'transaction_type', 'description_encrypted', 'ocr_field_confidence', 'source_page'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'invoice_amount' => 'decimal:4', 'paid_amount' => 'decimal:4', 'outstanding_amount' => 'decimal:4', 'ocr_field_confidence' => 'decimal:4'];
    }
}
