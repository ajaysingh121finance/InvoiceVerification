<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Ledger;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LedgerController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $ledgers = Ledger::where('tenant_id', $tenantId)
            ->with('rows')
            ->latest('received_at')
            ->paginate(20)
            ->withQueryString();

        return view('ledgers.index', compact('ledgers'));
    }

    public function show(Request $request, Ledger $ledger): View
    {
        abort_unless((int) $ledger->tenant_id === (int) $request->user()->tenant_id, 404);
        $ledger->load('rows');

        return view('ledgers.show', compact('ledger'));
    }
}
