<x-layouts.app title="Customers" breadcrumbs="Customers">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-[#163A5F]">Customers</h1>
            <p class="mt-1 text-sm text-slate-500">Manage sellers and buyers for invoice verification.</p>
        </div>
        @can('create', App\Models\Customer::class)
            <a href="{{ route('customers.create') }}" class="rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Add customer</a>
        @endcan
    </div>

    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row">
            <input name="search" value="{{ request('search') }}" placeholder="Search customers" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:max-w-sm">
            <select name="party_type" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">All types</option>
                <option value="SELLER" @selected(request('party_type') === 'SELLER')>Seller</option>
                <option value="BUYER" @selected(request('party_type') === 'BUYER')>Buyer</option>
            </select>
            <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">Search</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Name</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Created</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($customers as $customer)
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-3 font-medium text-slate-800">{{ $customer->display_name }}</td>
                        <td class="px-5 py-3">{{ $customer->party_type }}</td>
                        <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs {{ $customer->status === 'ACTIVE' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $customer->status }}</span></td>
                        <td class="px-5 py-3 text-slate-500">{{ $customer->created_at?->format('d M Y') }}</td>
                        <td class="px-5 py-3 text-right"><a href="{{ route('customers.show', $customer) }}" class="text-[#163A5F]">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">No customers match your filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 p-4">{{ $customers->links() }}</div>
    </section>
</x-layouts.app>
