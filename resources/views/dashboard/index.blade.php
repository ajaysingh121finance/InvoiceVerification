<x-app-layout title="Dashboard" breadcrumbs="Dashboard">
    <div class="mb-6"><h1 class="text-2xl font-semibold text-[#163A5F]">Verification overview</h1><p class="mt-1 text-sm text-slate-500">Monitor invoice verification activity and queues.</p></div>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Total requests</p><p class="mt-2 text-3xl font-semibold text-[#163A5F]">{{ number_format((int) ($counts->total ?? 0)) }}</p></article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">STP verified</p><p class="mt-2 text-3xl font-semibold text-[#15803D]">{{ number_format((int) ($counts->stp ?? 0)) }}</p></article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Rejected</p><p class="mt-2 text-3xl font-semibold text-[#DC2626]">{{ number_format((int) ($counts->rejected ?? 0)) }}</p></article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Manual review</p><p class="mt-2 text-3xl font-semibold text-[#D97706]">{{ number_format((int) ($counts->manual ?? 0)) }}</p></article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Customers</p><p class="mt-2 text-3xl font-semibold text-slate-700">{{ number_format((int) $customerCount) }}</p></article>
        <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">Ledgers</p><p class="mt-2 text-3xl font-semibold text-slate-700">{{ number_format((int) $ledgerCount) }}</p></article>
    </section>

    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-semibold text-slate-800">Recent requests</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Request</th><th class="px-5 py-3">LMS reference</th><th class="px-5 py-3">Amount</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Received</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($recentRequests as $request)
                    <tr class="hover:bg-slate-50"><td class="px-5 py-3 font-medium text-slate-700">{{ Str::limit($request->public_id, 8, '') }}</td><td class="px-5 py-3">{{ $request->lms_request_id }}</td><td class="px-5 py-3">{{ $request->currency }} {{ number_format((float) $request->invoice_amount, 2) }}</td><td class="px-5 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">{{ $request->status }}</span></td><td class="px-5 py-3 text-slate-500">{{ $request->received_at }}</td></tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">No verification requests yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-app-layout>
