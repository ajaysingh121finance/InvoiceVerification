<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Verification\EWayBillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class EWayBillController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $lookups = DB::table('ewaybill_api_logs')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('executed_at')
            ->paginate(20);

        $ocrResults = DB::table('ewaybill_ocr_results')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('executed_at')
            ->limit(20)
            ->get();

        return view('eway-bills.index', compact('lookups', 'ocrResults'));
    }

    public function lookup(Request $request, EWayBillService $service): RedirectResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $data = $request->validate([
            'eway_bill_number' => ['required', 'string', 'min:12', 'max:12'],
        ]);

        $number = $service->normaliseNumber($data['eway_bill_number']);
        if (! $number) {
            return back()->withErrors(['eway_bill_number' => 'Enter a valid 12-digit E-way Bill number.'])->withInput();
        }

        $correlationId = (string) Str::uuid();

        try {
            $result = $service->lookup($tenantId, $number, $correlationId);

            return redirect()->route('eway-bills.index')->with('status', 'E-way Bill lookup completed.')->with('ewaybill_result', $result);
        } catch (RuntimeException|\Throwable $exception) {
            return back()->withErrors(['eway_bill_number' => 'E-way Bill lookup is unavailable: '.$exception->getMessage()])->withInput();
        }
    }
}
