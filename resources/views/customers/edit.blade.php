<x-layouts.app title="Edit Customer" breadcrumbs="Customers / Edit">
    <div class="max-w-3xl"><h1 class="text-2xl font-semibold text-[#163A5F]">Edit customer</h1>
        <form method="POST" action="{{ route('customers.update', $customer) }}" class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">@csrf @method('PUT')
            @include('customers.partials.form')
            <div class="mt-6 flex gap-3"><button class="rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Save changes</button><a href="{{ route('customers.show', $customer) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm text-slate-700">Cancel</a></div>
        </form>
    </div>
</x-layouts.app>
