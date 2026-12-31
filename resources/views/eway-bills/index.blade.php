<x-layouts.app title="E-way Bills" breadcrumbs="E-way Bills">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-[#163A5F]">E-way Bills</h1>
            <p class="mt-1 text-sm text-slate-500">Lookup, OCR evidence and API health for E-way Bills.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    @if (session('ewaybill_result'))
        @php($ewaybillResult = session('ewaybill_result'))
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="font-semibold text-slate-800">Lookup result</h2>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Source</dt><dd class="mt-1 font-medium">{{ $ewaybillResult['source'] }}</dd></div>
                <div><dt class="text-slate-500">Status</dt><dd class="mt-1 font-medium">{{ $ewaybillResult['status'] }}</dd></div>
                <div><dt class="text-slate-500">Fetched</dt><dd class="mt-1 font-medium">{{ $ewaybillResult['fetched_at'] ?: '—' }}</dd></div>
            </dl>
        </div>
    @endif

    <section class="mt-6 grid gap-6 lg:grid-cols-2">
        <article class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="font-semibold text-slate-800">Live lookup</h2>
            <p class="mt-1 text-sm text-slate-500">Enter a 12-digit E-way Bill number.</p>
            <form method="POST" action="{{ route('eway-bills.lookup') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label for="eway_bill_number" class="mb-1.5 block text-sm font-medium text-slate-700">E-way Bill number</label>
                    <input id="eway_bill_number" name="eway_bill_number" inputmode="numeric" maxlength="12" pattern="[0-9]{12}" value="{{ old('eway_bill_number') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-mono tracking-widest">
                    @error('eway_bill_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Lookup E-way Bill</button>
            </form>
        </article>

        <article class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="font-semibold text-slate-800">OCR evidence</h2>
            <div class="mt-4 divide-y divide-slate-100">
                @forelse($ocrResults as $ocrResult)
                    <div class="py-3">
                        <p class="text-sm font-medium">{{ $ocrResult->eway_bill_number_encrypted ? hex2bin($ocrResult->eway_bill_number_encrypted) : 'Number unavailable' }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $ocrResult->status }} · {{ $ocrResult->executed_at ?: 'No execution timestamp' }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No E-way Bill OCR results.</p>
                @endforelse
            </div>
        </article>
    </section>

    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-semibold text-slate-800">Lookup history</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Source</th><th class="px-5 py-3">Provider</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Latency</th><th class="px-5 py-3">Executed</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($lookups as $lookup)
                        <tr><td class="px-5 py-3">{{ $lookup->source }}</td><td class="px-5 py-3">{{ $lookup->provider }}</td><td class="px-5 py-3">{{ $lookup->failure_code ?: 'SUCCESS' }}</td><td class="px-5 py-3">{{ $lookup->latency_ms ? $lookup->latency_ms.' ms' : '—' }}</td><td class="px-5 py-3 text-slate-500">{{ $lookup->executed_at }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">No E-way Bill lookups.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 p-4">{{ $lookups->links() }}</div>
    </section>
</x-layouts.app>
