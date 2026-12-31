<x-layouts.app title="Invoices" breadcrumbs="Invoices">
    <div><h1 class="text-2xl font-semibold text-[#163A5F]">Invoices</h1><p class="mt-1 text-sm text-slate-500">Track LMS verification requests and outcomes.</p></div>
    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row">
            <input name="search" value="{{ request('search') }}" placeholder="Search request or LMS reference" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:max-w-sm">
            <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">All statuses</option>@foreach(['RECEIVED','QUEUED','PROCESSING','STP_VERIFIED','REJECTED','PENDING_MANUAL_VERIFICATION','PENDING_CHECKER_APPROVAL','MANUAL_VERIFIED','SYSTEM_FAILED','WITHDRAWN'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ str_replace('_',' ', $status) }}</option>@endforeach</select>
            <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Search</button>
        </form>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Request</th><th class="px-5 py-3">Seller / Buyer</th><th class="px-5 py-3">Amount</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Received</th><th></th></tr></thead><tbody class="divide-y divide-slate-100">
        @forelse($requests as $invoice)
            <tr class="hover:bg-slate-50"><td class="px-5 py-3 font-medium">{{ $invoice->lms_request_id ?: Str::limit($invoice->public_id, 10, '') }}</td><td class="px-5 py-3">{{ $invoice->seller?->display_name ?: '—' }} / {{ $invoice->buyer?->display_name ?: '—' }}</td><td class="px-5 py-3">{{ $invoice->currency }} {{ number_format((float) $invoice->invoice_amount, 2) }}</td><td class="px-5 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs">{{ str_replace('_',' ', $invoice->status) }}</span></td><td class="px-5 py-3 text-slate-500">{{ $invoice->received_at?->format('d M Y H:i') }}</td><td class="px-5 py-3 text-right"><a href="{{ route('invoices.show', $invoice) }}" class="text-[#163A5F]">View</a></td></tr>
        @empty
            <tr><td colspan="6" class="px-5 py-12 text-center text-slate-500">No invoice requests yet.</td></tr>
        @endforelse
        </tbody></table></div>
        <div class="border-t border-slate-200 p-4">{{ $requests->links() }}</div>
    </section>
</x-layouts.app>
