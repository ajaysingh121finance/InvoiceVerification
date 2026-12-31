<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ManualVerificationCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ManualVerificationController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $cases = ManualVerificationCase::where('tenant_id', $tenantId)
            ->with('request')
            ->latest('opened_at')
            ->paginate(20)
            ->withQueryString();

        return view('verification.manual.index', compact('cases'));
    }

    public function show(Request $request, ManualVerificationCase $case): View
    {
        abort_unless((int) $case->tenant_id === (int) $request->user()->tenant_id, 404);
        $case->load('request');

        return view('verification.manual.show', compact('case'));
    }

    public function submit(Request $request, ManualVerificationCase $case): RedirectResponse
    {
        abort_unless((int) $case->tenant_id === (int) $request->user()->tenant_id, 404);
        Gate::authorize('verify-manual-invoices');

        $data = $request->validate([
            'action' => ['required', 'in:APPROVE,REJECT,REFER_CHECKER,REFER_SECOND_OPINION'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        abort_if(in_array($case->status, ['MANUAL_VERIFIED', 'MANUAL_REJECTED', 'PENDING_CHECKER_APPROVAL'], true), 409, 'This manual verification case is not available for another verifier decision.');

        DB::transaction(function () use ($case, $request, $data): void {
            DB::table('manual_verification_actions')->insert([
                'tenant_id' => $case->tenant_id,
                'case_id' => $case->id,
                'verification_run_id' => $case->verification_run_id,
                'actor_user_id' => $request->user()->id,
                'action' => $data['action'],
                'action_reason' => $data['reason'],
                'acted_at' => now(),
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);

            $requiresChecker = $case->first_pair_requires_checker
                || in_array($data['action'], ['REFER_CHECKER', 'REFER_SECOND_OPINION'], true);

            if ($requiresChecker) {
                $case->update(['status' => 'PENDING_CHECKER_APPROVAL']);
                DB::table('verification_requests')->where('tenant_id', $case->tenant_id)->where('id', $case->verification_request_id)->update([
                    'status' => 'PENDING_CHECKER_APPROVAL',
                    'updated_at' => now(),
                ]);

                return;
            }

            $finalStatus = $data['action'] === 'APPROVE' ? 'MANUAL_VERIFIED' : 'MANUAL_REJECTED';
            $case->update(['status' => $finalStatus, 'closed_at' => now()]);
            DB::table('verification_requests')->where('tenant_id', $case->tenant_id)->where('id', $case->verification_request_id)->update([
                'status' => $finalStatus,
                'finalized_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('manual-verification.show', $case)->with('status', 'Manual verification action recorded.');
    }

    public function checkerDecision(Request $request, ManualVerificationCase $case): RedirectResponse
    {
        abort_unless((int) $case->tenant_id === (int) $request->user()->tenant_id, 404);
        Gate::authorize('approve-manual-invoices');

        $data = $request->validate([
            'decision' => ['required', 'in:APPROVE,REJECT'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        abort_unless($case->status === 'PENDING_CHECKER_APPROVAL', 409, 'This case is not pending checker approval.');

        DB::transaction(function () use ($case, $request, $data): void {
            $lastVerifierAction = DB::table('manual_verification_actions')
                ->where('tenant_id', $case->tenant_id)
                ->where('case_id', $case->id)
                ->whereIn('action', ['APPROVE', 'REJECT', 'REFER_CHECKER', 'REFER_SECOND_OPINION'])
                ->latest('acted_at')
                ->first();

            if ($lastVerifierAction && (int) $lastVerifierAction->actor_user_id === (int) $request->user()->id) {
                abort(403, 'A checker cannot approve or reject a case they verified.');
            }

            $actionId = DB::table('manual_verification_actions')->insertGetId([
                'tenant_id' => $case->tenant_id,
                'case_id' => $case->id,
                'verification_run_id' => $case->verification_run_id,
                'actor_user_id' => $request->user()->id,
                'action' => $data['decision'] === 'APPROVE' ? 'CHECKER_APPROVED' : 'CHECKER_REJECTED',
                'action_reason' => $data['reason'],
                'acted_at' => now(),
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);

            DB::table('checker_approvals')->insert([
                'tenant_id' => $case->tenant_id,
                'case_id' => $case->id,
                'action_id' => $actionId,
                'verifier_user_id' => $lastVerifierAction ? (int) $lastVerifierAction->actor_user_id : $request->user()->id,
                'checker_user_id' => $request->user()->id,
                'decision' => $data['decision'],
                'reason' => $data['reason'],
                'same_actor_rejected' => false,
                'decided_at' => now(),
                'created_at' => now(),
            ]);

            $finalStatus = $data['decision'] === 'APPROVE' ? 'MANUAL_VERIFIED' : 'MANUAL_REJECTED';
            $case->update([
                'status' => $finalStatus,
                'closed_at' => now(),
            ]);

            DB::table('verification_requests')->where('tenant_id', $case->tenant_id)->where('id', $case->verification_request_id)->update([
                'status' => $finalStatus,
                'finalized_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('manual-verification.show', $case)->with('status', 'Checker decision recorded.');
    }
}
