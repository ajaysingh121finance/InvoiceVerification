<x-layouts.app title="{{ $customer->display_name }}" breadcrumbs="Customers / {{ $customer->display_name }}">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div><h1 class="text-2xl font-semibold text-[#163A5F]">{{ $customer->display_name }}</h1><p class="mt-1 text-sm text-slate-500">{{ $customer->party_type }} · {{ $customer->status }}</p></div>
        @can('update', $customer)<a href="{{ route('customers.edit', $customer) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700">Edit customer</a>@endcan
    </div>
    <section class="mt-6 grid gap-6 lg:grid-cols-2">
        <article class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="font-semibold text-slate-800">Profile</h2><dl class="mt-4 grid gap-4 text-sm"><div><dt class="text-slate-500">Type</dt><dd class="mt-1 font-medium">{{ $customer->party_type }}</dd></div><div><dt class="text-slate-500">Status</dt><dd class="mt-1 font-medium">{{ $customer->status }}</dd></div><div><dt class="text-slate-500">Created</dt><dd class="mt-1 font-medium">{{ $customer->created_at?->format('d M Y H:i') }}</dd></div></dl></article>
        <article class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="font-semibold text-slate-800">GSTIN records</h2><div class="mt-4 space-y-3">@forelse($customer->gstins as $gstin)<div class="rounded-lg border border-slate-200 px-4 py-3"><p class="font-mono text-sm">{{ $gstin->gstin_encrypted ? hex2bin($gstin->gstin_encrypted) : 'Encrypted' }}</p><p class="mt-1 text-xs text-slate-500">{{ $gstin->status }} · {{ $gstin->source }}</p></div>@empty<p class="text-sm text-slate-500">No GSTIN records.</p>@endforelse</div></article>
    </section>
</x-layouts.app>
