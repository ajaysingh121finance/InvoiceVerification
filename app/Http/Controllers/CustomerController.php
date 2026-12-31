<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\CustomerGstin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $tenantId = (int) $request->user()->tenant_id;

        $customers = Customer::query()
            ->where('tenant_id', $tenantId)
            ->when($request->string('search')->toString(), function ($query, string $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('display_name', 'like', '%'.$search.'%')
                        ->orWhere('normalized_name', 'like', '%'.$search.'%');
                });
            })
            ->when($request->string('party_type')->toString(), fn ($query, string $partyType) => $query->where('party_type', $partyType))
            ->orderBy('display_name')
            ->paginate(20)
            ->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function create(): View
    {
        Gate::authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $tenantId = (int) $request->user()->tenant_id;
        $data = $request->validated();

        DB::transaction(function () use ($tenantId, $data, $request): void {
            $normalizedName = mb_strtoupper(trim(preg_replace('/[^A-Z0-9 ]/i', ' ', $data['display_name']) ?? ''));
            $customer = Customer::create([
                'tenant_id' => $tenantId,
                'public_id' => (string) Str::uuid(),
                'party_type' => $data['party_type'],
                'display_name' => $data['display_name'],
                'normalized_name' => $normalizedName,
                'name_hash' => hash('sha256', $normalizedName),
                'pan_encrypted' => isset($data['pan']) ? bin2hex($data['pan']) : null,
                'status' => $data['status'],
                'source' => 'MANUAL',
            ]);

            if (! empty($data['gstin'])) {
                CustomerGstin::create([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customer->id,
                    'gstin_hash' => hash('sha256', strtoupper($data['gstin'])),
                    'gstin_encrypted' => bin2hex(strtoupper($data['gstin'])),
                    'status' => 'UNKNOWN',
                    'source' => 'MANUAL',
                ]);
            }

            DB::table('customer_activity_logs')->insert([
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'user_id' => $request->user()->id,
                'action' => 'CUSTOMER_CREATED',
                'new_values_json' => json_encode(['display_name' => $customer->display_name, 'party_type' => $customer->party_type]),
                'correlation_id' => (string) Str::uuid(),
                'ip_hash' => hash('sha256', (string) $request->ip()),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('customers.index')->with('status', 'Customer created successfully.');
    }

    public function show(Request $request, Customer $customer): View
    {
        Gate::authorize('view', $customer);
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 404);
        $customer->load(['gstins']);

        return view('customers.show', compact('customer'));
    }

    public function edit(Request $request, Customer $customer): View
    {
        Gate::authorize('update', $customer);
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 404);
        $customer->load('gstins');

        return view('customers.edit', compact('customer'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 404);
        $tenantId = (int) $request->user()->tenant_id;
        $data = $request->validated();

        DB::transaction(function () use ($tenantId, $data, $customer, $request): void {
            $normalizedName = mb_strtoupper(trim(preg_replace('/[^A-Z0-9 ]/i', ' ', $data['display_name']) ?? ''));
            $customer->update([
                'party_type' => $data['party_type'],
                'display_name' => $data['display_name'],
                'normalized_name' => $normalizedName,
                'name_hash' => hash('sha256', $normalizedName),
                'pan_encrypted' => isset($data['pan']) ? bin2hex($data['pan']) : null,
                'status' => $data['status'],
            ]);

            if (! empty($data['gstin'])) {
                CustomerGstin::updateOrCreate(
                    ['tenant_id' => $tenantId, 'customer_id' => $customer->id, 'gstin_hash' => hash('sha256', strtoupper($data['gstin']))],
                    ['gstin_encrypted' => bin2hex(strtoupper($data['gstin'])), 'status' => 'UNKNOWN', 'source' => 'MANUAL'],
                );
            }

            DB::table('customer_activity_logs')->insert([
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'user_id' => $request->user()->id,
                'action' => 'CUSTOMER_UPDATED',
                'new_values_json' => json_encode(['display_name' => $customer->display_name, 'status' => $customer->status]),
                'correlation_id' => (string) Str::uuid(),
                'ip_hash' => hash('sha256', (string) $request->ip()),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('customers.show', $customer)->with('status', 'Customer updated successfully.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);
        abort_unless((int) $customer->tenant_id === (int) $request->user()->tenant_id, 404);
        $customer->update(['status' => 'INACTIVE']);

        return redirect()->route('customers.index')->with('status', 'Customer deactivated successfully.');
    }
}
