<?php

return [
    'gst_cache_days' => (int) env('GST_CACHE_DAYS', 7),
    'ledger_amount_tolerance_percent' => (float) env('LEDGER_AMOUNT_TOLERANCE_PERCENT', 0.25),
    'ewaybill_cache_days' => (int) env('EWAYBILL_CACHE_DAYS', 7),
];
