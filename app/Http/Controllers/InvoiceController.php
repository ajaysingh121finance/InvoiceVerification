<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\VerificationStatus;
use App\Models\VerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $requests = VerificationRequest::query()
            ->where('tenant_id', $tenantId)
            ->with(['seller', 'buyer'])
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->when($request->string('search')->toString(), function ($query, string $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('lms_request_id', 'like', '%'.$search.'%')
                        ->orWhere('public_id', 'like', '%'.$search.'%');
                });
            })
            ->latest('received_at')
            ->paginate(20)
            ->withQueryString();

        return view('invoices.index', compact('requests'));
    }

    public function show(Request $request, VerificationRequest $invoice): View
    {
        abort_unless((int) $invoice->tenant_id === (int) $request->user()->tenant_id, 404);
        $invoice->load(['seller', 'buyer', 'documents', 'statusHistories', 'runs.parameterResults']);

        return view('invoices.show', compact('invoice'));
    }

    public function withdraw(Request $request, VerificationRequest $invoice): RedirectResponse
    {
        abort_unless((int) $invoice->tenant_id === (int) $request->user()->tenant_id, 404);
        if (in_array($invoice->status, [VerificationStatus::STP_VERIFIED->value, VerificationStatus::REJECTED->value, VerificationStatus::MANUAL_VERIFIED->value, VerificationStatus::MANUAL_REJECTED->value], true)) {
            return back()->withErrors(['status' => 'A finalized request cannot be withdrawn.']);
        }

        DB::transaction(function () use ($invoice, $request): void {
            $invoice->update(['status' => VerificationStatus::WITHDRAWN->value, 'withdrawn_at' => now(), 'processed_at' => now()]);
            DB::table('verification_status_histories')->insert([
                'tenant_id' => $invoice->tenant_id,
                'verification_request_id' => $invoice->id,
                'from_status' => $invoice->getRawOriginal('status'),
                'to_status' => VerificationStatus::WITHDRAWN->value,
                'transition_reason' => 'Withdrawn by authorized user',
                'acted_by_user_id' => $request->user()->id,
                'correlation_id' => $invoice->correlation_id,
                'transitioned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ledger_balance_reservations')->where('tenant_id', $invoice->tenant_id)->where('verification_request_id', $invoice->id)->where('status', 'ACTIVE')->update([
                'status' => 'RELEASED',
                'released_at' => now(),
                'release_reason' => 'WITHDRAWN',
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('invoices.show', $invoice)->with('status', 'Verification request withdrawn.');
    }
}
