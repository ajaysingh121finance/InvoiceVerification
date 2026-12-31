<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $settings = DB::table('tenant_settings')->where('tenant_id', $tenantId)->orderBy('setting_key')->get();

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $data = $request->validate([
            'gst_cache_days' => ['required', 'integer', 'between:1,365'],
            'ledger_amount_tolerance_percent' => ['required', 'numeric', 'between:0,100'],
        ]);

        foreach ($data as $key => $value) {
            DB::table('tenant_settings')->updateOrInsert(
                ['tenant_id' => $tenantId, 'setting_key' => $key],
                ['value_type' => 'NUMBER', 'setting_value_json' => json_encode(['value' => $value]), 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return back()->with('status', 'Tenant settings saved.');
    }

    public function audit(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $logs = DB::table('audit_logs')->where('tenant_id', $tenantId)->orderByDesc('occurred_at')->paginate(30);

        return view('settings.audit', compact('logs'));
    }

    public function health(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $checks = DB::table('api_health_checks')->where('tenant_id', $tenantId)->latest('checked_at')->limit(50)->get();

        return view('settings.health', compact('checks'));
    }
}
