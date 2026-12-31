<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = $request->user()->tenant_id;

        $counts = DB::table('verification_requests')
            ->where('tenant_id', $tenantId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(status = 'STP_VERIFIED') as stp")
            ->selectRaw("SUM(status = 'REJECTED') as rejected")
            ->selectRaw("SUM(status IN ('PENDING_MANUAL_VERIFICATION','MANUAL_VERIFICATION_IN_PROGRESS','PENDING_CHECKER_APPROVAL')) as manual")
            ->first();

        $customerCount = DB::table('customers')->where('tenant_id', $tenantId)->count();
        $ledgerCount = DB::table('ledgers')->where('tenant_id', $tenantId)->count();
        $manualCount = DB::table('manual_verification_cases')->where('tenant_id', $tenantId)->whereIn('status', ['PENDING_MANUAL_VERIFICATION', 'MANUAL_VERIFICATION_IN_PROGRESS', 'PENDING_CHECKER_APPROVAL'])->count();

        $recent = DB::table('verification_requests')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('received_at')
            ->limit(10)
            ->get(['public_id', 'lms_request_id', 'status', 'invoice_amount', 'currency', 'received_at']);

        return view('dashboard.index', [
            'counts' => $counts,
            'recentRequests' => $recent,
            'customerCount' => $customerCount,
            'ledgerCount' => $ledgerCount,
            'manualCount' => $manualCount,
        ]);
    }
}
